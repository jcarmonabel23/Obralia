<x-layouts.guest title="Cambiar contraseña">
  <h1 class="mb-1 text-xl">Cambiar contraseña</h1>
  <p class="mb-4 text-sm dimmed">
    @if ($user->must_change_password) Debe definir una contraseña nueva antes de continuar. @else Defina su nueva contraseña. @endif
    Mínimo {{ $minLength }} caracteres, con mayúsculas, minúsculas, números y símbolos; no puede repetir las últimas.
  </p>
  <form method="POST" action="{{ route('password.change') }}" class="space-y-4">
    @csrf
    @foreach (['currentPassword' => ['Contraseña actual', 'current-password'], 'newPassword' => ['Nueva contraseña', 'new-password'], 'newPassword_confirmation' => ['Confirmar nueva contraseña', 'new-password']] as $f => [$label, $ac])
      <div>
        <label class="label" for="{{ $f }}">{{ $label }}</label>
        <input id="{{ $f }}" name="{{ $f }}" type="password" autocomplete="{{ $ac }}" required class="input @error($f) is-invalid @enderror">
        @error($f)<div class="field-error">{{ $message }}</div>@enderror
      </div>
    @endforeach
    <button type="submit" class="btn btn-primary w-full">Guardar</button>
  </form>
  <form method="POST" action="{{ route('logout') }}" class="mt-4 text-center">@csrf
    <button type="submit" class="text-sm dimmed hover:underline">Cerrar sesión</button>
  </form>
</x-layouts.guest>
