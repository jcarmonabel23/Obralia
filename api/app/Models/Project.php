<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    use BelongsToCompany, HasUuids, TracksUser;

    public const STATUSES = ['BUDGET', 'IN_PROGRESS', 'SUSPENDED', 'FINISHED', 'CANCELLED'];

    protected $table = 'projects';

    protected $fillable = [
        'code', 'name', 'description', 'status', 'contract_number', 'client_name', 'client_rif', 'location', 'city', 'state',
        'start_date', 'duration_days', 'budget_title', 'budget_date', 'price_book_id', 'currency_code', 'rate_type',
        'budget_rate', 'budget_rate_date', 'social_benefits_pct', 'admin_pct', 'utility_pct', 'financing_pct', 'vat_pct',
        'vat_application', 'hours_per_day', 'round_intermediate', 'unit_price_decimals', 'bonuses', 'is_protected',
        'protected_at', 'protected_by', 'subtotal', 'vat_amount', 'total', 'notes', 'metadata', 'work_week', 'holidays', 'advance_pct', 'deductions',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d', 'budget_date' => 'date:Y-m-d', 'budget_rate_date' => 'date:Y-m-d', 'protected_at' => 'datetime',
            'budget_rate' => 'decimal:8', 'social_benefits_pct' => 'decimal:6', 'admin_pct' => 'decimal:6', 'utility_pct' => 'decimal:6',
            'financing_pct' => 'decimal:6', 'vat_pct' => 'decimal:4', 'hours_per_day' => 'decimal:2', 'round_intermediate' => 'boolean',
            'bonuses' => 'array', 'is_protected' => 'boolean', 'subtotal' => 'decimal:4', 'vat_amount' => 'decimal:4', 'total' => 'decimal:4',
            'metadata' => 'array', 'work_week' => 'array', 'holidays' => 'array', 'advance_pct' => 'decimal:4', 'deductions' => 'array',
        ];
    }

    public function items()
    {
        return $this->hasMany(BudgetItem::class)->orderBy('position');
    }

    public function inputs()
    {
        return $this->hasMany(ProjectInput::class);
    }
}
