<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\CrudController;
use App\Models\Role;
use App\Models\UserModule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Roles globales (plataforma). Un rol es un conjunto de permisos que se asigna por módulo y empresa. */
class RolesController extends CrudController
{
    protected array $searchable = ['code', 'name'];

    protected array $filters = ['is_active'];

    protected function model(): string
    {
        return Role::class;
    }

    protected function rules(Request $request, ?Model $record): array
    {
        return [
            'code' => [$record ? 'sometimes' : 'required', 'string', 'max:40', 'regex:/^[A-Z0-9_]+$/', Rule::unique('roles', 'code')->ignore($record?->id)],
            'name' => [$record ? 'sometimes' : 'required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:250'],
            'permissions' => [$record ? 'sometimes' : 'required', 'array'],
            'permissions.*' => ['string', Rule::in(DB::table('catalogs_permissions')->pluck('slug')->all())],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    protected function beforeSave(Model $record, array $data, Request $request): array
    {
        if ($record->exists && $record->is_system && isset($data['code']) && $data['code'] !== $record->code) {
            throw ApiException::unprocessable('SYSTEM_ROLE', 'No se puede cambiar el código de un rol del sistema.');
        }

        return $data;
    }

    protected function beforeDelete(Model $record): void
    {
        if ($record->is_system) {
            throw ApiException::unprocessable('SYSTEM_ROLE', 'Los roles del sistema no se eliminan; puede desactivarlos.');
        }
        if (UserModule::whereJsonContains('role_ids', $record->id)->exists()) {
            throw ApiException::conflict('IN_USE', 'El rol está asignado a usuarios.');
        }
    }
}
