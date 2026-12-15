<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ProjectInput extends Model
{
    use BelongsToCompany, HasUuids, TracksUser;

    protected $table = 'project_inputs';

    protected $fillable = ['project_id', 'source_input_id', 'input_type', 'code', 'description', 'unit_code', 'family_id', 'price', 'currency_code', 'waste_pct', 'depreciation'];

    protected function casts(): array
    {
        return ['price' => 'decimal:6', 'waste_pct' => 'decimal:4', 'depreciation' => 'decimal:6'];
    }
}
