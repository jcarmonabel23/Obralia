<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class BudgetItemInput extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'budget_item_inputs';

    protected $fillable = ['project_id', 'budget_item_id', 'project_input_id', 'quantity', 'waste_pct', 'depreciation', 'order_list'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:6', 'waste_pct' => 'decimal:4', 'depreciation' => 'decimal:6'];
    }

    public function input()
    {
        return $this->belongsTo(ProjectInput::class, 'project_input_id');
    }
}
