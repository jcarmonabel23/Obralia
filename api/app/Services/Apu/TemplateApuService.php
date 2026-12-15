<?php

namespace App\Services\Apu;

use App\Models\Bonus;
use App\Models\ItemTemplate;
use App\Services\Companies\ParameterService;
use App\Services\Rates\RateService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Arma el APU de una partida modelo en la moneda pedida, con los parámetros de la empresa activa. */
final class TemplateApuService
{
    public function __construct(
        private ApuCalculator $calc,
        private ParameterService $params,
        private RateService $rates,
    ) {}

    public function forTemplate(ItemTemplate $tpl, ?string $currency = null, ?string $rateType = null, ?string $date = null, array $overrides = []): array
    {
        $currency ??= $tpl->priceBook?->currency_code ?? $this->params->get('currency.contract_default', 'USD');
        $rateType ??= $this->params->get('currency.rate_type_default', 'BCV');
        $tpl->loadMissing('lines.input');

        $factors = [];
        $rateUsed = null;
        $conv = function (string $amount, string $from) use ($currency, $rateType, $date, &$factors, &$rateUsed): string {
            if (! isset($factors[$from])) {
                $f = $this->rates->factor($from, $currency, $rateType, $date);
                $factors[$from] = $f['factor'];
                $rateUsed ??= $f['rate'];
            }

            return (string) BigDecimal::of($amount)->multipliedBy($factors[$from])->toScale(6, RoundingMode::HALF_UP);
        };

        $item = ['yield' => (string) $tpl->yield, 'materials' => [], 'equipment' => [], 'labor' => []];
        foreach ($tpl->lines as $line) {
            $in = $line->input;
            if (! $in) {
                continue;
            }
            $base = [
                'inputId' => $in->id, 'code' => $in->code, 'description' => $in->description, 'unit' => $in->unit_code,
                'quantity' => (string) $line->quantity, 'price' => $conv((string) $in->price, $in->currency_code),
                'originalPrice' => (string) $in->price, 'originalCurrency' => $in->currency_code,
            ];
            match ($in->input_type) {
                'MATERIAL' => $item['materials'][] = $base + ['waste_pct' => (string) ($line->waste_pct ?? $in->waste_pct)],
                'EQUIPMENT' => $item['equipment'][] = $base + ['depreciation' => (string) ($line->depreciation ?? $in->depreciation)],
                'LABOR' => $item['labor'][] = $base,
            };
        }

        $bonuses = Bonus::where('is_active', true)->orderBy('order_list')->get()->map(fn (Bonus $b) => [
            'name' => $b->name,
            'amount' => $conv((string) $b->amount, $b->currency_code),
            'salary_limit' => $b->salary_limit === null ? null : $conv((string) $b->salary_limit, $b->currency_code),
        ])->all();

        $p = [
            'social_benefits_pct' => $overrides['social_benefits_pct'] ?? $this->params->get('budget.social_benefits_pct'),
            'admin_pct' => $overrides['admin_pct'] ?? $this->params->get('budget.admin_pct'),
            'utility_pct' => $overrides['utility_pct'] ?? $this->params->get('budget.utility_pct'),
            'financing_pct' => $overrides['financing_pct'] ?? $this->params->get('budget.financing_pct'),
            'hours_per_day' => $this->params->get('budget.hours_per_day'),
            'round_intermediate' => $this->params->get('budget.round_intermediate'),
            'unit_price_decimals' => $this->params->get('budget.unit_price_decimals'),
            'bonuses' => ($overrides['include_bonuses'] ?? true) ? $bonuses : [],
        ];

        $result = $this->calc->calculate($item, $p);

        return $result + [
            'currency' => $currency,
            'rateType' => $rateType,
            'rate' => $rateUsed?->rate,
            'rateDate' => $rateUsed?->rate_date?->toDateString(),
            'referencePrice' => $tpl->reference_price === null ? null : (string) $tpl->reference_price,
            'referenceCurrency' => $tpl->priceBook?->currency_code,
        ];
    }
}
