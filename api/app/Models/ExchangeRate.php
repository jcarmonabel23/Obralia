<?php

namespace App\Models;


use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ExchangeRate extends Model
{
    use HasUuids;

    protected $table = 'exchange_rates';

    protected $fillable = ['rate_date', 'base_currency', 'quote_currency', 'rate_type', 'rate', 'source', 'status', 'notes', 'metadata', 'created_by', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['rate_date' => 'date:Y-m-d', 'rate' => 'decimal:8', 'metadata' => 'array', 'approved_at' => 'datetime'];
    }

}
