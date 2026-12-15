<?php

namespace App\Services\Valuations;

use App\Exceptions\ApiException;
use App\Models\Advance;
use App\Models\ChangeOrder;
use App\Models\Closing;
use App\Models\Escalation;
use App\Models\Project;
use App\Models\Valuation;
use App\Services\Rates\RateService;
use App\Support\Context\RequestContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

/**
 * Cierre de obra.
 *
 *   Cuadro de cierre   cada partida del contrato modificado (original ± actas, más obras extras) contra lo valuado en las
 *                      valuaciones aprobadas: cantidad y monto pendientes (obra no ejecutada).
 *   Liquidación        contrato modificado, valuado, reconsideraciones aprobadas, anticipo recibido y amortizado,
 *                      retenciones acumuladas y saldo = reconsideraciones aprobadas − anticipo por amortizar
 *                      (positivo: a favor del contratista; negativo: a favor del propietario). Montos sin IVA.
 *
 * Uno por obra: borrador → enviado → aprobado (aprueba otra persona). No se envía con documentos abiertos. Al aprobar se
 * congelan cuadro, liquidación y tasa, y la obra queda TERMINADA y cerrada a documentos nuevos.
 */
final class ClosingService
{
    public function __construct(private ContractService $contracts, private ValuationService $valuations, private RateService $rates) {}

    private static function money(BigDecimal $v): string
    {
        return (string) $v->toScale(2, RoundingMode::HALF_UP);
    }

    // --- Consultas --------------------------------------------------------------------------------

    public function header(Closing $c): array
    {
        $names = DB::table('users')->whereIn('id', array_filter([$c->created_by, $c->submitted_by, $c->approved_by]))->pluck('name', 'id');

        return array_intersect_key($c->toArray(), array_flip(['id', 'closing_date', 'completion_date', 'acceptance_date', 'observations', 'notes', 'status',
            'rate_type', 'rate', 'rate_date', 'submitted_at', 'approved_at', 'return_reason', 'created_by', 'submitted_by', 'approved_by']))
            + ['people' => ['createdBy' => $names[$c->created_by] ?? null, 'submittedBy' => $names[$c->submitted_by] ?? null, 'approvedBy' => $names[$c->approved_by] ?? null]];
    }

    /** Estado del cierre de la obra: aprobado, lo congelado; si no, calculado al momento. */
    public function detail(Project $p): array
    {
        $c = Closing::where('project_id', $p->id)->first();
        $data = $c?->status === 'APPROVED' ? $c->snapshot : $this->compute($p, $c);
        $vals = Valuation::where('project_id', $p->id)->where('status', 'APPROVED')->count();

        return $data + [
            'closing' => $c ? $this->header($c) : null,
            'canCreate' => ! $c && $p->is_protected && $vals > 0,
            'createHint' => match (true) {
                (bool) $c => null,
                ! $p->is_protected => 'Proteja el presupuesto y valúe la obra antes de cerrarla.',
                $vals === 0 => 'La obra aún no tiene valuaciones aprobadas.',
                default => null,
            },
        ];
    }

