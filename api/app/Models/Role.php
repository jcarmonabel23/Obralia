<?php

namespace App\Models;

use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    use HasUuids, TracksUser;

    protected $table = 'roles';

    protected $fillable = ['code', 'name', 'description', 'permissions', 'is_system', 'is_active'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'is_system' => 'boolean', 'is_active' => 'boolean'];
    }

}
