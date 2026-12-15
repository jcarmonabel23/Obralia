<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\CrudController;
use App\Models\Signature;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** Hasta seis firmas para presupuestos y análisis de precios. */
class SignaturesController extends CrudController
{
    protected array $searchable = ['title', 'name'];

    protected array $sortable = ['position'];

    protected string $defaultSort = 'position';

    protected function model(): string
    {
        return Signature::class;
    }

    protected function rules(Request $request, ?Model $record): array
    {
        $req = $record ? 'sometimes' : 'required';

        return [
            'position' => [$req, 'integer', 'min:1', 'max:6'],
            'title' => [$req, 'string', 'max:100'],
            'name' => ['nullable', 'string', 'max:150'],
            'id_number' => ['nullable', 'string', 'max:30'],
            'civ_number' => ['nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
