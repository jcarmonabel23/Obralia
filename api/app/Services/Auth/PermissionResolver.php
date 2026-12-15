<?php

namespace App\Services\Auth;

use App\Models\Company;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use App\Models\UserCompany;
use App\Models\UserModule;
use Illuminate\Support\Collection;

/**
 * Permisos efectivos de un usuario EN UNA EMPRESA:
 *
 *  - Administrador de plataforma: todo, en todas las empresas.
 *  - Administrador de la empresa: todos los permisos de los módulos de empresa; en los módulos
 *    globales (catálogos comunes como las tasas) solo lectura, salvo asignación explícita.
 *  - Resto: por módulo, unión de los permisos de sus roles + permisos extra, limitada a los
 *    permisos que el módulo admite. Los módulos de plataforma nunca se asignan a usuarios comunes.
 *  - Tener cualquier permiso en un módulo implica "access"; los módulos padre se habilitan si
 *    alguna pantalla hija lo está.
 */
final class PermissionResolver
{
    public const READ_ONLY = ['access', 'view', 'view_all', 'download'];

    /** @return list<array{company: Company, membership: ?UserCompany}> */
    public function companiesFor(User $user): Collection
    {
        if ($user->is_platform_admin) {
            $memberships = UserCompany::where('user_id', $user->id)->get()->keyBy('company_id');

            return Company::where('is_active', true)->orderBy('name')->get()
                ->map(fn (Company $c) => ['company' => $c, 'membership' => $memberships->get($c->id)]);
        }

        return UserCompany::with('company')->where('user_id', $user->id)->where('is_active', true)
            ->get()
            ->filter(fn (UserCompany $m) => $m->company && $m->company->is_active)
            ->sortBy(fn (UserCompany $m) => $m->company->name)
            ->values()
            ->map(fn (UserCompany $m) => ['company' => $m->company, 'membership' => $m]);
    }

    public function canEnter(User $user, string $companyId): bool
    {
        return $this->companiesFor($user)->contains(fn ($row) => $row['company']->id === $companyId);
    }

    public function defaultCompanyId(User $user): ?string
    {
        $rows = $this->companiesFor($user);
        $default = $rows->first(fn ($r) => $r['membership']?->is_default);

        return ($default ?? $rows->first())['company']->id ?? null;
    }

    /** @return array{permissions: array<string, list<string>>, isCompanyAdmin: bool} */
    public function resolve(User $user, ?string $companyId): array
    {
        $modules = Module::where('is_active', true)->get();
        $result = [];
        $isCompanyAdmin = false;

        if (! $companyId) {
            return ['permissions' => [], 'isCompanyAdmin' => false];
        }

        if ($user->is_platform_admin) {
            foreach ($modules as $m) {
                $result[$m->code] = $this->withAccess($m->permissions ?? []);
            }

            return ['permissions' => $this->withParents($result, $modules), 'isCompanyAdmin' => true];
        }

        $membership = UserCompany::where('user_id', $user->id)->where('company_id', $companyId)->where('is_active', true)->first();
        if (! $membership) {
            return ['permissions' => [], 'isCompanyAdmin' => false];
        }
        $isCompanyAdmin = $membership->is_company_admin;

        $assignments = UserModule::where('user_id', $user->id)->where('company_id', $companyId)->get()->keyBy('module_code');
        $roleIds = $assignments->pluck('role_ids')->flatten()->unique()->filter()->values();
        $roles = Role::whereIn('id', $roleIds)->where('is_active', true)->get()->keyBy('id');

        foreach ($modules as $m) {
            if ($m->scope === 'platform') {
                continue;
            }
            $allowed = $m->permissions ?? [];
            $perms = [];
            if ($isCompanyAdmin) {
                $perms = $m->scope === 'global' ? array_values(array_intersect($allowed, self::READ_ONLY)) : $allowed;
            }
            if ($a = $assignments->get($m->code)) {
                foreach ($a->role_ids ?? [] as $rid) {
                    $perms = array_merge($perms, $roles->get($rid)?->permissions ?? []);
                }
                $perms = array_merge($perms, $a->permissions ?? []);
            }
            $perms = array_values(array_unique(array_intersect($perms, $allowed)));
            if ($perms) {
                $result[$m->code] = $this->withAccess($perms);
            }
        }

        return ['permissions' => $this->withParents($result, $modules), 'isCompanyAdmin' => $isCompanyAdmin];
    }

    private function withAccess(array $perms): array
    {
        if ($perms && ! in_array('access', $perms, true)) {
            array_unshift($perms, 'access');
        }

        return array_values(array_unique($perms));
    }

    private function withParents(array $result, Collection $modules): array
    {
        $byCode = $modules->keyBy('code');
        foreach (array_keys($result) as $code) {
            $parent = $byCode->get($code)?->parent_code;
            while ($parent) {
                $result[$parent] ??= ['access'];
                $parent = $byCode->get($parent)?->parent_code;
            }
        }
        ksort($result);

        return $result;
    }
}
