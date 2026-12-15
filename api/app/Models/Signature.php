<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Signature extends Model
{
    use HasUuids, BelongsToCompany, TracksUser;

    protected $table = 'signatures';

    protected $fillable = ['position', 'title', 'name', 'id_number', 'civ_number', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

}
