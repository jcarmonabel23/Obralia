<?php

namespace App\Models;


use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class UserSession extends Model
{
    use HasUuids;

    protected $table = 'user_sessions';

    protected $fillable = ['user_id', 'company_id', 'access_hash', 'access_expires_at', 'refresh_hash', 'previous_refresh_hash', 'refresh_expires_at', 'ip', 'user_agent', 'last_activity_at', 'revoked_at', 'revoke_reason'];

    protected function casts(): array
    {
        return ['access_expires_at' => 'datetime', 'refresh_expires_at' => 'datetime', 'last_activity_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    protected $hidden = ['access_hash', 'refresh_hash', 'previous_refresh_hash'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
