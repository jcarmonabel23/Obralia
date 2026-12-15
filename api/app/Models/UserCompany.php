<?php

namespace App\Models;


use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class UserCompany extends Model
{
    use HasUuids;

    protected $table = 'user_companies';

    protected $fillable = ['user_id', 'company_id', 'is_default', 'is_company_admin', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'is_company_admin' => 'boolean', 'is_active' => 'boolean'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}
