<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Services\Auth\PermissionResolver;
use App\Services\Auth\TokenService;
use App\Support\Context\DbContext;
use App\Support\Context\RequestContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Autentica el Bearer, fija la empresa de la sesión y resuelve los permisos.
 *
 * - Si el usuario debe cambiar la contraseña, solo se permiten las rutas marcadas "allow-password-change".
 * - El cliente envía X-Company-Id con la empresa que cree activa; si otra pestaña la cambió, responde
 *   409 COMPANY_CHANGED para que el cliente recargue.
 * - Si el usuario perdió acceso a la empresa de la sesión, la sesión pasa a otra de sus empresas.
 */
class AuthenticateToken
{
    public function __construct(private TokenService $tokens, private PermissionResolver $resolver) {}

    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $token = $request->bearerToken();
        if (! $token) {
            throw new ApiException('UNAUTHENTICATED', 'Debe iniciar sesión.', 401);
        }
        $session = $this->tokens->authenticate($token);
        $user = $session->user;
        if (! $user || ! $user->is_active) {
            $this->tokens->revoke($session, 'USER_DISABLED');
            throw new ApiException('USER_DISABLED', 'Usuario inactivo.', 401);
        }

        if ($user->must_change_password && $mode !== 'allow-password-change') {
            throw new ApiException('PASSWORD_CHANGE_REQUIRED', 'Debe cambiar su contraseña antes de continuar.', 403);
        }

        $companyId = $session->company_id;
        if ($companyId && ! $this->resolver->canEnter($user, $companyId)) {
            $companyId = $this->resolver->defaultCompanyId($user);
            $session->forceFill(['company_id' => $companyId])->save();
        } elseif (! $companyId) {
            $companyId = $this->resolver->defaultCompanyId($user);
            if ($companyId) {
                $session->forceFill(['company_id' => $companyId])->save();
            }
        }

        $header = $request->header('X-Company-Id');
        if ($header && $companyId && $header !== $companyId && $mode !== 'allow-password-change' && ! $request->routeIs('auth.switch-company')) {
            throw new ApiException('COMPANY_CHANGED', 'La empresa activa cambió en otra ventana.', 409, ['companyId' => $companyId]);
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
}
