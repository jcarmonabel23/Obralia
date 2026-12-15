<div>
  <x-page-header title="Usuarios y permisos">
    @if (Ui::can('ADM_USERS', 'add_new'))
      <button type="button" class="btn btn-primary" wire:click="startCreate">{!! Ui::icon('plus', 16) !!} Agregar usuario</button>
    @endif
  </x-page-header>
  <p class="-mt-3 mb-4 text-sm dimmed">Usuarios con acceso a <b>{{ $company?->name }}</b>. Los permisos se asignan por empresa: un mismo usuario puede tener roles distintos en otra constructora.</p>

  <div class="relative mb-3 w-full sm:w-[360px]">
    <span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 dimmed">{!! Ui::icon('search', 16) !!}</span>
    <input type="search" wire:model.live.debounce.300ms="q" class="input pl-8" placeholder="Buscar por nombre, correo o cargo" aria-label="Buscar">
  </div>

  <div class="card overflow-x-auto p-0">
    <table class="tbl min-w-[640px]">
      <thead><tr><th>Nombre</th><th class="hidden md:table-cell">Cargo</th><th>Perfil</th><th>Estado</th><th class="hidden lg:table-cell">Último ingreso</th></tr></thead>
      <tbody>
        @forelse ($rows as $u)
          <tr wire:key="u-{{ $u['id'] }}" class="clickable" wire:click="open('{{ $u['id'] }}')">
            <td><div class="font-medium">{{ $u['name'] }}</div><div class="text-xs dimmed">{{ $u['email'] }}</div></td>
            <td class="hidden md:table-cell">{{ $u['position'] ?? '—' }}</td>
            <td>
              @if ($u['isPlatformAdmin'])<x-badge color="violet">Admin. plataforma</x-badge>
              @elseif ($u['isCompanyAdmin'])<x-badge color="ocre">Admin. empresa</x-badge>
              @else<x-badge>Por módulos</x-badge>@endif
            </td>
            <td class="space-x-1">
              @if (! $u['isActive'] || ! $u['membershipActive'])<x-badge>Inactivo</x-badge>@else<x-badge color="teal">Activo</x-badge>@endif
              @if ($u['locked'])<x-badge color="red">Bloqueado</x-badge>@endif
              @if ($u['mustChangePassword'])<x-badge color="yellow">Cambio de clave</x-badge>@endif
              @if (! ($u['otpEnabled'] ?? true))<x-badge color="orange">Sin código</x-badge>@endif
            </td>
            <td class="hidden lg:table-cell">{{ Ui::dateTime($u['lastLoginAt']) }}</td>
          </tr>
        @empty
          <x-empty :cols="5" />
        @endforelse
      </tbody>
    </table>
  </div>

  {{-- Alta --}}
  <x-modal wire:model="creating" title="Agregar usuario a la empresa" width="max-w-2xl">
    <p class="mb-3 text-sm dimmed">Si el correo ya tiene cuenta en Obralia (por otra empresa), se le da acceso a esta sin cambiar su contraseña.</p>
    <form wire:submit="create" id="new-user">@include('partials.fields', ['fields' => $fields, 'model' => 'new', 'values' => $new])</form>
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="submit" form="new-user" class="btn btn-primary" wire:loading.attr="disabled">Agregar</button>
    </x-slot:footer>
  </x-modal>

  {{-- Panel del usuario --}}
  @if ($detail)
    <div class="fixed inset-0 z-50 flex justify-end bg-black/30" wire:click.self="close" wire:key="drawer-{{ $detail['id'] }}">
      <div class="h-full w-full max-w-3xl overflow-y-auto bg-white p-5 shadow-xl dark:bg-zinc-800" @keydown.escape.window="$wire.close()">
        <div class="mb-3 flex items-start justify-between gap-3">
          <div><div class="text-lg font-semibold">{{ $detail['name'] }}</div><div class="text-sm dimmed">{{ $detail['email'] }}</div></div>
          <div class="flex items-start gap-2">
            @if ($detail['otherCompanies'])<div class="max-w-[260px] text-right text-xs dimmed">También en: {{ implode(', ', $detail['otherCompanies']) }}</div>@endif
            <button type="button" class="btn btn-subtle btn-icon" wire:click="close" aria-label="Cerrar">{!! Ui::icon('x', 18) !!}</button>
          </div>
        </div>
        <div class="mb-4 flex border-b border-zinc-200 dark:border-zinc-700">
          @foreach (['perms' => 'Permisos en esta empresa', 'data' => 'Datos', 'security' => 'Seguridad'] as $k => $l)
            <button type="button" wire:click="$set('tab', '{{ $k }}')" class="tab {{ $tab === $k ? 'active' : '' }}">{{ $l }}</button>
          @endforeach
        </div>

        @if ($tab === 'perms')
          @if ($detail['isPlatformAdmin'])
            <div class="rounded-md bg-violet-50 p-3 text-sm text-violet-800 dark:bg-violet-900/30 dark:text-violet-200">Administrador de la plataforma: tiene todos los permisos en todas las empresas.</div>
          @else
            @php
              $mods = collect($catalog['modules'])->where('scope', '!=', 'platform');
              $permName = collect($catalog['permissions'])->pluck('name', 'slug');
              $roles = collect($catalog['roles']);
            @endphp
            @if ($detail['isCompanyAdmin'])
              <div class="mb-3 rounded-md bg-ocre-50 p-3 text-sm text-ocre-800 dark:bg-ocre-900/30 dark:text-ocre-200">Es administrador de esta empresa: tiene todos los permisos de la empresa aunque no tenga roles asignados.</div>
            @endif
            <p class="mb-3 text-xs dimmed">Asigne un rol por módulo (y, si hace falta, permisos adicionales). Los permisos marcados en gris vienen del rol.</p>
            <div class="space-y-3">
              @foreach ($mods->whereNull('parent_code') as $p)
                @php $kids = $mods->where('parent_code', $p['code']); @endphp
                <div class="rounded-md border border-zinc-200 p-2.5 dark:border-zinc-700" wire:key="g-{{ $p['code'] }}">
                  <div class="mb-1 flex items-center justify-between gap-2">
                    <div class="font-semibold">{{ $p['name'] }}</div>
                    @if ($edit)
                      <select class="input input-sm w-[210px]" x-data @change="$wire.applyRoleToGroup('{{ $p['code'] }}', $el.value); $el.value = ''" aria-label="Aplicar rol a todo el grupo">
                        <option value="">Aplicar rol a todo el grupo</option>
                        @foreach ($roles as $r)<option value="{{ $r['id'] }}">{{ $r['name'] }}</option>@endforeach
                      </select>
                    @endif
                  </div>
                  <table class="w-full text-sm">
                    @foreach ($kids->isEmpty() ? [$p] : $kids as $m)
                      @php $code = $m['code']; $from = $byRole($code); $sel = $assign[$code]['roleIds'] ?? []; @endphp
                      <tr class="border-t border-zinc-100 align-top dark:border-zinc-700/60" wire:key="m-{{ $code }}">
                        <td class="w-[190px] py-1.5 pr-2">
                          <div class="font-medium">{{ $m['name'] }}</div>
                          @if ($m['scope'] === 'global')<x-badge color="violet">Global</x-badge>@endif
                          @if ($m['is_offline'])<x-badge>Próx.</x-badge>@endif
                        </td>
                        <td class="w-[220px] py-1.5 pr-2">
                          <div x-data="{ o: false }" class="relative">
                            <button type="button" class="input input-sm flex items-center justify-between text-left" @click="o = !o" @disabled(! $edit)>
                              <span class="truncate">{{ $roles->whereIn('id', $sel)->pluck('name')->implode(', ') ?: 'Sin rol' }}</span>{!! Ui::icon('chevron-down', 12) !!}
                            </button>
                            <div x-show="o" x-cloak @click.outside="o = false" class="absolute z-10 mt-1 w-full rounded-md border border-zinc-200 bg-white p-1.5 shadow-lg dark:border-zinc-700 dark:bg-zinc-800">
                              @foreach ($roles as $r)
                                <label class="flex items-center gap-1.5 rounded px-1.5 py-1 text-xs hover:bg-zinc-100 dark:hover:bg-zinc-700"><input type="checkbox" value="{{ $r['id'] }}" wire:model.live="assign.{{ $code }}.roleIds" class="accent-ocre-700"> {{ $r['name'] }}</label>
                              @endforeach
                            </div>
                          </div>
                        </td>
                        <td class="py-1.5">
                          <div class="flex flex-wrap gap-1">
                            @foreach ($m['permissions'] as $perm)
                              @if (in_array($perm, $from, true))
                                <span class="badge bg-zinc-200 text-zinc-700 normal-case tracking-normal dark:bg-zinc-600 dark:text-zinc-100">✓ {{ $permName[$perm] ?? $perm }}</span>
                              @else
                                <label class="badge cursor-pointer border border-zinc-300 bg-white text-zinc-700 normal-case tracking-normal has-[:checked]:border-ocre-600 has-[:checked]:bg-ocre-50 has-[:checked]:text-ocre-800 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200">
                                  <input type="checkbox" class="sr-only" value="{{ $perm }}" wire:model="assign.{{ $code }}.permissions" @disabled(! $edit)>{{ $permName[$perm] ?? $perm }}
                                </label>
                              @endif
                            @endforeach
                          </div>
                        </td>
                      </tr>
                    @endforeach
                  </table>
                </div>
              @endforeach
            </div>
            @if ($edit)<div class="mt-3 flex justify-end"><button type="button" class="btn btn-primary" wire:click="savePermissions" wire:loading.attr="disabled">Guardar permisos</button></div>@endif
          @endif
        @elseif ($tab === 'data')
          <form wire:submit="saveProfile">
            @include('partials.fields', ['fields' => $fields, 'values' => $form, 'editing' => true])
            <label class="mt-3 inline-flex items-center gap-2 text-sm"><input type="checkbox" wire:model="form.isActive" class="h-4 w-4 accent-ocre-700" @disabled($detail['id'] === $me)> Usuario activo</label>
            <div class="mt-3 rounded-md border border-zinc-200 p-3 dark:border-zinc-700">
              <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" wire:model="form.otpEnabled" class="h-4 w-4 accent-ocre-700" @disabled(! $edit || ($detail['otherCompanies'] && ! $platform))> Pedir código de verificación al ingresar</label>
              <p class="mt-1 text-xs dimmed">Con la opción activa, al ingresar se envía un código de 6 dígitos al correo del usuario. Sin ella, entra solo con su contraseña: es menos seguro.@if ($detail['otherCompanies'] && ! $platform) Como también trabaja en otras empresas, solo la cambia el administrador de la plataforma.@endif</p>
              @error('form.otpEnabled')<div class="field-error">{{ $message }}</div>@enderror
            </div>
            @if ($edit)<div class="mt-3 flex justify-end"><button type="submit" class="btn btn-primary">Guardar</button></div>@endif
          </form>
        @else
          <div class="space-y-3">
            <p class="text-sm">Último ingreso: {{ Ui::dateTime($detail['lastLoginAt']) }}</p>
            @if ($edit)
              <div class="flex flex-wrap gap-2" x-data>
                <button type="button" class="btn btn-light" @click="$store.confirm.ask('Se generará una contraseña temporal, se enviará por correo y se cerrarán sus sesiones.', () => $wire.action('reset-password'), { ok: 'Continuar' })">{!! Ui::icon('key', 16) !!} Restablecer contraseña</button>
                @if ($detail['locked'])<button type="button" class="btn btn-light" wire:click="action('unlock')">{!! Ui::icon('lock-open', 16) !!} Desbloquear</button>@endif
                <button type="button" class="btn btn-light" @click="$store.confirm.ask('Se cerrarán todas las sesiones abiertas del usuario.', () => $wire.action('revoke-sessions'), { ok: 'Continuar' })">{!! Ui::icon('logout', 16) !!} Cerrar sesiones</button>
              </div>
            @endif
            @if (Ui::can('ADM_USERS', 'delete') && $detail['id'] !== $me)
              <button type="button" class="btn btn-subtle text-red-600" x-data @click="$store.confirm.ask(@js($detail['name'].' perderá el acceso a esta empresa (su cuenta y sus accesos a otras empresas se mantienen).'), () => $wire.removeFromCompany(), { title: 'Retirar de la empresa', ok: 'Retirar', danger: true })">{!! Ui::icon('user-minus', 16) !!} Retirar de esta empresa</button>
            @endif
          </div>
        @endif
      </div>
    </div>
  @endif
</div>
