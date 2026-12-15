<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Bonus extends Model
{
    use HasUuids, BelongsToCompany, TracksUser;

    protected $table = 'bonuses';

    protected $fillable = ['code', 'name', 'amount', 'currency_code', 'salary_limit', 'is_active', 'order_list'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'salary_limit' => 'decimal:4', 'is_active' => 'boolean'];
    }

}
