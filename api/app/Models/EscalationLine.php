<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class EscalationLine extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'escalation_lines';

    protected $fillable = ['project_id', 'escalation_id', 'kind', 'position', 'family_id', 'project_input_id', 'budget_item_id', 'code', 'description',
        'unit_code', 'currency_code', 'coefficient', 'quantity', 'base_value', 'current_value', 'amount', 'variation'];

    protected function casts(): array
    {
        return ['coefficient' => 'decimal:10', 'quantity' => 'decimal:4', 'base_value' => 'decimal:8', 'current_value' => 'decimal:8', 'amount' => 'decimal:4', 'variation' => 'decimal:4'];
    }
}
