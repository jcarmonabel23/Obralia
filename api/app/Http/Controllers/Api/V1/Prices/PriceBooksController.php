<?php

namespace App\Http\Controllers\Api\V1\Prices;

use App\Http\Controllers\Api\V1\CrudController;
use App\Models\PriceBook;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Bases de precios de la empresa: cada una es independiente, con su moneda y fecha de precios. */
class PriceBooksController extends CrudController
{
    protected array $filters = ['is_active', 'currency_code', 'source'];

    protected array $sortable = ['code', 'name', 'price_date', 'created_at'];

    protected function model(): string
    {
        return PriceBook::class;
    }

    protected function query(Request $request): Builder
    {
        return PriceBook::query()->select('price_books.*')
            ->selectSub(DB::table('inputs')->whereColumn('inputs.price_book_id', 'price_books.id')->where('input_type', 'MATERIAL')->selectRaw('count(*)'), 'materials_count')
            ->selectSub(DB::table('inputs')->whereColumn('inputs.price_book_id', 'price_books.id')->where('input_type', 'EQUIPMENT')->selectRaw('count(*)'), 'equipment_count')
            ->selectSub(DB::table('inputs')->whereColumn('inputs.price_book_id', 'price_books.id')->where('input_type', 'LABOR')->selectRaw('count(*)'), 'labor_count')
            ->selectSub(DB::table('item_templates')->whereColumn('item_templates.price_book_id', 'price_books.id')->selectRaw('count(*)'), 'items_count');
    }

    protected function rules(Request $request, ?Model $record): array
    {
        $req = $record ? 'sometimes' : 'required';

        return [
            'code' => [$req, 'string', 'max:30', 'regex:/^[A-Z0-9_-]+$/'],
            'name' => [$req, 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:500'],
            'currency_code' => [$req, Rule::in(['USD', 'VES'])],
            'price_date' => ['nullable', 'date_format:Y-m-d'],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function afterSave(Model $record, Request $request): void
    {
        if ($record->is_default) {
            PriceBook::where('id', '!=', $record->id)->where('is_default', true)->update(['is_default' => false]);
        }
    }
}
