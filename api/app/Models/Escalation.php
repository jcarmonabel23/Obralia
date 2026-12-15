<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Reconsideración de precios de una valuación aprobada. */
class Escalation extends Model
{
    use BelongsToCompany, HasUuids, TracksUser;

    protected $table = 'escalations';

    public const METHODS = ['POLYNOMIAL', 'INPUTS', 'EXCHANGE'];

    protected $fillable = ['project_id', 'number', 'valuation_id', 'method', 'escalation_date', 'base_month', 'current_month', 'base_rate', 'current_rate',
        'status', 'valued', 'amortization', 'gross', 'advance_share', 'variation', 'checks',
        'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'return_reason', 'notes'];

    protected function casts(): array
    {
        return [
            'escalation_date' => 'date:Y-m-d', 'base_month' => 'date:Y-m-d', 'current_month' => 'date:Y-m-d',
            'base_rate' => 'decimal:8', 'current_rate' => 'decimal:8',
            'valued' => 'decimal:4', 'amortization' => 'decimal:4', 'gross' => 'decimal:4', 'advance_share' => 'decimal:4', 'variation' => 'decimal:4', 'checks' => 'array',
            'submitted_at' => 'datetime', 'approved_at' => 'datetime',
        ];
    }
}
