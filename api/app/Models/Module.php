<?php

namespace App\Models;


use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Module extends Model
{
    use HasUuids;

    protected $table = 'catalogs_modules';

    protected $fillable = ['code', 'parent_code', 'name', 'description', 'icon', 'route', 'scope', 'permissions', 'order_list', 'is_offline', 'offline_message', 'is_active'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'is_offline' => 'boolean', 'is_active' => 'boolean'];
    }

}
