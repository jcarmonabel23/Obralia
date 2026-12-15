<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Política: mínimo 10 caracteres, mayúscula, minúscula, número y símbolo; no contener el correo;
 * no repetir ninguna de las últimas 5 contraseñas.
 */
final class PasswordPolicy
{
    /** @return list<string> mensajes de error (vacío = válida) */
    public function check(string $password, ?User $user = null): array
    {
        $errors = [];
        $min = (int) config('obralia.security.password_min_length');
        if (mb_strlen($password) < $min) {
            $errors[] = "Debe tener al menos {$min} caracteres.";
        }
        if (! preg_match('/[A-ZÁÉÍÓÚÑ]/u', $password)) {
            $errors[] = 'Debe incluir una letra mayúscula.';
        }
        if (! preg_match('/[a-záéíóúñ]/u', $password)) {
            $errors[] = 'Debe incluir una letra minúscula.';
        }
        if (! preg_match('/\d/', $password)) {
            $errors[] = 'Debe incluir un número.';
        }
        if (! preg_match('/[^\p{L}\d]/u', $password)) {
            $errors[] = 'Debe incluir un símbolo.';
        }
        if ($user) {
            $local = mb_strtolower(strstr($user->email, '@', true) ?: $user->email);
            if (mb_strlen($local) >= 4 && str_contains(mb_strtolower($password), $local)) {
                $errors[] = 'No debe contener su usuario de correo.';
            }
            if ($this->isReused($password, $user)) {
                $errors[] = 'No puede reutilizar ninguna de sus últimas '.config('obralia.security.password_history').' contraseñas.';
            }
        }

        return $errors;
    }

    private function isReused(string $password, User $user): bool
    {
        if ($user->password && Hash::check($password, $user->password)) {
            return true;
        }
        $hashes = DB::table('user_password_histories')->where('user_id', $user->id)
            ->orderByDesc('id')->limit((int) config('obralia.security.password_history'))->pluck('password_hash');
        foreach ($hashes as $h) {
            if (Hash::check($password, $h)) {
                return true;
            }
        }

        return false;
    }

    /** Cambia la contraseña guardando la anterior en el historial. */
    public function apply(User $user, string $password, bool $mustChange = false): void
    {
        DB::transaction(function () use ($user, $password, $mustChange) {
            if ($user->password) {
                DB::table('user_password_histories')->insert(['user_id' => $user->id, 'password_hash' => $user->password, 'created_at' => now()]);
            }
            $user->forceFill([
                'password' => $password,
                'must_change_password' => $mustChange,
                'password_changed_at' => now(),
                'failed_attempts' => 0,
                'locked_until' => null,
            ])->save();
            $keep = DB::table('user_password_histories')->where('user_id', $user->id)->orderByDesc('id')
                ->limit((int) config('obralia.security.password_history'))->pluck('id');
            DB::table('user_password_histories')->where('user_id', $user->id)->whereNotIn('id', $keep)->delete();
        });
    }

    /** Contraseña temporal que cumple la política. */
    public static function temporary(): string
    {
        $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '*#$%&@!?'];
        $chars = [];
        foreach ($sets as $s) {
            $chars[] = $s[random_int(0, strlen($s) - 1)];
        }
        $all = implode('', $sets);
        while (count($chars) < 14) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }
        shuffle($chars);

        return implode('', $chars);
    }
}
