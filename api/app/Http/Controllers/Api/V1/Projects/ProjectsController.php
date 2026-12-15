<?php

namespace App\Http\Controllers\Api\V1\Projects;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\CrudController;
use App\Models\Input;
use App\Models\ItemTemplate;
use App\Models\PriceBook;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\Unit;
use App\Models\UserCompany;
use App\Services\Projects\BudgetService;
use App\Services\Projects\ProjectAccess;
use App\Services\Projects\ProjectService;
use App\Support\Context\RequestContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Obras de la empresa activa, limitadas al alcance del usuario (ProjectAccess). */
class ProjectsController extends CrudController
{
    protected array $searchable = ['code', 'name', 'client_name', 'contract_number'];

    protected array $filters = ['status', 'currency_code'];

    protected array $sortable = ['code', 'name', 'budget_date', 'total', 'updated_at'];

    protected string $defaultSort = 'code';

    public function __construct(private ProjectAccess $access, private ProjectService $service, private BudgetService $budget) {}

    protected function model(): string
    {
        return Project::class;
    }

    protected function query(Request $request): Builder
    {
        return $this->access->query()->select('projects.*')
            ->selectSub(DB::table('budget_items')->whereColumn('project_id', 'projects.id')->where('row_type', 'ITEM')->where('origin', '<>', 'EXTRA')->selectRaw('count(*)'), 'items_count');
    }

    protected function rules(Request $request, ?Model $record): array
    {
        $req = $record ? 'sometimes' : 'required';
        $pct = fn (int $max) => ['sometimes', 'numeric', 'min:0', "max:{$max}"];

        return [
            'code' => $record ? ['sometimes', 'required', 'string', 'max:30'] : ['nullable', 'string', 'max:30'],
            'name' => [$req, 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', Rule::in(Project::STATUSES)],
            'contract_number' => ['nullable', 'string', 'max:60'],
            'client_name' => ['nullable', 'string', 'max:200'],
            'client_rif' => ['nullable', 'string', 'max:20'],
            'location' => ['nullable', 'string', 'max:300'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'budget_title' => ['nullable', 'string', 'max:200'],
            'budget_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'price_book_id' => ['nullable', 'uuid', Rule::exists('price_books', 'id')],
            'currency_code' => ['sometimes', Rule::in(['USD', 'VES'])],
            'rate_type' => ['sometimes', Rule::in(['BCV', 'PARALLEL'])],
            'social_benefits_pct' => $pct(2000),
            'admin_pct' => $pct(100),
            'utility_pct' => $pct(100),
            'financing_pct' => $pct(100),
            'vat_pct' => $pct(100),
            'vat_application' => ['sometimes', Rule::in(['TOTAL', 'UTILITY'])],
            'hours_per_day' => ['sometimes', 'numeric', 'min:1', 'max:24'],
            'round_intermediate' => ['sometimes', 'boolean'],
            'unit_price_decimals' => ['sometimes', 'integer', 'min:0', 'max:4'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    protected function persist(Model $record, array $data, Request $request): Model
    {
        try {
            return $record->exists ? $this->service->update($record, $data) : $this->service->create($data);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            throw ApiException::conflict('DUPLICATE', 'Ya existe una obra con ese código.');
        }
    }

    protected function transform(Model $m): array
    {
        return $m->toArray() + ['equivalent' => $this->budget->equivalent($m)];
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $this->service->delete($this->access->find($id));

        return response()->json(['ok' => true]);
    }

    public function duplicate(Request $request, string $id): JsonResponse
    {
        $d = $request->validate(['code' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:300']]);
        try {
            $copy = $this->service->duplicate($this->access->find($id), $d['code'], $d['name']);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            throw ApiException::conflict('DUPLICATE', 'Ya existe una obra con ese código.');
        }

        return response()->json(['data' => ['id' => $copy->id]], 201);
    }

    // --- Usuarios asignados -----------------------------------------------------------------------

    public function members(string $id): JsonResponse
    {
        $p = $this->access->find($id);
        $assigned = ProjectUser::where('project_id', $p->id)->pluck('user_id')->flip();
        $users = DB::table('users')->join('user_companies as uc', 'uc.user_id', '=', 'users.id')
            ->where('uc.company_id', $p->company_id)->where('uc.is_active', true)->where('users.is_active', true)
            ->orderBy('users.name')->get(['users.id', 'users.name', 'users.position']);

        return response()->json(['data' => $users->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'position' => $u->position, 'assigned' => isset($assigned[$u->id])])]);
    }

    public function saveMembers(Request $request, string $id): JsonResponse
    {
        $p = $this->access->find($id);
        $d = $request->validate(['userIds' => ['present', 'array', 'max:500'], 'userIds.*' => ['uuid', 'distinct']]);
        $valid = UserCompany::where('company_id', $p->company_id)->whereIn('user_id', $d['userIds'])->pluck('user_id')->all();
        if (count($valid) !== count($d['userIds'])) {
            throw ApiException::unprocessable('INVALID_USER', 'Hay usuarios que no pertenecen a esta empresa.');
        }
        DB::transaction(function () use ($p, $valid) {
            ProjectUser::where('project_id', $p->id)->whereNotIn('user_id', $valid)->delete();
            foreach ($valid as $uid) {
                ProjectUser::firstOrCreate(['project_id' => $p->id, 'user_id' => $uid], ['created_by' => app(RequestContext::class)->userId()]);
            }
        });

        return response()->json(['ok' => true]);
    }

    // --- Listas para los formularios (no exigen permisos sobre la base de precios) ----------------

    public function catalogs(): JsonResponse
    {
        return response()->json([
            'units' => Unit::where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'priceBooks' => PriceBook::where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'code', 'name', 'currency_code', 'is_default']),
            'defaults' => $this->service->companyDefaults(),
        ]);
    }

    /** Primero lo que empieza por el texto buscado; después, lo que solo lo contiene. */
    private static function startsFirst(Builder $q, ?string $term): Builder
    {
        $term = addcslashes(ltrim(trim((string) $term), '*'), '%_\\').'%';

        return $q->orderByRaw('CASE WHEN code ILIKE ? OR description ILIKE ? THEN 0 ELSE 1 END', [$term, $term]);
    }

    public function templates(Request $request): JsonResponse
    {
        $d = $request->validate(['price_book_id' => ['required', 'uuid'], 'q' => ['nullable', 'string', 'max:100']]);
        $q = ItemTemplate::query()->where('is_active', true)->where('price_book_id', $d['price_book_id']);
        self::applySearch($q, (string) ($d['q'] ?? ''), ['code', 'covenin_code', 'description']);

        return response()->json(['data' => self::startsFirst($q, $d['q'] ?? '')->orderBy('code')->limit(50)->get(['id', 'code', 'covenin_code', 'description', 'unit_code', 'yield', 'reference_price'])]);
    }

    public function inputs(Request $request): JsonResponse
    {
        $d = $request->validate(['price_book_id' => ['required', 'uuid'], 'input_type' => ['required', Rule::in(Input::TYPES)], 'q' => ['nullable', 'string', 'max:100']]);
        $q = Input::query()->where('is_active', true)->where('price_book_id', $d['price_book_id'])->where('input_type', $d['input_type']);
        self::applySearch($q, (string) ($d['q'] ?? ''), ['code', 'description']);

        return response()->json(['data' => self::startsFirst($q, $d['q'] ?? '')->orderBy('code')->limit(50)->get(['id', 'input_type', 'code', 'description', 'unit_code', 'price', 'currency_code', 'waste_pct', 'depreciation'])]);
    }
}
