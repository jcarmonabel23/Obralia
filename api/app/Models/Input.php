<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Input extends Model
{
    use HasUuids, BelongsToCompany, TracksUser;

    protected $table = 'inputs';

    protected $fillable = ['price_book_id', 'input_type', 'code', 'description', 'unit_code', 'family_id', 'price', 'currency_code', 'waste_pct', 'depreciation', 'supplier', 'price_date', 'is_imported', 'national_pct', 'is_active', 'metadata'];

    protected function casts(): array
    {
        return ['price' => 'decimal:4', 'waste_pct' => 'decimal:4', 'depreciation' => 'decimal:6', 'national_pct' => 'decimal:4', 'price_date' => 'date:Y-m-d', 'is_imported' => 'boolean', 'is_active' => 'boolean', 'metadata' => 'array'];
    }

    public const TYPES = ['MATERIAL', 'EQUIPMENT', 'LABOR'];

    public function family()
    {
        return $this->belongsTo(InputFamily::class, 'family_id');
    }

    public function priceBook()
    {
        return $this->belongsTo(PriceBook::class);
    }
}
