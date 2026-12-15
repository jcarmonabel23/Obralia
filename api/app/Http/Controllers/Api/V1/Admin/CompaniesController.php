<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\CrudController;
use App\Models\Company;
use App\Models\UserCompany;
use App\Services\Companies\CompanyInitializer;
use App\Support\Context\RequestContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Empresas constructoras (plataforma). Crear una empresa la inicializa y agrega a quien la crea como administrador. */
class CompaniesController extends CrudController
{
    protected array $searchable = ['code', 'name', 'rif'];

    protected array $filters = ['is_active'];

    protected array $sortable = ['code', 'name', 'rif', 'created_at'];

    protected string $defaultSort = 'name';

    protected function model(): string
    {
        return Company::class;
    }

    protected function query(Request $request): Builder
    {
        return Company::query()->withCount('members');
    }

    public static function rulesFor(?Model $record, bool $profileOnly = false): array
    {
        $req = $record ? 'sometimes' : 'required';
        $rules = [
            'name' => [$req, 'string', 'max:200'],
            'legal_name' => [$req, 'string', 'max:250'],
            'rif' => [$req, 'string', 'max:20', 'regex:/^[JGVEPC]-\d{8}-\d$/', Rule::unique('companies', 'rif')->ignore($record?->id)],
            'address' => ['nullable', 'string', 'max:500'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:150'],
            'website' => ['nullable', 'string', 'max:150'],
            'legal_rep_name' => ['nullable', 'string', 'max:150'],
            'legal_rep_id' => ['nullable', 'string', 'max:20'],
            'civ_number' => ['nullable', 'string', 'max:30'],
            'rnc_number' => ['nullable', 'string', 'max:30'],
            'brand_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ];
        if (! $profileOnly) {
            $rules['code'] = [$req, 'string', 'max:20', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('companies', 'code')->ignore($record?->id)];
            $rules['is_active'] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    protected function rules(Request $request, ?Model $record): array
    {
        return self::rulesFor($record);
    }

    protected function beforeSave(Model $record, array $data, Request $request): array
    {
        if ($record->exists && ($data['is_active'] ?? true) === false && $record->id === app(RequestContext::class)->companyId()) {
            throw ApiException::unprocessable('SELF_LOCKOUT', 'No puede suspender la empresa en la que está trabajando.');
        }

        return $data;
    }

    protected function afterSave(Model $record, Request $request): void
    {
        if ($record->wasRecentlyCreated) {
            $uid = app(RequestContext::class)->userId();
            UserCompany::firstOrCreate(['user_id' => $uid, 'company_id' => $record->id], ['is_company_admin' => true, 'created_by' => $uid]);
            app(CompanyInitializer::class)->init($record, $uid);
        }
    }

    protected function beforeDelete(Model $record): void
    {
        throw ApiException::unprocessable('NOT_ALLOWED', 'Las empresas no se eliminan; suspéndala (inactiva).');
    }

    public function members(string $id): JsonResponse
    {
        $rows = UserCompany::with('user:id,name,email,is_active')->where('company_id', $id)->get()
            ->map(fn ($m) => ['userId' => $m->user_id, 'name' => $m->user?->name, 'email' => $m->user?->email,
                'isCompanyAdmin' => $m->is_company_admin, 'isActive' => $m->is_active]);

        return response()->json(['data' => $rows]);
    }
}