    /** Cuadro de cierre, liquidación y verificaciones con lo aprobado hasta hoy. */
    public function compute(Project $p, ?Closing $c = null): array
    {
        $valued = DB::table('valuation_items as i')->join('valuations as v', 'v.id', '=', 'i.valuation_id')
            ->where('v.project_id', $p->id)->where('v.status', 'APPROVED')->groupBy('i.budget_item_id')
            ->selectRaw('i.budget_item_id, sum(i.quantity)::text as q, sum(i.amount)::text as a')->get()->keyBy('budget_item_id');

        $rows = [];
        $pending = [];
        $sumContract = BigDecimal::zero();
        foreach ($this->contracts->rows($p) as $r) {
            if ($r['row_type'] === 'CHAPTER') {
                $rows[] = array_intersect_key($r, array_flip(['id', 'row_type', 'number', 'description']));

                continue;
            }
            $vq = BigDecimal::of($valued[$r['id']]->q ?? 0);
            $va = BigDecimal::of($valued[$r['id']]->a ?? 0);
            $ca = BigDecimal::of($r['quantity'])->multipliedBy($r['unit_price'])->toScale(2, RoundingMode::HALF_UP);
            $sumContract = $sumContract->plus($ca);
            $left = BigDecimal::of($r['quantity'])->minus($vq);
            if ($left->isPositive()) {
                $pending[] = "{$r['number']} ".mb_strimwidth($r['description'], 0, 60, '…');
            }
            $rows[] = array_intersect_key($r, array_flip(['id', 'row_type', 'number', 'code', 'description', 'unit_code', 'unit_price', 'origin', 'original', 'changes']))
                + [
                    'contracted' => $r['quantity'], 'valued' => (string) $vq->toScale(4), 'pending' => (string) $left->toScale(4),
                    'contracted_amount' => self::money($ca), 'valued_amount' => self::money($va), 'pending_amount' => self::money($ca->minus($va)),
                ];
        }

        $t = $this->contracts->totals($p);
        $vals = Valuation::where('project_id', $p->id)->where('status', 'APPROVED')->orderBy('number')->get();
        $sum = fn (string $k) => $vals->reduce(fn (BigDecimal $s, $v) => $s->plus($v->{$k}), BigDecimal::zero());
        $gross = $sum('gross');
        $esc = Escalation::where('project_id', $p->id)->where('status', 'APPROVED')->orderBy('number')->get();
        $escTotal = $esc->reduce(fn (BigDecimal $s, $e) => $s->plus($e->variation), BigDecimal::zero());
        $received = BigDecimal::of(Advance::where('project_id', $p->id)->sum('amount') ?: 0);
        $amortized = $sum('amortization');
        $advancePending = BigDecimal::max(BigDecimal::zero(), $received->minus($amortized));
        $contract = BigDecimal::of($t['subtotal']);
        $retentions = DB::table('valuation_deductions as d')->join('valuations as v', 'v.id', '=', 'd.valuation_id')
            ->where('v.project_id', $p->id)->where('v.status', 'APPROVED')->groupBy('d.name')
            ->selectRaw('d.name, sum(d.amount)::text as amount, min(d.order_list) as o')->orderBy('o')->get()
            ->map(fn ($x) => ['name' => $x->name, 'amount' => self::money(BigDecimal::of($x->amount))])->all();
        $balance = $escTotal->minus($advancePending);

        $summary = [
            'original' => $t['original'], 'increases' => $t['increases'], 'decreases' => $t['decreases'], 'extras' => $t['extras'],
            'contract' => $t['subtotal'], 'valued' => self::money($gross),
            'executionPct' => $contract->isZero() ? '0.00' : (string) $gross->multipliedBy(100)->dividedBy($contract, 2, RoundingMode::HALF_UP),
            'unexecuted' => self::money(BigDecimal::max(BigDecimal::zero(), $contract->minus($gross))),
            'escalations' => self::money($escTotal), 'recognized' => self::money($gross->plus($escTotal)),
            'advanceReceived' => self::money($received), 'advanceAmortized' => self::money($amortized), 'advancePending' => self::money($advancePending),
            'net' => self::money($sum('net')), 'vat' => self::money($sum('vat')), 'deductions' => self::money($sum('deductions')), 'payable' => self::money($sum('payable')),
            'retentions' => $retentions, 'balance' => self::money($balance), 'currency' => $p->currency_code,
            'valuations' => $vals->count(), 'finalValuation' => $vals->contains('is_final', true),
        ];

        // Tasa: la congelada del cierre o, mientras no se aprueba, la vigente a la fecha del acta (estimada).
        $rate = $c?->rate ? ['rate' => $c->rate, 'date' => $c->rate_date?->toDateString(), 'estimated' => false] : null;
        if (! $rate && ($r = $this->rates->rateFor($p->rate_type, ($c?->closing_date ?? now())->toDateString()))) {
            $rate = ['rate' => (string) $r->rate, 'date' => $r->rate_date->toDateString(), 'estimated' => true];
        }
        $other = $p->currency_code === 'USD' ? 'VES' : 'USD';
        $conv = fn (string $x) => $rate ? self::money($other === 'VES' ? BigDecimal::of($x)->multipliedBy($rate['rate'])
            : BigDecimal::of($x)->dividedBy($rate['rate'], 4, RoundingMode::HALF_UP)) : null;

        return [
            'rows' => $rows,
            'summary' => $summary,
            'valuationsList' => $vals->map(fn (Valuation $v) => ['id' => $v->id, 'name' => $this->valuations->title($v), 'period_start' => $v->period_start->toDateString(),
                'period_end' => $v->period_end->toDateString(), 'is_final' => $v->is_final, 'gross' => $v->gross, 'amortization' => $v->amortization, 'payable' => $v->payable])->values()->all(),
            'escalationsList' => $esc->map(fn (Escalation $e) => ['id' => $e->id, 'name' => "Reconsideración Nº {$e->number}", 'method' => $e->method, 'variation' => $e->variation])->values()->all(),
            'equivalent' => $rate ? $rate + ['currency' => $other, 'contract' => $conv($t['subtotal']), 'valued' => $conv(self::money($gross)), 'balance' => $conv(self::money($balance))] : null,
            'checks' => $this->checks($p, $summary, $pending),
        ];
    }

