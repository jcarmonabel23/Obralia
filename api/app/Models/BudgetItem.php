<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class BudgetItem extends Model
{
    use BelongsToCompany, HasUuids, TracksUser;

    protected $table = 'budget_items';

    protected $fillable = [
        'project_id', 'row_type', 'origin', 'position', 'alt_number', 'code', 'covenin_code', 'description', 'unit_code', 'quantity',
        'yield', 'assumed_price', 'social_benefits_pct', 'admin_pct', 'utility_pct', 'financing_pct', 'materials_unit', 'equipment_unit',
        'labor_unit', 'direct_cost', 'utility_unit', 'calculated_price', 'unit_price', 'total', 'source_template_id', 'notes', 'change_order_id',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4', 'yield' => 'decimal:6', 'assumed_price' => 'decimal:4', 'social_benefits_pct' => 'decimal:6',
            'admin_pct' => 'decimal:6', 'utility_pct' => 'decimal:6', 'financing_pct' => 'decimal:6', 'materials_unit' => 'decimal:4',
            'equipment_unit' => 'decimal:4', 'labor_unit' => 'decimal:4', 'direct_cost' => 'decimal:4', 'utility_unit' => 'decimal:4',
            'calculated_price' => 'decimal:4', 'unit_price' => 'decimal:4', 'total' => 'decimal:4',
        ];
    }

    /** Solo el presupuesto original (sin las obras extras de las actas de modificación). */
    public function scopeOriginal($q)
    {
        return $q->where('origin', '<>', 'EXTRA');
    }

    public function isItem(): bool
    {
        return $this->row_type === 'ITEM';
    }

    public function lines()
    {
        return $this->hasMany(BudgetItemInput::class)->orderBy('order_list');
    }
}
