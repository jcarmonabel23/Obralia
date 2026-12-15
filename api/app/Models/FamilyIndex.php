<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class FamilyIndex extends Model
{
    use HasUuids, BelongsToCompany;

    protected $table = 'family_indexes';

    protected $fillable = ['family_id', 'year', 'month', 'value', 'source'];

    protected function casts(): array
    {
        return ['value' => 'decimal:6'];
    }

}
