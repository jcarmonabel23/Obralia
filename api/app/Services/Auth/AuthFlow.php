<?php

namespace App\Services\Auth;

use App\Exceptions\ApiException;
use App\Mail\OtpMail;
use App\Mail\TemporaryPasswordMail;
use App\Models\User;
use App\Models\UserCompany;
use App\Models\UserSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * Flujo de autenticación compartido por la API (tokens) y la interfaz web (sesión de Laravel):
 * contraseña → OTP por correo → sesión en user_sessions. Ambos clientes usan las mismas reglas
 * de bloqueo, bitácora, política de contraseñas y revocación.
 */
final class AuthFlow
{
    public function __construct(
        private TokenService $tokens,
        private OtpService $otp,
        private PasswordPolicy $policy,
        private PermissionResolver $resolver,
    ) {}

    /**
     * Paso 1: correo + contraseña → envía el OTP. Si el usuario no usa código de verificación, abre la sesión de una vez.
     * @return array{otp: true, challenge: string, expiresIn: int, emailHint: string}|array{otp: false, user: User, session: UserSession, access: string, refresh: string}
     */
    public function start(string $email, string $password, ?string $ip, ?string $userAgent = null): array
    {
        $email = mb_strtolower(trim($email));
        $user = User::whereRaw('lower(email) = ?', [$email])->first();
        $generic = new ApiException('INVALID_CREDENTIALS', 'Correo o contraseña incorrectos.', 401);

        if (! $user || ! $user->is_active) {
            Hash::check($password, '$2y$12$'.str_repeat('a', 53)); // tiempo constante
            AuthLog::record('LOGIN_FAIL', $user?->id, $email, ['reason' => $user ? 'inactive' : 'unknown']);
            throw $generic;
        }
        if ($user->isLocked()) {
            AuthLog::record('LOGIN_LOCKED', $user->id, $email);
            throw new ApiException('ACCOUNT_LOCKED', 'Cuenta bloqueada temporalmente por intentos fallidos. Intente más tarde.', 423,
                ['lockedUntil' => $user->locked_until->toIso8601String()]);
        }
        if (! Hash::check($password, $user->password)) {
            $user->failed_attempts++;
            $max = (int) config('obralia.security.max_failed_logins');
            if ($user->failed_attempts >= $max) {
                $user->locked_until = now()->addMinutes(config('obralia.security.lockout_minutes'));
                $user->failed_attempts = 0;
                $user->save();
                AuthLog::record('LOCKED', $user->id, $email);
                throw new ApiException('ACCOUNT_LOCKED', 'Cuenta bloqueada '.config('obralia.security.lockout_minutes').' minutos por intentos fallidos.', 423,
                    ['lockedUntil' => $user->locked_until->toIso8601String()]);
            }
            $user->save();
            AuthLog::record('LOGIN_FAIL', $user->id, $email, ['attempts' => $user->failed_attempts]);
            throw $generic;
        }

        $user->forceFill(['failed_attempts' => 0])->save();
        if (! $user->otp_enabled) {
            return ['otp' => false] + $this->open($user, $ip, $userAgent, false);
        }
        $otp = $this->otp->create($user, 'LOGIN', $ip);
        Mail::to($user->email)->send(new OtpMail($user->name, $otp['code'], (int) config('obralia.security.otp_ttl_minutes')));
        AuthLog::record('OTP_SENT', $user->id, $email);

        return [
            'otp' => true,
            'challenge' => $otp['challenge'],
            'expiresIn' => config('obralia.security.otp_ttl_minutes') * 60,
            'emailHint' => self::maskEmail($user->email),
        ];
    }

    /** Paso 2: código OTP → sesión. @return array{user: User, session: UserSession, access: string, refresh: string} */
    public function verify(string $challenge, string $code, ?string $ip, ?string $userAgent): array
    {
        $user = $this->otp->verify($challenge, $code);
        if (! $user->is_active || $user->isLocked()) {
            throw new ApiException('USER_DISABLED', 'Usuario inactivo o bloqueado.', 401);
        }
        return $this->open($user, $ip, $userAgent, true);
    }

    /** @return array{user: User, session: UserSession, access: string, refresh: string} */
    private function open(User $user, ?string $ip, ?string $userAgent, bool $otp): array
    {
        $companyId = $this->resolver->defaultCompanyId($user);
        $issued = $this->tokens->issue($user, $companyId, $ip, $userAgent);
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $ip])->save();
        AuthLog::record('LOGIN_OK', $user->id, $user->email, ['session_id' => $issued['session']->id, 'otp' => $otp]);

        return ['user' => $user] + $issued;
    }

    /** Cambia la contraseña y cierra las demás sesiones del usuario. */
    public function changePassword(User $user, UserSession $session, string $current, string $new): void
    {
        if (! Hash::check($current, $user->password)) {
            AuthLog::record('PASSWORD_CHANGE_FAIL', $user->id);
            throw ApiException::unprocessable('WRONG_PASSWORD', 'La contraseña actual no es correcta.', ['currentPassword' => ['La contraseña actual no es correcta.']]);
        }
        $errors = $this->policy->check($new, $user);
        if ($errors) {
            throw ApiException::unprocessable('WEAK_PASSWORD', 'La nueva contraseña no cumple la política.', ['newPassword' => $errors]);
        }
        $this->policy->apply($user, $new);
        $this->tokens->revokeAllFor($user->id, 'PASSWORD_CHANGED', $session->id);
        AuthLog::record('PASSWORD_CHANGED', $user->id);
    }

    /** Envía una contraseña temporal. No revela si el correo existe. */
    public function forgot(string $email): void
    {
        $user = User::whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
        if ($user && $user->is_active) {
            $temp = PasswordPolicy::temporary();
            $this->policy->apply($user, $temp, true);
            $this->tokens->revokeAllFor($user->id, 'PASSWORD_RESET');
            Mail::to($user->email)->send(new TemporaryPasswordMail($user->name, $temp, 'Se solicitó restablecer su contraseña'));
            AuthLog::record('PASSWORD_RESET', $user->id, $user->email);
        } else {
            AuthLog::record('PASSWORD_RESET_UNKNOWN', null, $email);
        }
    }

    public function switchCompany(User $user, UserSession $session, string $companyId, bool $makeDefault = false): void
    {
        if (! $this->resolver->canEnter($user, $companyId)) {
            throw ApiException::forbidden('No pertenece a esa empresa.', 'NO_COMPANY_ACCESS');
        }
        $session->forceFill(['company_id' => $companyId])->save();
        if ($makeDefault) {
            DB::transaction(function () use ($user, $companyId) {
                UserCompany::where('user_id', $user->id)->update(['is_default' => false]);
                UserCompany::where('user_id', $user->id)->where('company_id', $companyId)->update(['is_default' => true]);
            });
        }
        AuthLog::record('SWITCH_COMPANY', $user->id, null, ['company_id' => $companyId]);
    }

    public static function maskEmail(string $email): string
    {
        [$local, $domain] = explode('@', $email) + [1 => ''];

        return mb_substr($local, 0, 2).str_repeat('•', max(1, mb_strlen($local) - 2)).'@'.$domain;
    }
}
