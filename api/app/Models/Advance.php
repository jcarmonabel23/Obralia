<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Advance extends Model
{
    use BelongsToCompany, HasUuids, TracksUser;

    protected $table = 'advances';

    protected $fillable = ['project_id', 'received_on', 'reference', 'amount', 'notes'];

    protected function casts(): array
    {
        return ['received_on' => 'date:Y-m-d', 'amount' => 'decimal:4'];
    }
}
