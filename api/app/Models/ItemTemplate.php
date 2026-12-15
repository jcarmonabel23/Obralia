<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ItemTemplate extends Model
{
    use HasUuids, BelongsToCompany, TracksUser;

    protected $table = 'item_templates';

    protected $fillable = ['price_book_id', 'code', 'covenin_code', 'description', 'unit_code', 'yield', 'yield_unit', 'reference_price', 'notes', 'is_active', 'metadata'];

    protected function casts(): array
    {
        return ['yield' => 'decimal:6', 'reference_price' => 'decimal:4', 'is_active' => 'boolean', 'metadata' => 'array'];
    }

    public function lines()
    {
        return $this->hasMany(ItemTemplateInput::class)->orderBy('order_list');
    }

    public function priceBook()
    {
        return $this->belongsTo(PriceBook::class);
    }
}
