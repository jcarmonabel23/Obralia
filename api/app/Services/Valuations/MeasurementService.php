<?php

namespace App\Services\Valuations;

use App\Exceptions\ApiException;
use App\Models\BudgetItem;
use App\Models\Measurement;
use App\Models\Project;
use App\Models\Valuation;
use App\Models\ValuationItem;
use App\Support\Context\RequestContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Mediciones (cómputos métricos). Cantidad = largo × ancho × alto (las dimensiones cargadas) × veces; sin dimensiones,
 * la cantidad escrita × veces. Una cantidad negativa descuenta (vanos, por ejemplo). Las aprueba otra persona, y solo
 * las aprobadas pasan a una valuación.
 */
final class MeasurementService
{
    private const DIMS = ['length', 'width', 'height'];

    public function __construct(private ValuationService $valuations) {}

    private function ctx(): RequestContext
    {
        return app(RequestContext::class);
    }

    /** Partidas del presupuesto con lo medido (aprobado y por aprobar) y lo valuado. */
    public function summary(Project $p): array
    {
        $measured = DB::table('measurements')->where('project_id', $p->id)->groupBy('budget_item_id')
            ->selectRaw("budget_item_id, coalesce(sum(quantity) filter (where status = 'APPROVED'), 0)::text as approved,
                coalesce(sum(quantity) filter (where status = 'DRAFT'), 0)::text as draft, count(*) as n")
            ->get()->keyBy('budget_item_id');
        $valued = DB::table('valuation_items as i')->join('valuations as v', 'v.id', '=', 'i.valuation_id')
            ->where('v.project_id', $p->id)->where('v.status', 'APPROVED')->groupBy('i.budget_item_id')
            ->selectRaw('i.budget_item_id, sum(i.quantity)::text as q')->pluck('q', 'budget_item_id');
        $rows = [];
        $chap = $num = 0;
        foreach (BudgetItem::where('project_id', $p->id)->orderBy('position')->get() as $r) {
            if (! $r->isItem()) {
                $rows[] = ['id' => $r->id, 'row_type' => 'CHAPTER', 'number' => (string) ++$chap, 'description' => $r->description];

                continue;
            }
            $num++;
            $m = $measured[$r->id] ?? null;
            $budget = BigDecimal::of($r->quantity);
            $rows[] = [
                'id' => $r->id, 'row_type' => 'ITEM', 'number' => $r->alt_number ?: (string) $num, 'code' => $r->code, 'description' => $r->description,
                'unit_code' => $r->unit_code, 'budget' => $r->quantity, 'approved' => $m->approved ?? '0', 'draft' => $m->draft ?? '0',
                'count' => (int) ($m->n ?? 0), 'valued' => $valued[$r->id] ?? '0',
                'pct' => $budget->isZero() ? null : (string) BigDecimal::of($m->approved ?? 0)->multipliedBy(100)->dividedBy($budget, 2, RoundingMode::HALF_UP),
            ];
        }

        return $rows;
    }

    /** Mediciones con su partida, más recientes primero. */
    public function list(Project $p, array $f): array
    {
        $q = Measurement::query()->where('measurements.project_id', $p->id)
            ->join('budget_items as b', 'b.id', '=', 'measurements.budget_item_id')
            ->leftJoin('valuations as v', 'v.id', '=', 'measurements.valuation_id')
            ->leftJoin('users as c', 'c.id', '=', 'measurements.created_by')
            ->leftJoin('users as a', 'a.id', '=', 'measurements.approved_by');
        if (! empty($f['budget_item_id'])) {
            $q->where('measurements.budget_item_id', $f['budget_item_id']);
        }
        if (! empty($f['status'])) {
            $q->where('measurements.status', $f['status']);
        }

        return $q->orderByDesc('measurements.measured_on')->orderBy('b.position')->orderBy('measurements.created_at')
            ->get(['measurements.*', 'b.description as item_description', 'b.unit_code', 'b.code as item_code',
                'v.number as valuation_number', 'v.label as valuation_label', 'v.status as valuation_status',
                'c.name as created_by_name', 'a.name as approved_by_name'])
            ->toArray();
    }

    public function save(Project $p, ?Measurement $m, array $d): Measurement
    {
        return DB::transaction(function () use ($p, $m, $d) {
            if ($m) {
                $m = Measurement::whereKey($m->id)->lockForUpdate()->firstOrFail();
                if ($m->status !== 'DRAFT') {
                    throw ApiException::conflict('MEASUREMENT_APPROVED', 'La medición está aprobada. Para corregirla, quite primero la aprobación.');
                }
            }
            $itemId = $d['budget_item_id'] ?? $m?->budget_item_id;
            if (! BudgetItem::where('project_id', $p->id)->where('row_type', 'ITEM')->whereKey($itemId)->exists()) {
                throw ApiException::unprocessable('ITEM', 'Elija una partida de la obra.');
            }
            $dims = array_filter(array_map(fn ($k) => $d[$k] ?? null, array_combine(self::DIMS, self::DIMS)), fn ($v) => $v !== null && $v !== '');
            $times = BigDecimal::of($d['times'] ?? 1);
            if ($times->isZero()) {
                throw ApiException::unprocessable('TIMES', 'Las veces no pueden ser 0.');
            }
            if ($dims) {
                $q = array_reduce($dims, fn (BigDecimal $c, $v) => $c->multipliedBy($v), BigDecimal::one());
            } elseif (isset($d['quantity']) && $d['quantity'] !== '') {
                $q = BigDecimal::of($d['quantity']);
            } else {
                throw ApiException::unprocessable('QUANTITY', 'Escriba las dimensiones o la cantidad.');
            }
            $q = $q->multipliedBy($times)->toScale(4, RoundingMode::HALF_UP);
            if ($q->isZero()) {
                throw ApiException::unprocessable('QUANTITY', 'La medición da cantidad 0.');
            }
            $row = $m ?? new Measurement(['project_id' => $p->id, 'status' => 'DRAFT']);
            $row->fill([
                'budget_item_id' => $itemId, 'measured_on' => $d['measured_on'], 'description' => $d['description'] ?? null,
                'length' => $dims['length'] ?? null, 'width' => $dims['width'] ?? null, 'height' => $dims['height'] ?? null,
                'times' => (string) $times, 'quantity' => (string) $q,
            ])->save();

            return $row;
        });
    }

    public function delete(Project $p, Measurement $m): void
    {
        if ($m->status !== 'DRAFT') {
            throw ApiException::conflict('MEASUREMENT_APPROVED', 'Solo se eliminan mediciones sin aprobar.');
        }
        $m->delete();
    }

    /** Aprueba varias mediciones. Nadie aprueba las que cargó. */
    public function approve(Project $p, array $ids): int
    {
        return DB::transaction(function () use ($p, $ids) {
            $rows = Measurement::where('project_id', $p->id)->whereIn('id', $ids)->where('status', 'DRAFT')->lockForUpdate()->get();
            $me = $this->ctx()->userId();
            if ($rows->contains(fn (Measurement $m) => $m->created_by === $me)) {
                throw ApiException::forbidden('No puede aprobar mediciones que usted cargó. Debe aprobarlas otra persona.', 'SELF_APPROVAL');
            }
            Measurement::whereIn('id', $rows->pluck('id'))->update(['status' => 'APPROVED', 'approved_by' => $me, 'approved_at' => now()]);

            return $rows->count();
        });
    }

    /**
     * Quita la aprobación. Si la medición estaba en una valuación en borrador, sale de ella (se descuenta su cantidad).
     * Las que están en una valuación enviada o aprobada no se tocan.
     */
    public function unapprove(Project $p, array $ids): int
    {
        return DB::transaction(function () use ($p, $ids) {
            $rows = Measurement::where('project_id', $p->id)->whereIn('id', $ids)->where('status', 'APPROVED')->lockForUpdate()->get();
            $status = Valuation::whereIn('id', $rows->pluck('valuation_id')->filter()->unique())->pluck('status', 'id');
            if ($rows->contains(fn ($m) => $m->valuation_id && $status[$m->valuation_id] !== 'DRAFT')) {
                throw ApiException::conflict('MEASUREMENT_VALUED', 'Alguna medición ya está en una valuación enviada o aprobada.');
            }
            foreach ($rows->whereNotNull('valuation_id') as $m) {
                $line = ValuationItem::where('valuation_id', $m->valuation_id)->where('budget_item_id', $m->budget_item_id)->first();
                if ($line) {
                    $left = BigDecimal::of($line->quantity)->minus($m->quantity);
                    $left->isZero() ? $line->delete() : $line->update(['quantity' => (string) $left]);
                }
            }
            Measurement::whereIn('id', $rows->pluck('id'))->update(['status' => 'DRAFT', 'approved_by' => null, 'approved_at' => null, 'valuation_id' => null]);
            foreach (Valuation::whereIn('id', $rows->pluck('valuation_id')->filter()->unique())->get() as $v) {
                $this->valuations->recompute($p, $v);
            }

            return $rows->count();
        });
    }
}
