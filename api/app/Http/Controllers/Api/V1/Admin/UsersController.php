<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Mail\TemporaryPasswordMail;
use App\Models\Module;
use App\Models\Role;
use App\Models\User;
use App\Models\UserCompany;
use App\Models\UserModule;
use App\Services\Auth\AuthLog;
use App\Services\Auth\PasswordPolicy;
use App\Services\Auth\TokenService;
use App\Support\Context\RequestContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/**
 * Usuarios de la EMPRESA ACTIVA. Los permisos se asignan por empresa y módulo.
 * Protecciones anti-bloqueo: nadie puede desactivarse, retirarse ni quitarse la administración a sí mismo.
 */
class UsersController extends Controller
{
    public function __construct(private PasswordPolicy $policy, private TokenService $tokens) {}

    private function ctx(): RequestContext
    {
        return app(RequestContext::class);
    }

    public function index(Request $request): JsonResponse
    {
        $cid = $this->ctx()->companyId();
        $q = User::query()
            ->join('user_companies as uc', fn ($j) => $j->on('uc.user_id', '=', 'users.id')->where('uc.company_id', $cid))
            ->select('users.*', 'uc.is_company_admin', 'uc.is_active as membership_active', 'uc.is_default');
        if ($term = trim((string) $request->input('q'))) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], ltrim($term, '*')).'%';
            $q->where(fn ($w) => $w->where('users.name', 'ILIKE', $like)->orWhere('users.email', 'ILIKE', $like)->orWhere('users.position', 'ILIKE', $like));
        }
        $rows = $q->orderBy('users.name')->get()->map(fn ($u) => $this->row($u));

        return response()->json(['data' => $rows]);
    }

    public function show(string $id): JsonResponse
    {
        $user = $this->member($id);
        $m = UserCompany::where('user_id', $id)->where('company_id', $this->ctx()->companyId())->first();
        $assign = UserModule::where('user_id', $id)->where('company_id', $this->ctx()->companyId())->get()
            ->map(fn ($a) => ['moduleCode' => $a->module_code, 'roleIds' => $a->role_ids ?? [], 'permissions' => $a->permissions ?? []]);

        return response()->json(['data' => $this->row($user, $m) + [
            'modules' => $assign,
            'otherCompanies' => $user->companies()->where('companies.id', '!=', $this->ctx()->companyId())->pluck('companies.name'),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'position' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'idNumber' => ['nullable', 'string', 'max:20'],
            'isCompanyAdmin' => ['sometimes', 'boolean'],
            'modules' => ['sometimes', 'array'],
        ]);
        $cid = $this->ctx()->companyId();
        $email = mb_strtolower(trim($data['email']));

        $result = DB::transaction(function () use ($data, $email, $cid, $request) {
            $existing = User::whereRaw('lower(email) = ?', [$email])->first();
            $temp = null;
            if ($existing) {
                if (UserCompany::where('user_id', $existing->id)->where('company_id', $cid)->exists()) {
                    throw ApiException::conflict('ALREADY_MEMBER', 'El usuario ya pertenece a esta empresa.');
                }
                $user = $existing;
            } else {
                $temp = PasswordPolicy::temporary();
                $user = User::create([
                    'name' => $data['name'], 'email' => $email, 'position' => $data['position'] ?? null,
                    'phone' => $data['phone'] ?? null, 'id_number' => $data['idNumber'] ?? null,
                    'password' => $temp, 'must_change_password' => true, 'password_changed_at' => now(),
                ]);
            }
            UserCompany::create([
                'user_id' => $user->id, 'company_id' => $cid, 'is_company_admin' => (bool) ($data['isCompanyAdmin'] ?? false),
                'is_default' => ! UserCompany::where('user_id', $user->id)->exists(), 'created_by' => $this->ctx()->userId(),
            ]);
            if ($request->has('modules')) {
                $this->saveModules($user->id, $request->input('modules', []));
            }

            return [$user, $temp, (bool) $existing];
        });
        [$user, $temp, $addedExisting] = $result;
        if ($temp) {
            Mail::to($user->email)->send(new TemporaryPasswordMail($user->name, $temp, 'Se creó su acceso a Obralia', $this->ctx()->company->name));
        }
        AuthLog::record('USER_ADDED', $user->id, $user->email, ['company_id' => $cid, 'existing' => $addedExisting]);

        return response()->json(['data' => ['id' => $user->id, 'addedExisting' => $addedExisting]], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $user = $this->member($id);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'position' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:50'],
            'idNumber' => ['nullable', 'string', 'max:20'],
            'isCompanyAdmin' => ['sometimes', 'boolean'],
            'isActive' => ['sometimes', 'boolean'],
            'otpEnabled' => ['sometimes', 'boolean'],
        ]);
        $otpChange = array_key_exists('otpEnabled', $data) && $data['otpEnabled'] !== $user->otp_enabled;
        // El código de verificación es de la cuenta (vale en todas sus empresas): si tiene acceso a otras, solo lo cambia
        // el administrador de plataforma.
        if ($otpChange && ! $this->ctx()->isPlatformAdmin()
            && $user->companies()->where('companies.id', '!=', $this->ctx()->companyId())->exists()) {
            throw ApiException::forbidden('El usuario también trabaja en otras empresas: solo el administrador de la plataforma puede cambiar su código de verificación.', 'OTP_OTHER_COMPANIES');
        }
        $self = $id === $this->ctx()->userId();
        if ($self && (($data['isActive'] ?? true) === false || ($data['isCompanyAdmin'] ?? null) === false)) {
            throw ApiException::unprocessable('SELF_LOCKOUT', 'No puede desactivarse ni quitarse la administración a sí mismo.');
        }
        DB::transaction(function () use ($user, $data, $id) {
            if (array_key_exists('otpEnabled', $data)) {
                $user->otp_enabled = $data['otpEnabled'];
            }
            $user->fill(array_filter([
                'name' => $data['name'] ?? null,
                'position' => array_key_exists('position', $data) ? $data['position'] : $user->position,
                'phone' => array_key_exists('phone', $data) ? $data['phone'] : $user->phone,
                'id_number' => array_key_exists('idNumber', $data) ? $data['idNumber'] : $user->id_number,
            ], fn ($v) => $v !== null))->save();
            $m = UserCompany::where('user_id', $id)->where('company_id', $this->ctx()->companyId())->firstOrFail();
            if (array_key_exists('isCompanyAdmin', $data)) {
                $m->is_company_admin = $data['isCompanyAdmin'];
            }
            if (array_key_exists('isActive', $data)) {
                $m->is_active = $data['isActive'];
            }
            $m->save();
        });
        if ($otpChange) {
            AuthLog::record($data['otpEnabled'] ? 'OTP_ENABLED' : 'OTP_DISABLED', $user->id, $user->email, ['by' => $this->ctx()->userId()]);
        }

        return $this->show($id);
    }

    /** Reemplaza los permisos del usuario en la empresa activa. */
    public function updateModules(Request $request, string $id): JsonResponse
    {
        $this->member($id);
        $request->validate(['modules' => ['present', 'array']]);
        DB::transaction(fn () => $this->saveModules($id, $request->input('modules', [])));
        AuthLog::record('PERMISSIONS_CHANGED', $id, null, ['company_id' => $this->ctx()->companyId(), 'by' => $this->ctx()->userId()]);

        return $this->show($id);
    }

    public function destroy(string $id): JsonResponse
    {
        if ($id === $this->ctx()->userId()) {
            throw ApiException::unprocessable('SELF_LOCKOUT', 'No puede retirarse a sí mismo de la empresa.');
        }
        $this->member($id);
        $cid = $this->ctx()->companyId();
        DB::transaction(function () use ($id, $cid) {
            UserModule::where('user_id', $id)->where('company_id', $cid)->delete();
            UserCompany::where('user_id', $id)->where('company_id', $cid)->delete();
            \App\Models\UserSession::where('user_id', $id)->where('company_id', $cid)->update(['company_id' => null]);
        });
        AuthLog::record('USER_REMOVED', $id, null, ['company_id' => $cid]);

        return response()->json(['ok' => true]);
    }

    public function resetPassword(string $id): JsonResponse
    {
        $user = $this->member($id);
        $temp = PasswordPolicy::temporary();
        $this->policy->apply($user, $temp, true);
        $this->tokens->revokeAllFor($user->id, 'PASSWORD_RESET_BY_ADMIN');
        Mail::to($user->email)->send(new TemporaryPasswordMail($user->name, $temp, 'Un administrador restableció su contraseña', $this->ctx()->company->name));
        AuthLog::record('PASSWORD_RESET_BY_ADMIN', $user->id, $user->email, ['by' => $this->ctx()->userId()]);

        return response()->json(['ok' => true]);
    }

    public function unlock(string $id): JsonResponse
    {
        $user = $this->member($id);
        $user->forceFill(['locked_until' => null, 'failed_attempts' => 0])->save();
        AuthLog::record('UNLOCKED', $user->id, null, ['by' => $this->ctx()->userId()]);

        return response()->json(['ok' => true]);
    }

    public function revokeSessions(string $id): JsonResponse
    {
        $this->member($id);
        $n = $this->tokens->revokeAllFor($id, 'REVOKED_BY_ADMIN');

        return response()->json(['ok' => true, 'revoked' => $n]);
    }

    /** Catálogos para la pantalla de permisos: módulos asignables, roles y permisos. */
    public function catalog(): JsonResponse
    {
        $platform = $this->ctx()->isPlatformAdmin();
        $modules = Module::where('is_active', true)->when(! $platform, fn ($q) => $q->where('scope', '!=', 'platform'))
            ->orderBy('order_list')->get(['code', 'parent_code', 'name', 'scope', 'permissions', 'is_offline']);

        return response()->json([
            'modules' => $modules,
            'roles' => Role::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'description', 'permissions']),
            'permissions' => DB::table('catalogs_permissions')->orderBy('order_list')->get(),
        ]);
    }

    // ---------------------------------------------------------------------------------------------

    private function member(string $id): User
    {
        $user = User::whereKey($id)->whereHas('memberships', fn ($q) => $q->where('company_id', $this->ctx()->companyId()))->first();
        if (! $user) {
            throw ApiException::notFound('El usuario no pertenece a esta empresa.');
        }

        return $user;
    }

    private function saveModules(string $userId, array $modules): void
    {
        $cid = $this->ctx()->companyId();
        $valid = Module::where('is_active', true)->get()->keyBy('code');
        $roleIds = Role::pluck('id')->flip();
        $keep = [];
        foreach ($modules as $m) {
            $code = $m['moduleCode'] ?? null;
            $mod = $valid->get($code);
            if (! $mod || $mod->scope === 'platform') {
                throw ApiException::unprocessable('INVALID_MODULE', "Módulo no asignable: {$code}");
            }
            $roles = array_values(array_filter((array) ($m['roleIds'] ?? []), fn ($r) => isset($roleIds[$r])));
            $perms = array_values(array_intersect((array) ($m['permissions'] ?? []), $mod->permissions ?? []));
            if (! $roles && ! $perms) {
                continue;
            }
            UserModule::updateOrCreate(
                ['user_id' => $userId, 'company_id' => $cid, 'module_code' => $code],
                ['role_ids' => $roles, 'permissions' => $perms]
            );
            $keep[] = $code;
        }
        UserModule::where('user_id', $userId)->where('company_id', $cid)->whereNotIn('module_code', $keep)->delete();

        // Anti-bloqueo: quien edita sus propios permisos no puede perder la administración de usuarios.
        if ($userId === $this->ctx()->userId() && ! $this->ctx()->isPlatformAdmin()) {
            $isAdmin = UserCompany::where('user_id', $userId)->where('company_id', $cid)->value('is_company_admin');
            $resolved = app(\App\Services\Auth\PermissionResolver::class)->resolve($this->ctx()->user, $cid);
            if (! $isAdmin && ! in_array('edit', $resolved['permissions']['ADM_USERS'] ?? [], true)) {
                throw ApiException::unprocessable('SELF_LOCKOUT', 'No puede quitarse el permiso de administrar usuarios.');
            }
        }
    }

    private function row(User $u, ?UserCompany $m = null): array
    {
        return [
            'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'position' => $u->position, 'phone' => $u->phone,
            'idNumber' => $u->id_number, 'isPlatformAdmin' => $u->is_platform_admin, 'isActive' => $u->is_active,
            'otpEnabled' => $u->otp_enabled,
            'isCompanyAdmin' => (bool) ($m?->is_company_admin ?? $u->getAttribute('is_company_admin')),
            'membershipActive' => (bool) ($m?->is_active ?? $u->getAttribute('membership_active')),
            'mustChangePassword' => $u->must_change_password, 'locked' => $u->isLocked(),
            'lastLoginAt' => $u->last_login_at?->toIso8601String(),
        ];
    }
}
