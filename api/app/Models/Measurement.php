<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Measurement extends Model
{
    use BelongsToCompany, HasUuids, TracksUser;

    protected $table = 'measurements';

    protected $fillable = ['project_id', 'budget_item_id', 'measured_on', 'description', 'length', 'width', 'height', 'times', 'quantity',
        'status', 'approved_by', 'approved_at', 'valuation_id'];

    protected function casts(): array
    {
        return [
            'measured_on' => 'date:Y-m-d', 'length' => 'decimal:4', 'width' => 'decimal:4', 'height' => 'decimal:4', 'times' => 'decimal:4',
            'quantity' => 'decimal:4', 'approved_at' => 'datetime',
        ];
    }
}
