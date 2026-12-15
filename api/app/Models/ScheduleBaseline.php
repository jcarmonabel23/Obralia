<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ScheduleBaseline extends Model
{
    use BelongsToCompany, HasUuids, TracksUser;

    protected $table = 'schedule_baselines';

    protected $fillable = ['project_id', 'name', 'start_date', 'finish_date', 'total', 'currency_code', 'is_active', 'data'];

    protected function casts(): array
    {
        return ['start_date' => 'date:Y-m-d', 'finish_date' => 'date:Y-m-d', 'total' => 'decimal:4', 'is_active' => 'boolean', 'data' => 'array'];
    }
}
