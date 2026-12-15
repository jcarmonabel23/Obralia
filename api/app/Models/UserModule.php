<?php

namespace App\Models;

use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class UserModule extends Model
{
    use HasUuids, TracksUser;

    protected $table = 'user_modules';

    protected $fillable = ['user_id', 'company_id', 'module_code', 'role_ids', 'permissions'];

    protected function casts(): array
    {
        return ['role_ids' => 'array', 'permissions' => 'array'];
    }

}
