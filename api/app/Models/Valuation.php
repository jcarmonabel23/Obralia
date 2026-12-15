<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Valuation extends Model
{
    use BelongsToCompany, HasUuids, TracksUser;

    protected $table = 'valuations';

    public const STATUSES = ['DRAFT', 'SUBMITTED', 'APPROVED'];

    protected $fillable = ['project_id', 'number', 'label', 'period_start', 'period_end', 'valuation_date', 'is_final', 'status', 'currency_code',
        'vat_pct', 'advance_pct', 'gross', 'amortization', 'net', 'vat', 'deductions', 'payable', 'rate_type', 'rate', 'rate_date',
        'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'return_reason', 'notes'];

    protected function casts(): array
    {
        return [
            'period_start' => 'date:Y-m-d', 'period_end' => 'date:Y-m-d', 'valuation_date' => 'date:Y-m-d', 'rate_date' => 'date:Y-m-d',
            'is_final' => 'boolean', 'vat_pct' => 'decimal:4', 'advance_pct' => 'decimal:4', 'gross' => 'decimal:4', 'amortization' => 'decimal:4',
            'net' => 'decimal:4', 'vat' => 'decimal:4', 'deductions' => 'decimal:4', 'payable' => 'decimal:4', 'rate' => 'decimal:8',
            'submitted_at' => 'datetime', 'approved_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(ValuationItem::class);
    }

    public function deductionLines(): HasMany
    {
        return $this->hasMany(ValuationDeduction::class)->orderBy('order_list');
    }
}
