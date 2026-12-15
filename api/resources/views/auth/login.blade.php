<x-layouts.guest title="Ingresar">
  @if ($challenge)
    <h1 class="mb-1 text-xl">Verificación</h1>
    <p class="mb-4 text-sm dimmed">Enviamos un código de 6 dígitos a {{ $challenge['to'] }}. Vence en {{ config('obralia.security.otp_ttl_minutes') }} minutos.</p>
    @error('code')<div class="mb-4 rounded-md bg-red-50 p-3 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-200">{{ $message }}</div>@enderror
    <form method="POST" action="{{ route('login.verify') }}" class="space-y-4" x-data="{ code: '' }">
      @csrf
      <input name="code" x-model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="\d{6}" required autofocus
             aria-label="Código de verificación" placeholder="••••••"
             class="input h-12 text-center text-2xl tracking-[0.5em]" @input="code = code.replace(/\D/g, '').slice(0, 6); if (code.length === 6) $nextTick(() => $el.form.requestSubmit())">
      <button type="submit" class="btn btn-primary w-full" :disabled="code.length !== 6">Verificar</button>
    </form>
    <form method="POST" action="{{ route('login.restart') }}" class="mt-4 text-center text-sm">
      @csrf <span class="dimmed">¿No llegó?</span> <button type="submit" class="text-ocre-700 hover:underline dark:text-ocre-400">Volver a intentar</button>
    </form>
  @else
    <div x-data="{ forgot: false }">
      <div x-show="!forgot">
        <h1 class="mb-1 text-xl">Ingresar</h1>
        <p class="mb-4 text-sm dimmed">Use su correo y contraseña. Le enviaremos un código de verificación.</p>
        @if (session('status'))<div class="mb-4 rounded-md bg-teal-50 p-3 text-sm text-teal-800 dark:bg-teal-900/30 dark:text-teal-200">{{ session('status') }}</div>@endif
        @error('email')<div class="mb-4 rounded-md bg-red-50 p-3 text-sm text-red-700 dark:bg-red-900/30 dark:text-red-200">{{ $message }}</div>@enderror
        <form method="POST" action="{{ route('login') }}" class="space-y-4">
          @csrf
          <div>
            <label class="label" for="email">Correo</label>
            <input id="email" name="email" type="email" autocomplete="username" required value="{{ old('email') }}" class="input" autofocus>
          </div>
          <div x-data="{ show: false }">
            <label class="label" for="password">Contraseña</label>
            <div class="relative">
              <input id="password" name="password" :type="show ? 'text' : 'password'" type="password" autocomplete="current-password" required class="input pr-10">
              <button type="button" class="absolute right-2 top-1/2 -translate-y-1/2 dimmed" @click="show = !show" :aria-label="show ? 'Ocultar' : 'Mostrar'">
                <span x-show="!show">{!! Ui::icon('eye', 16) !!}</span><span x-show="show" x-cloak>{!! Ui::icon('eye-off', 16) !!}</span>
              </button>
            </div>
          </div>
          <button type="submit" class="btn btn-primary w-full">Continuar</button>
          <p class="text-center"><button type="button" class="text-sm text-ocre-700 hover:underline dark:text-ocre-400" @click="forgot = true">¿Olvidó su contraseña?</button></p>
        </form>
      </div>
      <div x-show="forgot" x-cloak>
        <h1 class="mb-1 text-xl">Recuperar acceso</h1>
        <p class="mb-4 text-sm dimmed">Le enviaremos una contraseña temporal; al ingresar deberá cambiarla.</p>
        <form method="POST" action="{{ route('password.forgot') }}" class="space-y-4">
          @csrf
          <div><label class="label" for="femail">Correo</label><input id="femail" name="email" type="email" required class="input" value="{{ old('email') }}"></div>
          <button type="submit" class="btn btn-primary w-full">Enviar</button>
          <p class="text-center"><button type="button" class="text-sm text-ocre-700 hover:underline dark:text-ocre-400" @click="forgot = false">Volver</button></p>
        </form>
      </div>
    </div>
  @endif
</x-layouts.guest>
