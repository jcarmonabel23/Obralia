<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\AuthenticateToken;
use App\Http\Middleware\AuthenticateWeb;
use App\Http\Middleware\WebSecurityHeaders;
use App\Http\Middleware\RequireModulePermission;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TraceRequest;
use App\Support\Context\RequestContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [TraceRequest::class, SecurityHeaders::class]);
        $middleware->web(prepend: [TraceRequest::class, SecurityHeaders::class], append: [WebSecurityHeaders::class]);
        $middleware->alias([
            'auth.token' => AuthenticateToken::class,
            'auth.web' => AuthenticateWeb::class,
            'module' => RequireModulePermission::class,
        ]);
        // Solo se confía en X-Forwarded-* si hay un proxy inverso delante (TRUSTED_PROXIES: '*' o lista de IP/CIDR).
        // Sin él, la IP del cliente es la de la conexión y no se puede falsificar para eludir los límites por IP.
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }
        $middleware->encryptCookies(except: ['obralia_rt']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // La API responde JSON; la interfaz web, una página de error (o el manejo normal de Laravel).
        $json = function (string $code, string $message, int $status, array $details = []) {
            $r = request();
            if (! $r->is('api/*')) {
                if ($code === 'VALIDATION' || $r->hasHeader('X-Livewire') && $status === 422) {
                    return null;
                }

                return response()->view('errors.page', ['status' => $status, 'message' => $message, 'code' => $code], $status);
            }
            $body = ['error' => ['code' => $code, 'message' => $message, 'traceId' => app(RequestContext::class)->traceId]];
            if ($details) {
                $body['error']['details'] = $details;
            }

            return response()->json($body, $status);
        };
        $exceptions->shouldRenderJsonWhen(fn (Request $r) => $r->is('api/*'));
        $exceptions->render(fn (ApiException $e) => $json($e->errorCode, $e->getMessage(), $e->status, $e->details));
        $exceptions->render(fn (ValidationException $e) => $json('VALIDATION', 'Revise los datos enviados.', 422, $e->errors()));
        $exceptions->render(fn (ModelNotFoundException $e) => $json('NOT_FOUND', 'Registro no encontrado.', 404));
        $exceptions->render(fn (NotFoundHttpException $e) => $json('NOT_FOUND', 'Recurso no encontrado.', 404));
        $exceptions->render(fn (AuthorizationException $e) => $json('FORBIDDEN', 'No tiene permiso para esta acción.', 403));
        $exceptions->render(fn (ThrottleRequestsException $e) => $json('RATE_LIMITED', 'Demasiados intentos. Espere un momento.', 429));
        $exceptions->render(function (\Throwable $e) use ($json) {
            if ($e instanceof HttpExceptionInterface) {
                return $json('HTTP_'.$e->getStatusCode(), $e->getMessage() ?: 'Error.', $e->getStatusCode());
            }
            if (config('app.debug') || ! request()->is('api/*')) {
                return null; // detalle de Laravel en desarrollo; en la web, su página de error
            }

            return $json('SERVER_ERROR', 'Ocurrió un error inesperado.', 500);
        });
    })->create();
