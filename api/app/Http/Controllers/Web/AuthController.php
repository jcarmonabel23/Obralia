<?php

namespace App\Http\Controllers\Web;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateWeb;
use App\Models\UserSession;
use App\Services\Auth\AuthFlow;
use App\Services\Auth\AuthLog;
use App\Services\Auth\TokenService;
use App\Support\Context\RequestContext;
use App\Support\Web\Ui;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Ingreso de la interfaz web: formularios clásicos (sin Livewire) sobre el mismo AuthFlow que la API. */
class AuthController extends Controller
{
    public function __construct(private AuthFlow $flow, private TokenService $tokens) {}

    public function showLogin(Request $request): View|RedirectResponse
    {
        if ($this->current($request)) {
            return redirect('/');
        }
        $challenge = $request->session()->get('obralia.challenge');

        return view('auth.login', ['challenge' => $challenge]);
    }

    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'password' => ['required', 'string', 'max:200'],
        ], [], ['email' => 'correo', 'password' => 'contraseña']);
        $this->throttle($request);
        try {
            $r = $this->flow->start($data['email'], $data['password'], $request->ip(), $request->userAgent());
        } catch (ApiException $e) {
            return back()->withInput($request->only('email'))->withErrors(['email' => $e->getMessage()]);
        }
        if (! $r['otp']) {
            return $this->enter($request, $r);
        }
        $request->session()->put('obralia.challenge', ['id' => $r['challenge'], 'to' => $r['emailHint'], 'email' => $data['email']]);

        return redirect()->route('login');
    }

    public function verify(Request $request): RedirectResponse
    {
        $challenge = $request->session()->get('obralia.challenge');
        if (! $challenge) {
            return redirect()->route('login');
        }
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']], ['code.regex' => 'El código tiene 6 dígitos.'], ['code' => 'código']);
        $this->throttle($request, 'code');
        try {
            $r = $this->flow->verify($challenge['id'], $data['code'], $request->ip(), $request->userAgent());
        } catch (ApiException $e) {
            if (in_array($e->errorCode, ['OTP_EXPIRED', 'OTP_INVALID'], true)) {
                $request->session()->forget('obralia.challenge');
            }

            return back()->withErrors(['code' => $e->getMessage()]);
        }

        return $this->enter($request, $r);
    }

    /** Abre la sesión web enlazada a la de user_sessions y lleva a donde iba (o al cambio de clave). */
    private function enter(Request $request, array $r): RedirectResponse
    {
        $intended = $request->session()->pull('url.intended', '/');
        $prefs = $request->session()->get('obralia.prefs');
        $request->session()->regenerate(true);
        $request->session()->forget('obralia.challenge');
        $request->session()->put(AuthenticateWeb::KEY, $r['session']->id);
        if ($prefs) {
            $request->session()->put('obralia.prefs', $prefs);
        }

        return $r['user']->must_change_password ? redirect()->route('password.change') : redirect()->to($intended);
    }

    public function restart(Request $request): RedirectResponse
    {
        $email = $request->session()->get('obralia.challenge.email');
        $request->session()->forget('obralia.challenge');

        return redirect()->route('login')->withInput(['email' => $email]);
    }

    public function forgot(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:150']], [], ['email' => 'correo']);
        $this->throttle($request);
        $this->flow->forgot($data['email']);

        return redirect()->route('login')->with('status', 'Si el correo está registrado, recibirá una contraseña temporal.');
    }

    public function showChangePassword(): View
    {
        return view('auth.change-password', ['user' => app(RequestContext::class)->user, 'minLength' => config('obralia.security.password_min_length')]);
    }

    public function changePassword(Request $request): RedirectResponse
    {
        $ctx = app(RequestContext::class);
        $data = $request->validate([
            'currentPassword' => ['required', 'string', 'max:200'],
            'newPassword' => ['required', 'string', 'max:200', 'confirmed'],
        ], ['newPassword.confirmed' => 'La confirmación no coincide.'], ['currentPassword' => 'contraseña actual', 'newPassword' => 'nueva contraseña']);
        try {
            $this->flow->changePassword($ctx->user, $ctx->session, $data['currentPassword'], $data['newPassword']);
        } catch (ApiException $e) {
            return back()->withErrors($e->details ?: ['currentPassword' => $e->getMessage()]);
        }

        return redirect('/')->with('toast', 'Contraseña actualizada. Se cerraron sus otras sesiones.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $ctx = app(RequestContext::class);
        if ($ctx->session) {
            $this->tokens->revoke($ctx->session, 'LOGOUT');
            AuthLog::record('LOGOUT', $ctx->userId());
        }
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', $request->boolean('idle') ? 'La sesión se cerró por inactividad.' : 'Sesión cerrada.');
    }

    public function switchCompany(Request $request): RedirectResponse
    {
        $ctx = app(RequestContext::class);
        $data = $request->validate(['companyId' => ['required', 'uuid']]);
        try {
            $this->flow->switchCompany($ctx->user, $ctx->session, $data['companyId']);
        } catch (ApiException $e) {
            return back()->with('toast-error', $e->getMessage());
        }

        return redirect('/');
    }

    public function prefs(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'currency' => ['sometimes', 'in:USD,VES'],
            'rateType' => ['sometimes', 'in:BCV'],
        ]);
        Ui::setPrefs($data);

        return back();
    }

    private function current(Request $request): ?UserSession
    {
        $id = $request->session()->get(AuthenticateWeb::KEY);
        $s = $id ? UserSession::find($id) : null;

        return $s && ! $s->revoked_at && $s->refresh_expires_at->isFuture() ? $s : null;
    }

    private function throttle(Request $request, string $field = 'email'): void
    {
        $key = 'auth|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, (int) config('obralia.security.ip_attempts_per_minute'))) {
            throw ValidationException::withMessages([$field => 'Demasiados intentos. Espere un momento.']);
        }
        RateLimiter::hit($key, 60);
    }
}
