<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ScheduleTask extends Model
{
    use BelongsToCompany, HasUuids, TracksUser;

    protected $table = 'schedule_tasks';

    protected $fillable = ['project_id', 'budget_item_id', 'crews', 'duration_days', 'min_start'];

    protected function casts(): array
    {
        return ['crews' => 'decimal:2', 'duration_days' => 'integer', 'min_start' => 'date:Y-m-d'];
    }
}
