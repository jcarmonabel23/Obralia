<?php

use App\Exceptions\ApiException;
use App\Http\Middleware\AuthenticateToken;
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
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [TraceRequest::class, SecurityHeaders::class]);
        $middleware->alias([
            'auth.token' => AuthenticateToken::class,
            'module' => RequireModulePermission::class,
        ]);
        $middleware->trustProxies(at: '*');
        $middleware->encryptCookies(except: ['obralia_rt']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $json = function (string $code, string $message, int $status, array $details = []) {
            $body = ['error' => ['code' => $code, 'message' => $message, 'traceId' => app(RequestContext::class)->traceId]];
            if ($details) {
                $body['error']['details'] = $details;
            }

            return response()->json($body, $status);
        };
        $exceptions->shouldRenderJsonWhen(fn (Request $r) => true);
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
            if (config('app.debug')) {
                return null; // detalle de Laravel en desarrollo
            }

            return $json('SERVER_ERROR', 'Ocurrió un error inesperado.', 500);
        });
    })->create();
