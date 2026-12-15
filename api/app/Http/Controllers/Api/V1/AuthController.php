<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Mail\OtpMail;
use App\Mail\TemporaryPasswordMail;
use App\Models\Module;
use App\Models\User;
use App\Models\UserCompany;
use App\Models\UserSession;
use App\Services\Auth\AuthLog;
use App\Services\Auth\OtpService;
use App\Services\Auth\PasswordPolicy;
use App\Services\Auth\PermissionResolver;
use App\Services\Auth\TokenService;
use App\Support\Context\RequestContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\HttpFoundation\Cookie;

class AuthController extends Controller
{
    public function __construct(
        private TokenService $tokens,
        private OtpService $otp,
        private PasswordPolicy $policy,
        private PermissionResolver $resolver,
    ) {}

    /** Paso 1: correo + contraseña → envía OTP por correo. */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'password' => ['required', 'string', 'max:200'],
        ]);
        $email = mb_strtolower(trim($data['email']));
        $user = User::whereRaw('lower(email) = ?', [$email])->first();
        $generic = new ApiException('INVALID_CREDENTIALS', 'Correo o contraseña incorrectos.', 401);

        if (! $user || ! $user->is_active) {
            Hash::check($data['password'], '$2y$12$'.str_repeat('a', 53)); // tiempo constante
            AuthLog::record('LOGIN_FAIL', $user?->id, $email, ['reason' => $user ? 'inactive' : 'unknown']);
            throw $generic;
        }
        if ($user->isLocked()) {
            AuthLog::record('LOGIN_LOCKED', $user->id, $email);
            throw new ApiException('ACCOUNT_LOCKED', 'Cuenta bloqueada temporalmente por intentos fallidos. Intente más tarde.', 423,
                ['lockedUntil' => $user->locked_until->toIso8601String()]);
        }
        if (! Hash::check($data['password'], $user->password)) {
            $user->failed_attempts++;
            $max = (int) config('obralia.security.max_failed_logins');
            if ($user->failed_attempts >= $max) {
                $user->locked_until = now()->addMinutes(config('obralia.security.lockout_minutes'));
                $user->failed_attempts = 0;
                $user->save();
                AuthLog::record('LOCKED', $user->id, $email);
                throw new ApiException('ACCOUNT_LOCKED', 'Cuenta bloqueada '.config('obralia.security.lockout_minutes').' minutos por intentos fallidos.', 423,
                    ['lockedUntil' => $user->locked_until->toIso8601String()]);
            }
            $user->save();
            AuthLog::record('LOGIN_FAIL', $user->id, $email, ['attempts' => $user->failed_attempts]);
            throw $generic;
        }

        $user->forceFill(['failed_attempts' => 0])->save();
        $otp = $this->otp->create($user, 'LOGIN', $request->ip());
        Mail::to($user->email)->send(new OtpMail($user->name, $otp['code'], (int) config('obralia.security.otp_ttl_minutes')));
        AuthLog::record('OTP_SENT', $user->id, $email);

        return response()->json([
            'challenge' => $otp['challenge'],
            'expiresIn' => config('obralia.security.otp_ttl_minutes') * 60,
            'emailHint' => self::maskEmail($user->email),
        ]);
    }

    /** Paso 2: código OTP → sesión (token de acceso + cookie de refresh). */
    public function verifyOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);
        $user = $this->otp->verify($data['challenge'], $data['code']);
        if (! $user->is_active || $user->isLocked()) {
            throw new ApiException('USER_DISABLED', 'Usuario inactivo o bloqueado.', 401);
        }
        $companyId = $this->resolver->defaultCompanyId($user);
        $issued = $this->tokens->issue($user, $companyId, $request->ip(), $request->userAgent());
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
        AuthLog::record('LOGIN_OK', $user->id, $user->email, ['session_id' => $issued['session']->id]);

        return $this->sessionResponse($user, $issued['session'], $issued['access'], $issued['refresh']);
    }

    public function refresh(Request $request): JsonResponse
    {
        $refresh = (string) $request->cookie(config('obralia.security.refresh_cookie'), $request->input('refreshToken', ''));
        if ($refresh === '') {
            throw new ApiException('REFRESH_INVALID', 'No hay sesión.', 401);
        }
        try {
            $issued = $this->tokens->refresh($refresh, $request->ip(), $request->userAgent());
        } catch (ApiException $e) {
            return response()->json(['error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]], $e->status)
                ->withCookie($this->forgetCookie());
        }

        return $this->sessionResponse($issued['session']->user, $issued['session'], $issued['access'], $issued['refresh']);
    }

    public function me(): JsonResponse
    {
        $ctx = app(RequestContext::class);

        return response()->json($this->payload($ctx->user, $ctx->session));
    }

    public function logout(): JsonResponse
    {
        $ctx = app(RequestContext::class);
        $this->tokens->revoke($ctx->session, 'LOGOUT');
        AuthLog::record('LOGOUT', $ctx->userId());

        return response()->json(['ok' => true])->withCookie($this->forgetCookie());
    }

    public function logoutAll(): JsonResponse
    {
        $ctx = app(RequestContext::class);
        $n = $this->tokens->revokeAllFor($ctx->userId(), 'LOGOUT_ALL');
        AuthLog::record('LOGOUT_ALL', $ctx->userId(), null, ['sessions' => $n]);

        return response()->json(['ok' => true, 'revoked' => $n])->withCookie($this->forgetCookie());
    }

    public function changePassword(Request $request): JsonResponse
    {
        $ctx = app(RequestContext::class);
        $data = $request->validate([
            'currentPassword' => ['required', 'string', 'max:200'],
            'newPassword' => ['required', 'string', 'max:200'],
        ]);
        $user = $ctx->user;
        if (! Hash::check($data['currentPassword'], $user->password)) {
            AuthLog::record('PASSWORD_CHANGE_FAIL', $user->id);
            throw ApiException::unprocessable('WRONG_PASSWORD', 'La contraseña actual no es correcta.');
        }
        $errors = $this->policy->check($data['newPassword'], $user);
        if ($errors) {
            throw ApiException::unprocessable('WEAK_PASSWORD', 'La nueva contraseña no cumple la política.', ['newPassword' => $errors]);
        }
        $this->policy->apply($user, $data['newPassword']);
        $this->tokens->revokeAllFor($user->id, 'PASSWORD_CHANGED', $ctx->session->id);
        AuthLog::record('PASSWORD_CHANGED', $user->id);

        return response()->json($this->payload($user->fresh(), $ctx->session));
    }

    /** Siempre responde igual para no revelar qué correos existen. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:150']]);
        $user = User::whereRaw('lower(email) = ?', [mb_strtolower(trim($data['email']))])->first();
        if ($user && $user->is_active) {
            $temp = PasswordPolicy::temporary();
            $this->policy->apply($user, $temp, true);
            $this->tokens->revokeAllFor($user->id, 'PASSWORD_RESET');
            Mail::to($user->email)->send(new TemporaryPasswordMail($user->name, $temp, 'Se solicitó restablecer su contraseña'));
            AuthLog::record('PASSWORD_RESET', $user->id, $user->email);
        } else {
            AuthLog::record('PASSWORD_RESET_UNKNOWN', null, $data['email']);
        }

        return response()->json(['ok' => true, 'message' => 'Si el correo está registrado, recibirá una contraseña temporal.']);
    }

    public function switchCompany(Request $request): JsonResponse
    {
        $ctx = app(RequestContext::class);
        $data = $request->validate([
            'companyId' => ['required', 'uuid'],
            'makeDefault' => ['sometimes', 'boolean'],
        ]);
        if (! $this->resolver->canEnter($ctx->user, $data['companyId'])) {
            throw ApiException::forbidden('No pertenece a esa empresa.', 'NO_COMPANY_ACCESS');
        }
        $ctx->session->forceFill(['company_id' => $data['companyId']])->save();
        if ($request->boolean('makeDefault')) {
            DB::transaction(function () use ($ctx, $data) {
                UserCompany::where('user_id', $ctx->userId())->update(['is_default' => false]);
                UserCompany::where('user_id', $ctx->userId())->where('company_id', $data['companyId'])->update(['is_default' => true]);
            });
        }
        AuthLog::record('SWITCH_COMPANY', $ctx->userId(), null, ['company_id' => $data['companyId']]);

        return response()->json($this->payload($ctx->user->fresh(), $ctx->session->fresh()));
    }

    public function companies(): JsonResponse
    {
        return response()->json(['data' => $this->companiesList(app(RequestContext::class)->user)]);
    }

    public function sessions(): JsonResponse
    {
        $ctx = app(RequestContext::class);
        $rows = UserSession::with('company:id,name')->where('user_id', $ctx->userId())->whereNull('revoked_at')
            ->where('refresh_expires_at', '>', now())->orderByDesc('last_activity_at')->get()
            ->map(fn (UserSession $s) => [
                'id' => $s->id, 'ip' => $s->ip, 'userAgent' => $s->user_agent, 'company' => $s->company?->name,
                'createdAt' => $s->created_at->toIso8601String(), 'lastActivityAt' => $s->last_activity_at->toIso8601String(),
                'current' => $s->id === $ctx->session->id,
            ]);

        return response()->json(['data' => $rows]);
    }

    public function revokeSession(string $id): JsonResponse
    {
        $ctx = app(RequestContext::class);
        $s = UserSession::where('user_id', $ctx->userId())->findOrFail($id);
        $this->tokens->revoke($s, 'REVOKED_BY_USER');

        return response()->json(['ok' => true]);
    }

    // ---------------------------------------------------------------------------------------------

    private function sessionResponse(User $user, UserSession $session, string $access, string $refresh): JsonResponse
    {
        $body = $this->payload($user, $session);
        $body['accessToken'] = $access;
        $body['expiresIn'] = config('obralia.security.access_ttl_minutes') * 60;
        if (request()->boolean('returnRefreshToken')) {
            $body['refreshToken'] = $refresh; // clientes que no son navegador
        }

        return response()->json($body)->withCookie($this->refreshCookie($refresh));
    }

    public function payload(User $user, UserSession $session): array
    {
        $resolved = $this->resolver->resolve($user, $session->company_id);
        $perms = $resolved['permissions'];
        $modules = Module::where('is_active', true)->orderBy('order_list')->get()
            ->filter(fn (Module $m) => isset($perms[$m->code]))
            ->map(fn (Module $m) => [
                'code' => $m->code, 'parentCode' => $m->parent_code, 'name' => $m->name, 'description' => $m->description,
                'icon' => $m->icon, 'route' => $m->route, 'scope' => $m->scope, 'order' => $m->order_list,
                'isOffline' => $m->is_offline, 'offlineMessage' => $m->offline_message,
            ])->values();
        $companies = $this->companiesList($user);
        $active = collect($companies)->firstWhere('id', $session->company_id);

        return [
            'user' => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'position' => $user->position,
                'isPlatformAdmin' => $user->is_platform_admin, 'mustChangePassword' => $user->must_change_password,
                'preferences' => $user->preferences ?: new \stdClass,
            ],
            'sessionId' => $session->id,
            'idleTimeout' => config('obralia.security.idle_timeout_minutes') * 60,
            'companies' => $companies,
            'activeCompany' => $active,
            'isCompanyAdmin' => $resolved['isCompanyAdmin'],
            'permissions' => (object) $perms,
            'modules' => $modules,
        ];
    }

    private function companiesList(User $user): array
    {
        return $this->resolver->companiesFor($user)->map(fn ($r) => [
            'id' => $r['company']->id, 'code' => $r['company']->code, 'name' => $r['company']->name,
            'rif' => $r['company']->rif, 'brandColor' => $r['company']->brand_color,
            'isDefault' => (bool) $r['membership']?->is_default,
            'isCompanyAdmin' => (bool) ($r['membership']?->is_company_admin || $user->is_platform_admin),
        ])->values()->all();
    }

    private function refreshCookie(string $value): Cookie
    {
        return cookie(config('obralia.security.refresh_cookie'), $value, config('obralia.security.refresh_ttl_hours') * 60,
            '/api/v1/auth', null, config('obralia.security.refresh_cookie_secure'), true, false, 'strict');
    }

    private function forgetCookie(): Cookie
    {
        return cookie(config('obralia.security.refresh_cookie'), '', -1, '/api/v1/auth', null,
            config('obralia.security.refresh_cookie_secure'), true, false, 'strict');
    }

    private static function maskEmail(string $email): string
    {
        [$local, $domain] = explode('@', $email) + [1 => ''];

        return mb_substr($local, 0, 2).str_repeat('•', max(1, mb_strlen($local) - 2)).'@'.$domain;
    }
}
