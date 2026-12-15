<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ValuationDeduction extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'valuation_deductions';

    public const BASES = ['GROSS', 'NET', 'VAT'];

    protected $fillable = ['project_id', 'valuation_id', 'name', 'base', 'pct', 'amount', 'order_list'];

    protected function casts(): array
    {
        return ['pct' => 'decimal:4', 'amount' => 'decimal:4'];
    }
}
