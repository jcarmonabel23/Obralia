<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ScheduleDependency extends Model
{
    use BelongsToCompany, HasUuids, TracksUser;

    protected $table = 'schedule_dependencies';

    protected $fillable = ['project_id', 'predecessor_id', 'successor_id', 'dep_type', 'pct', 'lag_days'];

    protected function casts(): array
    {
        return ['pct' => 'decimal:2', 'lag_days' => 'integer'];
    }
}
