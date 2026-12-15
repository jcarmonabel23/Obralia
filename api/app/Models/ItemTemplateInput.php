<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ItemTemplateInput extends Model
{
    use HasUuids, BelongsToCompany;

    protected $table = 'item_template_inputs';

    protected $fillable = ['item_template_id', 'input_id', 'quantity', 'waste_pct', 'depreciation', 'order_list'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:6', 'waste_pct' => 'decimal:4', 'depreciation' => 'decimal:6'];
    }

    public function input()
    {
        return $this->belongsTo(Input::class);
    }
}
