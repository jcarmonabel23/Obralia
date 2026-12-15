<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ProjectUser extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'project_users';

    protected $fillable = ['project_id', 'user_id', 'created_by'];
}
