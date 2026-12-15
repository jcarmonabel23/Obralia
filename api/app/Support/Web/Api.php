<?php

namespace App\Support\Web;

use App\Exceptions\ApiException;
use App\Models\Module;
use App\Support\Context\RequestContext;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Puente de la interfaz web hacia las acciones de la API, en el mismo proceso (sin HTTP).
 *
 * Busca la ruta /api/v1/… que corresponde, exige su permiso de módulo (el mismo "module:X,perm" de
 * routes/api.php) y ejecuta su controlador con una petición sintética. Así la web y la API comparten
 * validación, reglas de negocio, permisos y formato. La autenticación y el contexto RLS ya los fijó
 * AuthenticateWeb; el límite de peticiones de la API no aplica.
 */
final class Api
{
    /** Respuesta JSON decodificada. */
    public static function json(string $method, string $path, array $params = [], array $files = []): array
    {
        $r = self::call($method, $path, $params, $files);
        $body = method_exists($r, 'getContent') ? (string) $r->getContent() : '';

        return $body === '' ? [] : (json_decode($body, true) ?? []);
    }

    public static function get(string $path, array $params = []): array
    {
        return self::json('GET', $path, $params);
    }

    public static function post(string $path, array $params = [], array $files = []): array
    {
        return self::json('POST', $path, $params, $files);
    }

    public static function put(string $path, array $params = []): array
    {
        return self::json('PUT', $path, $params);
    }

    public static function delete(string $path, array $params = []): array
    {
        return self::json('DELETE', $path, $params);
    }

    /** Respuesta tal cual (descargas de PDF/Excel). */
    public static function call(string $method, string $path, array $params = [], array $files = []): Response
    {
        $current = request();
        // Solo se heredan el origen y la identidad del cliente (IP, navegador, host); no el tipo de contenido ni las
        // cabeceras de Livewire, para que los parámetros se lean como formulario.
        $server = array_intersect_key($current->server->all(), array_flip([
            'REMOTE_ADDR', 'HTTP_USER_AGENT', 'HTTP_HOST', 'SERVER_NAME', 'SERVER_PORT', 'HTTPS',
            'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED_PROTO', 'HTTP_X_FORWARDED_HOST', 'HTTP_X_FORWARDED_PORT', 'HTTP_X_REAL_IP',
        ]));
        $sub = Request::create('/api/v1/'.ltrim($path, '/'), strtoupper($method), self::clean($params), [], $files, $server);
        $sub->headers->set('Accept', 'application/json');
        $sub->setUserResolver(fn () => Auth::user());

        $route = app('router')->getRoutes()->match($sub);
        $sub->setRouteResolver(fn () => $route);
        $route->bind($sub);

        foreach ($route->gatherMiddleware() as $m) {
            if (is_string($m) && str_starts_with($m, 'module:')) {
                [$module, $perm] = explode(',', substr($m, 7)) + [1 => 'view'];
                self::authorize($module, $perm);
            }
        }

        app()->instance('request', $sub);
        try {
            return Router::toResponse($sub, $route->run());
        } finally {
            app()->instance('request', $current);
        }
    }

    /** Igual que los middleware globales TrimStrings y ConvertEmptyStringsToNull de una petición HTTP real. */
    private static function clean(array $params): array
    {
        foreach ($params as $k => $v) {
            if (is_array($v)) {
                $params[$k] = self::clean($v);
            } elseif (is_string($v)) {
                $v = trim($v);
                $params[$k] = $v === '' ? null : $v;
            }
        }

        return $params;
    }

    /** Mismas reglas que el middleware RequireModulePermission. */
    private static function authorize(string $module, string $perm): void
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
        foreach (explode('|', $perm) as $p) {
            if ($ctx->can($module, $p)) {
                return;
            }
        }
        throw ApiException::forbidden();
    }
}
