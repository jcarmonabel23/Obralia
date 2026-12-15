<?php

namespace App\Livewire\Account;

use App\Livewire\Component;
use App\Models\UserSession;
use App\Services\Auth\AuthFlow;
use App\Services\Auth\AuthLog;
use App\Services\Auth\PermissionResolver;
use App\Services\Auth\TokenService;

/** Mi cuenta: contraseña, empresas y sesiones abiertas. */
class Profile extends Component
{
    public string $currentPassword = '';

    public string $newPassword = '';

    public string $newPassword_confirmation = '';

    public function changePassword(AuthFlow $flow): void
    {
        $this->validate([
            'currentPassword' => ['required', 'string', 'max:200'],
            'newPassword' => ['required', 'string', 'max:200', 'confirmed'],
        ], ['newPassword.confirmed' => 'La confirmación no coincide.'], ['currentPassword' => 'contraseña actual', 'newPassword' => 'nueva contraseña']);
        $flow->changePassword($this->ctx()->user, $this->ctx()->session, $this->currentPassword, $this->newPassword);
        $this->reset('currentPassword', 'newPassword', 'newPassword_confirmation');
        $this->toast('Contraseña actualizada. Se cerraron sus otras sesiones.');
    }

    public function revoke(string $id, TokenService $tokens): void
    {
        $s = UserSession::where('user_id', $this->ctx()->userId())->findOrFail($id);
        $tokens->revoke($s, 'REVOKED_BY_USER');
        $this->toast('Sesión cerrada.');
    }

    public function logoutAll(TokenService $tokens)
    {
        $n = $tokens->revokeAllFor($this->ctx()->userId(), 'LOGOUT_ALL');
        AuthLog::record('LOGOUT_ALL', $this->ctx()->userId(), null, ['sessions' => $n]);
        session()->invalidate();

        return $this->redirectRoute('login');
    }

    public function render(PermissionResolver $resolver)
    {
        $ctx = $this->ctx();
        $sessions = UserSession::with('company:id,name')->where('user_id', $ctx->userId())->whereNull('revoked_at')
            ->where('refresh_expires_at', '>', now())->orderByDesc('last_activity_at')->get();

        return view('livewire.account.profile', [
            'user' => $ctx->user,
            'companies' => $resolver->companiesFor($ctx->user),
            'sessions' => $sessions,
            'currentId' => $ctx->session->id,
            'minLength' => config('obralia.security.password_min_length'),
        ])->title('Mi cuenta');
    }
}
