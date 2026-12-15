<?php

namespace App\Http\Controllers\Api\V1\Prices;

use App\Http\Controllers\Api\V1\CrudController;
use App\Models\FamilyIndex;
use App\Models\InputFamily;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Familias de insumos (canasta BCV) e índices mensuales para reconsideraciones. */
class FamiliesController extends CrudController
{
    protected array $filters = ['input_type', 'is_active'];

    protected array $sortable = ['code', 'name', 'input_type'];

    protected function model(): string
    {
        return InputFamily::class;
    }

    protected function query(Request $request): Builder
    {
        return InputFamily::query()->withCount('indexes')
            ->addSelect(['inputs_count' => DB::table('inputs')->whereColumn('inputs.family_id', 'input_families.id')->selectRaw('count(*)')]);
    }

    protected function rules(Request $request, ?Model $record): array
    {
        $req = $record ? 'sometimes' : 'required';

        return [
            'input_type' => [$req, Rule::in(['MATERIAL', 'EQUIPMENT', 'LABOR'])],
            'code' => [$req, 'string', 'max:10'],
            'name' => [$req, 'string', 'max:200'],
            'reference' => ['nullable', 'string', 'max:50'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function indexes(string $id): JsonResponse
    {
        $family = InputFamily::findOrFail($id);

        return response()->json(['data' => FamilyIndex::where('family_id', $family->id)->orderByDesc('year')->orderByDesc('month')->get(['id', 'year', 'month', 'value', 'source'])]);
    }

    /** Agrega o corrige índices: {"indexes": [{"year": 2026, "month": 11, "value": 123.45}]} */
    public function saveIndexes(Request $request, string $id): JsonResponse
    {
        $family = InputFamily::findOrFail($id);
        $data = $request->validate([
            'indexes' => ['required', 'array', 'max:600'],
            'indexes.*.year' => ['required', 'integer', 'min:1950', 'max:2100'],
            'indexes.*.month' => ['required', 'integer', 'min:1', 'max:12'],
            'indexes.*.value' => ['required', 'numeric', 'gt:0'],
        ]);
        DB::transaction(function () use ($family, $data) {
            foreach ($data['indexes'] as $i) {
                FamilyIndex::updateOrCreate(
                    ['family_id' => $family->id, 'year' => $i['year'], 'month' => $i['month']],
                    ['value' => $i['value'], 'source' => 'MANUAL']
                );
            }
        });

        return $this->indexes($id);
    }

    public function deleteIndex(string $id, string $indexId): JsonResponse
    {
        FamilyIndex::where('family_id', $id)->findOrFail($indexId)->delete();

        return response()->json(['ok' => true]);
    }
}
