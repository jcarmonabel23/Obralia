<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Acta de modificación de obra: aumentos, disminuciones y obras extras. */
class ChangeOrder extends Model
{
    use BelongsToCompany, HasUuids, TracksUser;

    protected $table = 'change_orders';

    public const STATUSES = ['DRAFT', 'SUBMITTED', 'APPROVED'];

    protected $fillable = ['project_id', 'number', 'title', 'order_date', 'reason', 'status', 'increases', 'decreases', 'extras', 'net',
        'submitted_by', 'submitted_at', 'approved_by', 'approved_at', 'return_reason', 'notes'];

    protected function casts(): array
    {
        return [
            'order_date' => 'date:Y-m-d', 'increases' => 'decimal:4', 'decreases' => 'decimal:4', 'extras' => 'decimal:4', 'net' => 'decimal:4',
            'submitted_at' => 'datetime', 'approved_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(ChangeOrderLine::class);
    }
}