    private function checks(Project $p, array $s, array $pending): array
    {
        $out = [];
        $open = fn ($q, callable $label) => $q->where('project_id', $p->id)->where('status', '<>', 'APPROVED')->orderBy('number')->get()->map($label)->all();
        foreach ([
            ['OPEN_VALUATIONS', Valuation::query(), fn ($v) => $this->valuations->title($v), 'Hay valuaciones sin aprobar: apruébelas o elimínelas antes de cerrar.'],
            ['OPEN_CHANGE_ORDERS', ChangeOrder::query(), fn ($c) => "Acta de modificación Nº {$c->number}", 'Hay actas de modificación sin aprobar.'],
            ['OPEN_ESCALATIONS', Escalation::query(), fn ($e) => "Reconsideración Nº {$e->number}", 'Hay reconsideraciones sin aprobar.'],
        ] as [$code, $q, $label, $msg]) {
            if ($items = $open($q, $label)) {
                $out[] = ['code' => $code, 'level' => 'error', 'message' => $msg, 'items' => $items];
            }
        }
        if (! $s['finalValuation']) {
            $out[] = ['code' => 'NO_FINAL', 'level' => 'warning', 'message' => 'Ninguna valuación aprobada está marcada como final (la final amortiza todo el saldo del anticipo).', 'items' => []];
        }
        if (BigDecimal::of($s['advancePending'])->isPositive()) {
            $out[] = ['code' => 'ADVANCE_PENDING', 'level' => 'warning', 'message' => "Quedan ".number_format((float) $s['advancePending'], 2, ',', '.')." de anticipo por amortizar: se descuentan en la liquidación.", 'items' => []];
        }
        if ($pending) {
            $out[] = ['code' => 'UNEXECUTED', 'level' => 'warning', 'message' => 'Hay partidas sin ejecutar por completo: su saldo queda como obra no ejecutada (puede disminuirlas con un acta antes del cierre).',
                'items' => array_slice($pending, 0, 20)];
        }

        return $out;
    }

    // --- Cambios ----------------------------------------------------------------------------------

    private function mutate(Project $project, array $statuses, callable $fn): mixed
    {
        return DB::transaction(function () use ($project, $statuses, $fn) {
            $p = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $c = Closing::where('project_id', $p->id)->lockForUpdate()->first() ?? throw ApiException::notFound('La obra no tiene cierre.');
            if (! in_array($c->status, $statuses, true)) {
                throw ApiException::conflict('CLOSING_STATUS', match ($c->status) {
                    'APPROVED' => 'El cierre está aprobado: la obra está cerrada.',
                    'SUBMITTED' => 'El cierre está enviado para aprobación. Devuélvalo a borrador para modificarlo.',
                    default => 'El cierre está en borrador.',
                });
            }

            return $fn($p, $c);
        });
    }

