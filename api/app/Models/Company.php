<?php

namespace App\Models;

use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Company extends Model
{
    use HasUuids, TracksUser;

    protected $table = 'companies';

    protected $fillable = ['code', 'name', 'legal_name', 'rif', 'address', 'city', 'state', 'phone', 'email', 'website', 'legal_rep_name', 'legal_rep_id', 'civ_number', 'rnc_number', 'brand_color', 'is_active', 'metadata'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'metadata' => 'array'];
    }

    public function members()
    {
        return $this->hasMany(UserCompany::class);
    }
}
