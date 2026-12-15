<div>
  <x-page-header title="Mi cuenta" :subtitle="$user->name.' · '.$user->email" />
  <div class="grid gap-4 md:grid-cols-12">
    <div class="card md:col-span-5">
      <h3 class="mb-1 text-base">Cambiar contraseña</h3>
      <p class="mb-3 text-xs dimmed">Mínimo {{ $minLength }} caracteres, con mayúsculas, minúsculas, números y símbolos.</p>
      <form wire:submit="changePassword" class="space-y-3">
        <x-field label="Contraseña actual" for="cp" error="currentPassword"><input id="cp" type="password" wire:model="currentPassword" autocomplete="current-password" class="input @error('currentPassword') is-invalid @enderror"></x-field>
        <x-field label="Nueva contraseña" for="np" error="newPassword"><input id="np" type="password" wire:model="newPassword" autocomplete="new-password" class="input @error('newPassword') is-invalid @enderror"></x-field>
        <x-field label="Confirmar nueva contraseña" for="np2"><input id="np2" type="password" wire:model="newPassword_confirmation" autocomplete="new-password" class="input"></x-field>
        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Guardar</button>
      </form>
    </div>
    <div class="space-y-4 md:col-span-7">
      <div class="card">
        <h3 class="mb-2 text-base">Mis empresas</h3>
        @foreach ($companies as $c)
          <div class="text-sm">{{ $c['company']->name }}
            @if ($c['membership']?->is_company_admin || $user->is_platform_admin)<x-badge color="ocre">Administrador</x-badge>@endif
            @if ($c['membership']?->is_default)<x-badge>Por defecto</x-badge>@endif
          </div>
        @endforeach
      </div>
      <div class="card overflow-x-auto p-0">
        <table class="tbl">
          <thead><tr><th>Inicio</th><th>Última actividad</th><th>IP</th><th class="hidden lg:table-cell">Navegador</th><th></th></tr></thead>
          <tbody>
            @foreach ($sessions as $s)
              <tr wire:key="s-{{ $s->id }}">
                <td>{{ Ui::dateTime($s->created_at) }} @if ($s->id === $currentId)<x-badge color="ocre">Actual</x-badge>@endif</td>
                <td>{{ Ui::dateTime($s->last_activity_at) }}</td>
                <td class="mono">{{ $s->ip }}</td>
                <td class="hidden max-w-[260px] truncate text-xs lg:table-cell" title="{{ $s->user_agent }}">{{ $s->user_agent }}</td>
                <td class="text-right">@if ($s->id !== $currentId)<button type="button" class="btn btn-subtle btn-sm text-red-600" wire:click="revoke('{{ $s->id }}')">Cerrar</button>@endif</td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
      <button type="button" class="btn btn-default text-red-600" x-data
              @click="$store.confirm.ask('Se cerrarán todas sus sesiones, incluida esta.', () => $wire.logoutAll(), { title: 'Cerrar todas las sesiones', ok: 'Cerrar todas', danger: true })">Cerrar todas mis sesiones</button>
    </div>
  </div>
</div>
