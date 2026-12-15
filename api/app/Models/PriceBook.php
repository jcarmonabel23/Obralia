<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class PriceBook extends Model
{
    use HasUuids, BelongsToCompany, TracksUser;

    protected $table = 'price_books';

    protected $fillable = ['code', 'name', 'description', 'currency_code', 'price_date', 'source', 'is_default', 'is_active', 'metadata'];

    protected function casts(): array
    {
        return ['price_date' => 'date:Y-m-d', 'is_default' => 'boolean', 'is_active' => 'boolean', 'metadata' => 'array'];
    }

}
