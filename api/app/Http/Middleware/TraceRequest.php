<?php

namespace App\Http\Middleware;

use App\Support\Context\RequestContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Asigna x-trace-id a cada petición y registra la petición en request_logs al terminar. */
class TraceRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $ctx = app(RequestContext::class);
        $incoming = (string) $request->header('X-Trace-Id');
        if (Str::isUuid($incoming)) {
            $ctx->traceId = $incoming;
        }
        $request->attributes->set('started_at', microtime(true));
        $response = $next($request);
        $response->headers->set('X-Trace-Id', $ctx->traceId);

        return $response;
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($request->is('api/v1/health')) {
            return;
        }
        $ctx = app(RequestContext::class);
        try {
            DB::table('request_logs')->insert([
                'trace_id' => $ctx->traceId,
                'user_id' => $ctx->userId(),
                'company_id' => $ctx->companyId(),
                'method' => $request->method(),
                'path' => mb_substr('/'.$request->path(), 0, 300),
                'route' => $request->route()?->getName(),
                'status' => $response->getStatusCode(),
                'duration_ms' => (int) round((microtime(true) - (float) $request->attributes->get('started_at', microtime(true))) * 1000),
                'ip' => $request->ip(),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // la bitácora nunca debe tumbar la respuesta
        }
    }
}
