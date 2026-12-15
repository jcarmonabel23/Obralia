<?php

namespace App\Http\Controllers\Api\V1\Prices;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\CrudController;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\ItemTemplateInput;
use App\Services\Apu\TemplateApuService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Partidas modelo con su análisis de precio unitario. */
class ItemTemplatesController extends CrudController
{
    protected array $searchable = ['code', 'covenin_code', 'description'];

    protected array $filters = ['price_book_id', 'is_active', 'unit_code'];

    protected array $sortable = ['code', 'covenin_code', 'description', 'yield', 'updated_at'];

    public function __construct(private TemplateApuService $apu) {}

    protected function model(): string
    {
        return ItemTemplate::class;
    }

    protected function query(Request $request): Builder
    {
        return ItemTemplate::query()->select('item_templates.*')
            ->selectSub(DB::table('item_template_inputs')->whereColumn('item_template_id', 'item_templates.id')->selectRaw('count(*)'), 'lines_count');
    }

    protected function rules(Request $request, ?Model $record): array
    {
        $req = $record ? 'sometimes' : 'required';

        return [
            'price_book_id' => [$req, 'uuid', Rule::exists('price_books', 'id')],
            'code' => [$req, 'string', 'max:30'],
            'covenin_code' => ['nullable', 'string', 'max:30'],
            'description' => [$req, 'string', 'max:5000'],
            'unit_code' => ['nullable', 'string', 'max:20'],
            'yield' => [$req, 'numeric', 'gt:0', 'max:99999999'],
            'yield_unit' => ['nullable', 'string', 'max:10'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function beforeSave(Model $record, array $data, Request $request): array
    {
        if ($record->exists && isset($data['price_book_id']) && $data['price_book_id'] !== $record->price_book_id) {
            throw ApiException::unprocessable('BOOK_LOCKED', 'Use "duplicar" para llevar la partida a otra base de precios.');
        }
        if (isset($data['code'])) {
            $data['code'] = mb_strtoupper(trim($data['code']));
        }

        return $data;
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $tpl = $this->find($request, $id);

        return response()->json(['data' => $tpl->toArray() + ['lines' => $this->lines($tpl)]]);
    }

    /** Reemplaza las líneas del APU: {"lines":[{"input_id": "...", "quantity": 1.5, "waste_pct": 5}]} */
    public function saveLines(Request $request, string $id): JsonResponse
    {
        $tpl = $this->find($request, $id);
        $data = $request->validate([
            'lines' => ['present', 'array', 'max:500'],
            'lines.*.input_id' => ['required', 'uuid', 'distinct'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'lines.*.waste_pct' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'lines.*.depreciation' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $ids = collect($data['lines'])->pluck('input_id');
        $valid = Input::whereIn('id', $ids)->where('price_book_id', $tpl->price_book_id)->pluck('id')->flip();
        if ($valid->count() !== $ids->count()) {
            throw ApiException::unprocessable('INVALID_INPUT', 'Todos los insumos deben pertenecer a la misma base de precios de la partida.');
        }
        DB::transaction(function () use ($tpl, $data) {
            ItemTemplateInput::where('item_template_id', $tpl->id)->delete();
            foreach ($data['lines'] as $i => $l) {
                ItemTemplateInput::create([
                    'item_template_id' => $tpl->id, 'input_id' => $l['input_id'], 'quantity' => $l['quantity'],
                    'waste_pct' => $l['waste_pct'] ?? null, 'depreciation' => $l['depreciation'] ?? null, 'order_list' => $i + 1,
                ]);
            }
            $tpl->touch();
        });

        return $this->show($request, $id);
    }

    /** APU calculado: ?currency=USD|VES&rateType=BCV|PARALLEL&date=Y-m-d */
    public function apu(Request $request, string $id): JsonResponse
    {
        $d = $request->validate([
            'currency' => ['sometimes', Rule::in(['USD', 'VES'])],
            'rateType' => ['sometimes', Rule::in(['BCV', 'PARALLEL'])],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'admin_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'utility_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'social_benefits_pct' => ['sometimes', 'numeric', 'min:0', 'max:2000'],
            'financing_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
        ]);
        $tpl = $this->find($request, $id);
        $overrides = array_intersect_key($d, array_flip(['admin_pct', 'utility_pct', 'social_benefits_pct', 'financing_pct']));

        return response()->json(['data' => $this->apu->forTemplate($tpl, $d['currency'] ?? null, $d['rateType'] ?? null, $d['date'] ?? null, $overrides)]);
    }

    /** Copia una partida (con su APU) con otro código, opcionalmente en otra base de precios con los mismos códigos de insumo. */
    public function duplicate(Request $request, string $id): JsonResponse
    {
        $src = $this->find($request, $id);
        $d = $request->validate([
            'code' => ['required', 'string', 'max:30'],
            'price_book_id' => ['sometimes', 'uuid', Rule::exists('price_books', 'id')],
        ]);
        $bookId = $d['price_book_id'] ?? $src->price_book_id;
        $copy = DB::transaction(function () use ($src, $d, $bookId) {
            $copy = $src->replicate(['lines_count']);
            $copy->code = mb_strtoupper(trim($d['code']));
            $copy->price_book_id = $bookId;
            $copy->save();
            $order = 0;
            foreach ($src->lines()->with('input')->get() as $l) {
                $inputId = $l->input_id;
                if ($bookId !== $src->price_book_id) {
                    $inputId = Input::where('price_book_id', $bookId)->where('input_type', $l->input->input_type)->where('code', $l->input->code)->value('id');
                    if (! $inputId) {
                        continue;
                    }
                }
                ItemTemplateInput::create(['item_template_id' => $copy->id, 'input_id' => $inputId, 'quantity' => $l->quantity,
                    'waste_pct' => $l->waste_pct, 'depreciation' => $l->depreciation, 'order_list' => ++$order]);
            }

            return $copy;
        });

        return response()->json(['data' => ['id' => $copy->id]], 201);
    }

    private function lines(ItemTemplate $tpl): array
    {
        return $tpl->lines()->with('input:id,input_type,code,description,unit_code,price,currency_code,waste_pct,depreciation')->get()
            ->map(fn ($l) => [
                'id' => $l->id, 'input_id' => $l->input_id, 'quantity' => $l->quantity, 'waste_pct' => $l->waste_pct,
                'depreciation' => $l->depreciation, 'order_list' => $l->order_list,
                'input' => $l->input?->only(['id', 'input_type', 'code', 'description', 'unit_code', 'price', 'currency_code', 'waste_pct', 'depreciation']),
            ])->all();
    }
}
