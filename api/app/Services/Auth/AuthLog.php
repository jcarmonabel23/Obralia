<?php

namespace App\Services\Auth;

use App\Support\Context\RequestContext;
use Illuminate\Support\Facades\DB;

/** Bitácora de eventos de autenticación (inmutable para la app). */
final class AuthLog
{
    public static function record(string $event, ?string $userId = null, ?string $email = null, array $details = []): void
    {
        $ctx = app(RequestContext::class);
        $req = request();
        DB::table('auth_histories')->insert([
            'user_id' => $userId,
            'email' => $email ? mb_strtolower($email) : null,
            'event' => $event,
            'ip' => $req?->ip(),
            'user_agent' => mb_substr((string) $req?->userAgent(), 0, 300),
            'trace_id' => $ctx->traceId,
            'details' => json_encode($details ?: new \stdClass),
            'created_at' => now(),
        ]);
    }
}
