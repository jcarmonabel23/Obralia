<?php

namespace App\Http\Controllers\Api\V1\Prices;

use App\Http\Controllers\Api\V1\CrudController;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class UnitsController extends CrudController
{
    protected array $filters = ['is_active'];

    protected function model(): string
    {
        return Unit::class;
    }

    protected function rules(Request $request, ?Model $record): array
    {
        $req = $record ? 'sometimes' : 'required';

        return [
            'code' => [$req, 'string', 'max:20'],
            'name' => [$req, 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function beforeSave(Model $record, array $data, Request $request): array
    {
        if (isset($data['code'])) {
            $data['code'] = mb_strtoupper(trim($data['code']));
        }

        return $data;
    }
}
