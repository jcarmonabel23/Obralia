<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\UserSession;
use App\Services\Auth\PermissionResolver;
use App\Services\Auth\TokenService;
use App\Support\Context\DbContext;
use App\Support\Context\RequestContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Interfaz web: la sesión de Laravel guarda el id de la fila de user_sessions creada al verificar el OTP.
 * Aplica las mismas reglas que AuthenticateToken (revocación, inactividad, usuario activo, empresa activa,
 * permisos y contexto RLS), así cerrar sesión en "Mi cuenta" o cambiar la contraseña también cierra la web.
 *
 * - Modo "allow-password-change": deja pasar aunque deba cambiar la contraseña.
 * - Las peticiones de Livewire envían X-Company-Id; si otra pestaña cambió de empresa responde 409 y la
 *   página se recarga.
 */
class AuthenticateWeb
{
    public const KEY = 'obralia.session';

    public function __construct(private TokenService $tokens, private PermissionResolver $resolver) {}

    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $id = $request->session()->get(self::KEY);
        $session = $id ? UserSession::find($id) : null;
        $reason = null;
        if (! $session || $session->revoked_at || $session->refresh_expires_at->isPast()) {
            $reason = 'La sesión venció. Ingrese de nuevo.';
        } else {
            try {
                $this->tokens->assertNotIdle($session);
            } catch (ApiException $e) {
                $reason = $e->getMessage();
            }
        }
        $user = $session?->user;
        if (! $reason && (! $user || ! $user->is_active)) {
            $this->tokens->revoke($session, 'USER_DISABLED');
            $reason = 'Usuario inactivo.';
        }
        if ($reason) {
            $request->session()->invalidate();

            return $this->toLogin($request, $id ? $reason : null);
        }

        if ($session->last_activity_at->diffInSeconds(now()) >= 60) {
            $session->forceFill(['last_activity_at' => now()])->save();
        }

        if ($user->must_change_password && $mode !== 'allow-password-change') {
            return $this->isLivewire($request) ? response('', 409) : redirect()->route('password.change');
        }

        $companyId = $session->company_id;
        if (! $companyId || ! $this->resolver->canEnter($user, $companyId)) {
            $companyId = $this->resolver->defaultCompanyId($user);
            $session->forceFill(['company_id' => $companyId])->save();
        }

        $header = $request->header('X-Company-Id');
        if ($header && $companyId && $header !== $companyId) {
            return response()->json(['error' => ['code' => 'COMPANY_CHANGED', 'message' => 'La empresa activa cambió en otra ventana.']], 409);
        }

        $ctx = app(RequestContext::class);
        $ctx->user = $user;
        $ctx->session = $session;
        $ctx->company = $companyId ? $session->company()->first() : null;
        $resolved = $this->resolver->resolve($user, $companyId);
        $ctx->permissions = $resolved['permissions'];
        $ctx->isCompanyAdmin = $resolved['isCompanyAdmin'];
        Auth::setUser($user);

        DbContext::apply($companyId, $user->id, $ctx->traceId, $user->is_platform_admin);

        return $next($request);
    }

    private function isLivewire(Request $request): bool
    {
        return $request->hasHeader('X-Livewire');
    }

    private function toLogin(Request $request, ?string $message): Response
    {
        if ($this->isLivewire($request) || $request->expectsJson()) {
            return response()->json(['error' => ['code' => 'UNAUTHENTICATED', 'message' => $message ?? 'Debe iniciar sesión.']], 401);
        }
        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return redirect()->route('login')->with('status', $message);
    }
}
