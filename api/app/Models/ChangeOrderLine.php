<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ChangeOrderLine extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'change_order_lines';

    public const KINDS = ['INCREASE', 'DECREASE', 'EXTRA'];

    protected $fillable = ['project_id', 'change_order_id', 'budget_item_id', 'kind', 'quantity', 'unit_price', 'amount'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_price' => 'decimal:4', 'amount' => 'decimal:4'];
    }
}
