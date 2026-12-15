<?php

namespace App\Models;


use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class UserOtp extends Model
{
    use HasUuids;

    protected $table = 'user_otps';

    protected $fillable = ['user_id', 'purpose', 'challenge_hash', 'code_hash', 'attempts', 'expires_at', 'consumed_at', 'ip'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'consumed_at' => 'datetime'];
    }

    public const UPDATED_AT = null;
}
