<?php

namespace App\Services\Projects;

use App\Exceptions\ApiException;
use App\Models\Bonus;
use App\Models\BudgetItem;
use App\Models\BudgetItemInput;
use App\Models\DocumentSequence;
use App\Models\Project;
use App\Models\ProjectInput;
use App\Models\ProjectUser;
use App\Models\ScheduleDependency;
use App\Models\ScheduleTask;
use App\Services\Companies\ParameterService;
use App\Services\Rates\RateService;
use App\Support\Context\RequestContext;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Alta, edición y copia de obras. */
final class ProjectService
{
    /** Parámetros que la obra copia de la empresa al crearse. */
    private const PARAMS = ['social_benefits_pct', 'admin_pct', 'utility_pct', 'financing_pct', 'vat_pct', 'vat_application', 'hours_per_day', 'round_intermediate', 'unit_price_decimals'];

    /** Datos que cambian el presupuesto: no se tocan con el presupuesto protegido. */
    private const BUDGET_FIELDS = ['budget_date', 'currency_code', 'rate_type', ...self::PARAMS];

    public function __construct(private BudgetService $budget, private ParameterService $params, private RateService $rates) {}

    /** Parámetros vigentes de la empresa, para copiarlos a la obra. */
    public function companyDefaults(): array
    {
        $out = [];
        foreach (self::PARAMS as $k) {
            $out[$k] = $this->params->get("budget.{$k}");
        }

        return $out + ['bonuses' => Bonus::where('is_active', true)->orderBy('order_list')->get()->map(fn (Bonus $b) => [
            'name' => $b->name, 'amount' => (string) $b->amount, 'currency' => $b->currency_code,
            'salary_limit' => $b->salary_limit === null ? null : (string) $b->salary_limit,
        ])->all()];
    }

    public function create(array $data): Project
    {
        return DB::transaction(function () use ($data) {
            $data = array_filter($data, fn ($v) => $v !== null);
            $code = mb_strtoupper(trim($data['code'] ?? ''));
            $data['code'] = $code !== '' ? $code : $this->nextCode();
            $p = new Project($data + [
                'budget_date' => now()->toDateString(),
                'currency_code' => $this->params->get('currency.contract_default', 'USD'),
                'rate_type' => $this->params->get('currency.rate_type_default', 'BCV'),
            ] + $this->companyDefaults());
            $this->freezeRate($p);
            $p->save();
            $this->assignCreator($p);

            return $p->refresh();
        });
    }

    public function update(Project $project, array $data): Project
    {
        return DB::transaction(function () use ($project, $data) {
            $p = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            if (isset($data['code'])) {
                $data['code'] = mb_strtoupper(trim($data['code']));
            }
            $fromCurrency = $p->currency_code;
            $p->fill($data);
            if (! $p->isDirty(self::BUDGET_FIELDS)) {
                $p->save();

                return $p->refresh();
            }
            $this->budget->assertEditable($p);
            if ($p->isDirty(['budget_date', 'rate_type'])) {
                $this->freezeRate($p);
            }
            $p->save();
            if ($p->currency_code !== $fromCurrency) {
                $this->convertAssumedPrices($p, $fromCurrency);
            }
            $this->budget->recalculate($p);
            $this->budget->updateTotals($p);

            return $p->refresh();
        });
    }

    /** Toma la última tasa APROBADA a la fecha del presupuesto; no se admite escribirla a mano en la obra. */
    public function freezeRate(Project $p): void
    {
        $rate = $this->rates->rateFor($p->rate_type, $p->budget_date->toDateString());
        $p->budget_rate = $rate?->rate;
        $p->budget_rate_date = $rate?->rate_date;
    }

    /** Vuelve a copiar los porcentajes y bonos de la empresa a la obra. */
    public function syncParameters(Project $p): void
    {
        $p->fill($this->companyDefaults())->save();
    }

    private function convertAssumedPrices(Project $p, string $from): void
    {
        $scale = max(2, (int) $p->unit_price_decimals);
        foreach (BudgetItem::where('project_id', $p->id)->whereNotNull('assumed_price')->get() as $it) {
            $it->update(['assumed_price' => (string) $this->budget->toContract($p, $it->assumed_price, $from)->toScale($scale, RoundingMode::HALF_UP)]);
        }
    }

    private function assignCreator(Project $p): void
    {
        if ($uid = app(RequestContext::class)->userId()) {
            ProjectUser::create(['project_id' => $p->id, 'user_id' => $uid, 'created_by' => $uid]);
        }
    }

    private function nextCode(): string
    {
        $seq = DocumentSequence::where('code', 'BUDGET')->lockForUpdate()->first();
        if (! $seq) {
            throw ApiException::unprocessable('CODE_REQUIRED', 'Escriba el código de la obra.');
        }
        do {
            $code = $seq->prefix.str_pad((string) $seq->next_number, $seq->padding, '0', STR_PAD_LEFT);
            $seq->next_number++;
        } while (Project::where('code', $code)->exists());
        $seq->save();

        return $code;
    }

    /** Elimina una obra en etapa de presupuesto con todo su contenido. */
    public function delete(Project $project): void
    {
        DB::transaction(function () use ($project) {
            $p = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $this->budget->assertEditable($p);
            if ($p->status !== 'BUDGET') {
                throw ApiException::conflict('PROJECT_STARTED', 'Solo se eliminan obras en etapa de presupuesto. Puede marcarla como cancelada.');
            }
            // Primero las partidas: sus APU impiden borrar los insumos de la obra en cascada.
            BudgetItem::where('project_id', $p->id)->delete();
            $p->delete();
        });
    }

    /** Copia una obra con todo su presupuesto. La copia nace desprotegida y en estado Presupuesto. */
    public function duplicate(Project $src, string $code, string $name): Project
    {
        return DB::transaction(function () use ($src, $code, $name) {
            $copy = $src->replicate();
            $copy->fill(['code' => mb_strtoupper(trim($code)), 'name' => $name, 'status' => 'BUDGET', 'is_protected' => false, 'protected_at' => null, 'protected_by' => null]);
            $copy->created_by = app(RequestContext::class)->userId();
            $copy->save();
            $this->assignCreator($copy);

            $map = []; // id original => id de la copia
            $clone = function (string $class, array $refs) use ($src, $copy, &$map) {
                foreach ($class::where('project_id', $src->id)->get()->chunk(200) as $chunk) {
                    $rows = [];
                    foreach ($chunk as $r) {
                        // Las obras extras son del contrato de la obra original, no del presupuesto: no se copian.
                        if (($r instanceof BudgetItem && $r->origin === 'EXTRA') || collect($refs)->contains(fn ($col) => ! isset($map[$r->{$col}]))) {
                            continue;
                        }
                        $a = $r->getAttributes();
                        $map[$r->id] = (string) Str::uuid();
                        $a['id'] = $map[$r->id];
                        $a['project_id'] = $copy->id;
                        $a['created_at'] = $a['updated_at'] = now();
                        foreach ($refs as $col) {
                            $a[$col] = $map[$a[$col]];
                        }
                        $rows[] = $a;
                    }
                    $class::insert($rows);
                }
            };
            $clone(ProjectInput::class, []);
            $clone(BudgetItem::class, []);
            $clone(BudgetItemInput::class, ['budget_item_id', 'project_input_id']);
            // La programación se copia; las líneas base no, porque son la historia de la obra original.
            $clone(ScheduleTask::class, ['budget_item_id']);
            $clone(ScheduleDependency::class, ['predecessor_id', 'successor_id']);

            return $copy->refresh();
        });
    }
}
