<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ValuationItem extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'valuation_items';

    protected $fillable = ['project_id', 'valuation_id', 'budget_item_id', 'quantity', 'unit_price', 'amount'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:4', 'unit_price' => 'decimal:4', 'amount' => 'decimal:4'];
    }
}
