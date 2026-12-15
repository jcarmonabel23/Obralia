<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class InputPriceHistory extends Model
{
    use HasUuids, BelongsToCompany;

    protected $table = 'input_price_histories';

    protected $fillable = ['input_id', 'price', 'currency_code', 'price_date', 'changed_by'];

    protected function casts(): array
    {
        return ['price' => 'decimal:4', 'price_date' => 'date:Y-m-d'];
    }

    public const UPDATED_AT = null;
}
