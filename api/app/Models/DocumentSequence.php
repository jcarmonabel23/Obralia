<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TracksUser;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class DocumentSequence extends Model
{
    use HasUuids, BelongsToCompany;

    protected $table = 'document_sequences';

    protected $fillable = ['code', 'name', 'prefix', 'next_number', 'padding'];

    protected function casts(): array
    {
        return [];
    }

}
