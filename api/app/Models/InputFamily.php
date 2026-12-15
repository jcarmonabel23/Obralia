<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class InputFamily extends Model
{
    use HasUuids, BelongsToCompany, TracksUser;

    protected $table = 'input_families';

    protected $fillable = ['input_type', 'code', 'name', 'reference', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function indexes()
    {
        return $this->hasMany(FamilyIndex::class, 'family_id');
    }
}
