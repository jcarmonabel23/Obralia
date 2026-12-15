<?php

namespace App\Http\Controllers\Api\V1\Settings;

use App\Http\Controllers\Api\V1\CrudController;
use App\Models\Bonus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Bonos por trabajador y día que se suman a la mano de obra del APU (p. ej. alimentación). */
class BonusesController extends CrudController
{
    protected array $sortable = ['code', 'name', 'order_list'];

    protected string $defaultSort = 'order_list';

    protected function model(): string
    {
        return Bonus::class;
    }

    protected function rules(Request $request, ?Model $record): array
    {
        $req = $record ? 'sometimes' : 'required';

        return [
            'code' => [$req, 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/'],
            'name' => [$req, 'string', 'max:150'],
            'amount' => [$req, 'numeric', 'min:0', 'max:99999999'],
            'currency_code' => [$req, Rule::in(['USD', 'VES'])],
            'salary_limit' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'order_list' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
