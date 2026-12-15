<?php

namespace App\Services\Auth;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Models\UserSession;
use Illuminate\Support\Facades\DB;

/**
 * Tokens opacos (no JWT): solo se guarda su SHA-256.
 *  - Acceso: 15 min, viaja en Authorization: Bearer.
 *  - Refresh: 8 h, rotativo, en cookie httpOnly. Si llega un refresh ya rotado se asume robo y se revoca la sesión.
 *  - Inactividad: 30 min sin uso cierra la sesión aunque el refresh siga vigente.
 */
final class TokenService
{
    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    private static function random(string $prefix): string
    {
        return $prefix.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /** @return array{access: string, refresh: string, session: UserSession} */
    public function issue(User $user, ?string $companyId, ?string $ip, ?string $userAgent): array
    {
        $access = self::random('oba_');
        $refresh = self::random('obr_');
        $session = UserSession::create([
            'user_id' => $user->id,
            'company_id' => $companyId,
            'access_hash' => self::hash($access),
            'access_expires_at' => now()->addMinutes(config('obralia.security.access_ttl_minutes')),
            'refresh_hash' => self::hash($refresh),
            'refresh_expires_at' => now()->addHours(config('obralia.security.refresh_ttl_hours')),
            'ip' => $ip,
            'user_agent' => mb_substr((string) $userAgent, 0, 300),
            'last_activity_at' => now(),
        ]);

        return ['access' => $access, 'refresh' => $refresh, 'session' => $session];
    }

    public function authenticate(string $access): UserSession
    {
        $session = UserSession::where('access_hash', self::hash($access))->first();
        if (! $session || $session->revoked_at) {
            throw new ApiException('TOKEN_INVALID', 'Sesión no válida.', 401);
        }
        if ($session->access_expires_at->isPast()) {
            throw new ApiException('TOKEN_EXPIRED', 'El token de acceso venció.', 401);
        }
        $this->assertNotIdle($session);
        if ($session->last_activity_at->diffInSeconds(now()) >= 60) {
            $session->forceFill(['last_activity_at' => now()])->save();
        }

        return $session;
    }

    /** @return array{access: string, refresh: string, session: UserSession} */
    public function refresh(string $refresh, ?string $ip, ?string $userAgent): array
    {
        $hash = self::hash($refresh);

        // Reutilización de un refresh ya rotado: posible robo → se revoca la sesión (fuera de la transacción,
        // para que la excepción no deshaga la revocación).
        if (! UserSession::where('refresh_hash', $hash)->exists()) {
            $stolen = UserSession::where('previous_refresh_hash', $hash)->whereNull('revoked_at')->first();
            if ($stolen) {
                $this->revoke($stolen, 'REFRESH_REUSE');
                AuthLog::record('REFRESH_REUSE', $stolen->user_id, null, ['session_id' => $stolen->id]);
            }
            throw new ApiException('REFRESH_INVALID', 'La sesión ya no es válida. Ingrese de nuevo.', 401);
        }

        return DB::transaction(function () use ($hash, $ip, $userAgent) {
            $session = UserSession::where('refresh_hash', $hash)->lockForUpdate()->first();
            if (! $session) {
                throw new ApiException('REFRESH_INVALID', 'La sesión ya no es válida. Ingrese de nuevo.', 401);
            }
            if ($session->revoked_at || $session->refresh_expires_at->isPast()) {
                throw new ApiException('REFRESH_INVALID', 'La sesión venció. Ingrese de nuevo.', 401);
            }
            $this->assertNotIdle($session);
            $user = $session->user;
            if (! $user || ! $user->is_active) {
                $this->revoke($session, 'USER_DISABLED');
                throw new ApiException('USER_DISABLED', 'Usuario inactivo.', 401);
            }

            $access = self::random('oba_');
            $newRefresh = self::random('obr_');
            $session->forceFill([
                'previous_refresh_hash' => $session->refresh_hash,
                'refresh_hash' => self::hash($newRefresh),
                'access_hash' => self::hash($access),
                'access_expires_at' => now()->addMinutes(config('obralia.security.access_ttl_minutes')),
                'ip' => $ip,
                'user_agent' => mb_substr((string) $userAgent, 0, 300),
            ])->save();

            return ['access' => $access, 'refresh' => $newRefresh, 'session' => $session];
        });
    }

    public function revoke(UserSession $session, string $reason): void
    {
        $session->forceFill(['revoked_at' => now(), 'revoke_reason' => $reason])->save();
    }

    public function revokeAllFor(string $userId, string $reason, ?string $exceptSessionId = null): int
    {
        return UserSession::where('user_id', $userId)->whereNull('revoked_at')
            ->when($exceptSessionId, fn ($q) => $q->where('id', '!=', $exceptSessionId))
            ->update(['revoked_at' => now(), 'revoke_reason' => $reason, 'updated_at' => now()]);
    }

    private function assertNotIdle(UserSession $session): void
    {
        $idle = (int) config('obralia.security.idle_timeout_minutes');
        if ($session->last_activity_at->lt(now()->subMinutes($idle))) {
            $this->revoke($session, 'IDLE_TIMEOUT');
            throw new ApiException('SESSION_IDLE', 'La sesión se cerró por inactividad.', 401);
        }
    }
}