    public function create(Project $project, array $d): Closing
    {
        return DB::transaction(function () use ($project, $d) {
            $p = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            if (Closing::where('project_id', $p->id)->exists()) {
                throw ApiException::conflict('CLOSING_EXISTS', 'La obra ya tiene su cierre.');
            }
            if (! $p->is_protected || ! Valuation::where('project_id', $p->id)->where('status', 'APPROVED')->exists()) {
                throw ApiException::conflict('NOTHING_TO_CLOSE', 'Para cerrar la obra, su presupuesto debe estar protegido y tener al menos una valuación aprobada.');
            }
            $this->assertDates($d);

            return Closing::create(array_intersect_key($d, array_flip(['closing_date', 'completion_date', 'acceptance_date', 'observations', 'notes']))
                + ['project_id' => $p->id, 'status' => 'DRAFT', 'rate_type' => $p->rate_type]);
        });
    }

    public function update(Project $p, array $d): void
    {
        $this->mutate($p, ['DRAFT'], function (Project $p, Closing $c) use ($d) {
            $c->fill(array_intersect_key($d, array_flip(['closing_date', 'completion_date', 'acceptance_date', 'observations', 'notes'])));
            $this->assertDates($c->only(['completion_date', 'acceptance_date']) + ['completion_date' => null]);
            $c->save();
        });
    }

    private function assertDates(array $d): void
    {
        $done = $d['completion_date'] ?? null;
        $acc = $d['acceptance_date'] ?? null;
        if ($done && $acc && \Illuminate\Support\Carbon::parse($acc)->lt(\Illuminate\Support\Carbon::parse($done))) {
            throw ApiException::unprocessable('DATES', 'La recepción provisional no puede ser anterior a la terminación.');
        }
    }

    public function submit(Project $p): void
    {
        $this->mutate($p, ['DRAFT'], function (Project $p, Closing $c) {
            $this->assertReady($p, $c);
            $c->update(['status' => 'SUBMITTED', 'submitted_by' => app(RequestContext::class)->userId(), 'submitted_at' => now(), 'return_reason' => null]);
        });
    }

    public function returnToDraft(Project $p, ?string $reason): void
    {
        $this->mutate($p, ['SUBMITTED'], fn (Project $p, Closing $c) => $c->update(['status' => 'DRAFT', 'return_reason' => $reason, 'submitted_by' => null, 'submitted_at' => null]));
    }

    /** Aprueba el cierre: congela cuadro, liquidación y tasa, y la obra queda terminada. */
    public function approve(Project $p): void
    {
        $this->mutate($p, ['SUBMITTED'], function (Project $p, Closing $c) {
            $me = app(RequestContext::class)->userId();
            if (in_array($me, [$c->created_by, $c->submitted_by], true)) {
                throw ApiException::forbidden('Quien elabora o envía el cierre no puede aprobarlo. Debe aprobarlo otra persona.', 'SELF_APPROVAL');
            }
            $this->assertReady($p, $c);
            $rate = $this->rates->rateFor($p->rate_type, $c->closing_date->toDateString());
            $c->fill(['rate_type' => $p->rate_type, 'rate' => $rate?->rate, 'rate_date' => $rate?->rate_date]);
            $c->fill(['snapshot' => $this->compute($p, $c), 'status' => 'APPROVED', 'approved_by' => $me, 'approved_at' => now()])->save();
            $p->update(['status' => 'FINISHED']);
        });
    }

    public function delete(Project $p): void
    {
        $this->mutate($p, ['DRAFT'], fn (Project $p, Closing $c) => $c->delete());
    }

    private function assertReady(Project $p, Closing $c): void
    {
        $errors = collect($this->compute($p, $c)['checks'])->where('level', 'error');
        if ($errors->isNotEmpty()) {
            throw ApiException::unprocessable('CLOSING_BLOCKED', $errors->pluck('message')->implode(' '), ['items' => $errors->pluck('items')->flatten()->values()->all()]);
        }
    }
}
