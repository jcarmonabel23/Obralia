<?php

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\Module;
use App\Support\Context\RequestContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Uso en rutas: ->middleware('module:PRC_INPUTS,edit')  o  'module:PRC_INPUTS,edit|approve' (cualquiera).
 * Exige empresa activa, módulo en línea y el permiso en la empresa activa.
 */
class RequireModulePermission
{
    public function handle(Request $request, Closure $next, string $module, string $permission = 'view'): Response
    {
        $ctx = app(RequestContext::class);
        if (! $ctx->company) {
            throw ApiException::forbidden('Seleccione una empresa para trabajar.', 'NO_COMPANY');
        }
        $m = Module::where('code', $module)->first();
        if (! $m || ! $m->is_active) {
            throw ApiException::notFound('Módulo no disponible.');
        }
        if ($m->is_offline && ! $ctx->isPlatformAdmin()) {
            throw new ApiException('MODULE_OFFLINE', $m->offline_message ?: 'El módulo está en mantenimiento.', 503);
        }
        foreach (explode('|', $permission) as $p) {
            if ($ctx->can($module, $p)) {
                return $next($request);
            }
        }
        throw ApiException::forbidden();
    }
}
