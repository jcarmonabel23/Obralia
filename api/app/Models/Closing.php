<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Cierre de una obra. */
class Closing extends Model
{
    use BelongsToCompany, HasUuids, TracksUser;

    protected $table = 'closings';

    protected $fillable = ['project_id', 'closing_date', 'completion_date', 'acceptance_date', 'observations', 'notes', 'status', 'rate_type', 'rate', 'rate_date',
        'snapshot', 'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'return_reason'];

    protected function casts(): array
    {
        return [
            'closing_date' => 'date:Y-m-d', 'completion_date' => 'date:Y-m-d', 'acceptance_date' => 'date:Y-m-d', 'rate_date' => 'date:Y-m-d',
            'rate' => 'decimal:8', 'snapshot' => 'array', 'submitted_at' => 'datetime', 'approved_at' => 'datetime',
        ];
    }

    /** La obra tiene su cierre aprobado: ya no admite valuaciones, mediciones, actas ni reconsideraciones. */
    public static function assertOpen(string $projectId): void
    {
        if (static::where('project_id', $projectId)->where('status', 'APPROVED')->exists()) {
            throw \App\Exceptions\ApiException::conflict('PROJECT_CLOSED', 'La obra está cerrada: su cierre está aprobado y ya no admite cambios.');
        }
    }
}
