<?php

namespace App\Http\Controllers\Api\V1\Prices;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\CrudController;
use App\Models\Input;
use App\Models\InputPriceHistory;
use App\Support\Context\RequestContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Insumos: materiales, equipos y mano de obra de una base de precios. */
class InputsController extends CrudController
{
    protected array $searchable = ['code', 'description', 'supplier'];

    protected array $filters = ['price_book_id', 'input_type', 'family_id', 'currency_code', 'is_active'];

    protected array $sortable = ['code', 'description', 'price', 'price_date', 'updated_at'];

    protected function model(): string
    {
        return Input::class;
    }

    protected function query(Request $request): Builder
    {
        return Input::query()->with('family:id,code,name')
            ->addSelect(['inputs.*', 'uses_count' => DB::table('item_template_inputs')->whereColumn('input_id', 'inputs.id')->selectRaw('count(*)')]);
    }

    protected function transform(Model $m): array
    {
        $a = $m->toArray();
        $a['family_name'] = $m->family ? "{$m->family->code} · {$m->family->name}" : null;
        unset($a['family']);

        return $a;
    }

    protected function rules(Request $request, ?Model $record): array
    {
        $req = $record ? 'sometimes' : 'required';

        return [
            'price_book_id' => [$req, 'uuid', Rule::exists('price_books', 'id')],
            'input_type' => [$req, Rule::in(Input::TYPES)],
            'code' => [$req, 'string', 'max:30'],
            'description' => [$req, 'string', 'max:500'],
            'unit_code' => ['nullable', 'string', 'max:20'],
            'family_id' => ['nullable', 'uuid', Rule::exists('input_families', 'id')],
            'price' => [$req, 'numeric', 'min:0', 'max:9999999999999'],
            'currency_code' => [$req, Rule::in(['USD', 'VES'])],
            'waste_pct' => ['sometimes', 'numeric', 'min:0', 'max:500'],
            'depreciation' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'supplier' => ['nullable', 'string', 'max:200'],
            'price_date' => ['nullable', 'date_format:Y-m-d'],
            'is_imported' => ['sometimes', 'boolean'],
            'national_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function beforeSave(Model $record, array $data, Request $request): array
    {
        if ($record->exists && isset($data['input_type']) && $data['input_type'] !== $record->input_type) {
            throw ApiException::unprocessable('TYPE_LOCKED', 'No se puede cambiar el tipo de un insumo existente.');
        }
        if ($record->exists && isset($data['price_book_id']) && $data['price_book_id'] !== $record->price_book_id) {
            throw ApiException::unprocessable('BOOK_LOCKED', 'No se puede mover un insumo a otra base de precios.');
        }
        if ($record->exists && ((isset($data['price']) && ! BigDecimal::of((string) $data['price'])->isEqualTo(BigDecimal::of((string) $record->price)))
            || (isset($data['currency_code']) && $data['currency_code'] !== $record->currency_code))) {
            InputPriceHistory::create(['input_id' => $record->id, 'price' => $record->price, 'currency_code' => $record->currency_code,
                'price_date' => $record->price_date?->toDateString(), 'changed_by' => app(RequestContext::class)->userId()]);
            $data['price_date'] ??= now()->toDateString();
        }
        if (isset($data['code'])) {
            $data['code'] = mb_strtoupper(trim($data['code']));
        }

        return $data;
    }

    public function history(string $id): JsonResponse
    {
        $input = Input::findOrFail($id);

        return response()->json(['data' => InputPriceHistory::where('input_id', $input->id)->orderByDesc('created_at')->limit(100)->get()]);
    }

    /** Ajuste masivo de precios por porcentaje (p. ej. inflación), con historial. */
    public function adjust(Request $request): JsonResponse
    {
        $d = $request->validate([
            'price_book_id' => ['required', 'uuid', Rule::exists('price_books', 'id')],
            'input_type' => ['nullable', Rule::in(Input::TYPES)],
            'family_id' => ['nullable', 'uuid'],
            'percent' => ['required', 'numeric', 'min:-90', 'max:1000', 'not_in:0'],
        ]);
        $factor = BigDecimal::one()->plus(BigDecimal::of((string) $d['percent'])->dividedBy(100, 10, RoundingMode::HALF_UP));
        $uid = app(RequestContext::class)->userId();
        $n = DB::transaction(function () use ($d, $factor, $uid) {
            $q = Input::where('price_book_id', $d['price_book_id'])
                ->when($d['input_type'] ?? null, fn ($w, $t) => $w->where('input_type', $t))
                ->when($d['family_id'] ?? null, fn ($w, $f) => $w->where('family_id', $f));
            DB::table('input_price_histories')->insertUsing(
                ['id', 'company_id', 'input_id', 'price', 'currency_code', 'price_date', 'changed_by', 'created_at'],
                (clone $q)->toBase()->selectRaw('gen_random_uuid(), company_id, id, price, currency_code, price_date, ?::uuid, now()', [$uid])
            );

            return (clone $q)->update(['price' => DB::raw('round(price * '.((string) $factor).', 4)'), 'price_date' => now()->toDateString(), 'updated_by' => $uid]);
        });

        return response()->json(['ok' => true, 'updated' => $n]);
    }
}
