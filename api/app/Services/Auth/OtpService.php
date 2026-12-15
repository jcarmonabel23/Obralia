<?php

namespace App\Services\Auth;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Models\UserOtp;

/** OTP de 6 dígitos por correo: hasheado (HMAC con APP_KEY), 5 minutos, 3 intentos. */
final class OtpService
{
    private function hmac(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    /** @return array{challenge: string, code: string} */
    public function create(User $user, string $purpose = 'LOGIN', ?string $ip = null): array
    {
        UserOtp::where('user_id', $user->id)->where('purpose', $purpose)->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $challenge = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
        UserOtp::create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'challenge_hash' => TokenService::hash($challenge),
            'code_hash' => $this->hmac($code),
            'expires_at' => now()->addMinutes(config('obralia.security.otp_ttl_minutes')),
            'ip' => $ip,
        ]);

        return ['challenge' => $challenge, 'code' => $code];
    }

    public function verify(string $challenge, string $code, string $purpose = 'LOGIN'): User
    {
        $otp = UserOtp::where('challenge_hash', TokenService::hash($challenge))->where('purpose', $purpose)->first();
        if (! $otp || $otp->consumed_at) {
            throw new ApiException('OTP_INVALID', 'El código ya no es válido. Inicie sesión de nuevo.', 401);
        }
        if ($otp->expires_at->isPast()) {
            $otp->forceFill(['consumed_at' => now()])->save();
            throw new ApiException('OTP_EXPIRED', 'El código venció. Inicie sesión de nuevo.', 401);
        }
        $max = (int) config('obralia.security.otp_max_attempts');
        if (! hash_equals($otp->code_hash, $this->hmac(trim($code)))) {
            $otp->attempts++;
            if ($otp->attempts >= $max) {
                $otp->consumed_at = now();
            }
            $otp->save();
            AuthLog::record('OTP_FAIL', $otp->user_id, null, ['attempts' => $otp->attempts]);
            $left = max(0, $max - $otp->attempts);
            throw new ApiException($left > 0 ? 'OTP_WRONG' : 'OTP_INVALID',
                $left > 0 ? "Código incorrecto. Le quedan {$left} intento(s)." : 'Agotó los intentos. Inicie sesión de nuevo.', 401,
                ['attemptsLeft' => $left]);
        }
        $otp->forceFill(['consumed_at' => now()])->save();

        return User::findOrFail($otp->user_id);
    }
}
