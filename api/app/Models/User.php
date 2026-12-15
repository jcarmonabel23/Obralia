<?php

namespace App\Models;

use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasUuids, Notifiable, TracksUser;

    protected $table = 'users';

    protected $fillable = [
        'name', 'email', 'id_number', 'phone', 'position', 'password', 'must_change_password',
        'password_changed_at', 'is_platform_admin', 'is_active', 'otp_enabled', 'failed_attempts', 'locked_until',
        'last_login_at', 'last_login_ip', 'preferences',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'is_platform_admin' => 'boolean',
            'is_active' => 'boolean',
            'otp_enabled' => 'boolean',
            'password_changed_at' => 'datetime',
            'locked_until' => 'datetime',
            'last_login_at' => 'datetime',
            'preferences' => 'array',
        ];
    }

    public function memberships()
    {
        return $this->hasMany(UserCompany::class);
    }

    public function companies()
    {
        return $this->belongsToMany(Company::class, 'user_companies')
            ->withPivot(['is_default', 'is_company_admin', 'is_active']);
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }
}
