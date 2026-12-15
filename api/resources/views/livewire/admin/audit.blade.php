@php
  $ACTION = ['INSERT' => 'teal', 'UPDATE' => 'blue', 'DELETE' => 'red'];
  $eventColor = fn ($e) => preg_match('/FAIL|LOCK|REUSE|INVALID/', $e) ? 'red' : (preg_match('/OK|LOGIN/', $e) ? 'teal' : 'gray');
@endphp
<div>
  <x-page-header title="Auditoría" subtitle="Registro inalterable de cambios en los datos y de accesos. Ni siquiera la aplicación puede modificarlo o borrarlo." />
  <div class="mb-3 flex border-b border-zinc-200 dark:border-zinc-700">
    <button type="button" wire:click="$set('tab', 'data')" class="tab {{ $tab === 'data' ? 'active' : '' }}">Cambios en datos</button>
    <button type="button" wire:click="$set('tab', 'access')" class="tab {{ $tab === 'access' ? 'active' : '' }}">Accesos</button>
  </div>

  @if ($tab === 'data')
    <div class="mb-3 flex flex-wrap gap-3">
      <select wire:model.live="table" class="input w-56" aria-label="Tabla"><option value="">Tabla</option>@foreach ($list['tables'] ?? [] as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
      <select wire:model.live="action" class="input w-36" aria-label="Acción"><option value="">Acción</option><option value="INSERT">Alta</option><option value="UPDATE">Cambio</option><option value="DELETE">Baja</option></select>
    </div>
    <div class="card overflow-x-auto p-0">
      <table class="tbl min-w-[640px]">
        <thead><tr><th class="w-40">Fecha</th><th class="w-24">Acción</th><th class="w-44">Tabla</th><th>Registro</th><th class="hidden md:table-cell">Usuario</th></tr></thead>
        <tbody>
          @forelse ($list['data'] ?? [] as $r)
            @php $rec = $r['new'] ?? $r['old'] ?? []; @endphp
            <tr class="clickable" wire:click="$set('sel', {{ $r['id'] }})" wire:key="a-{{ $r['id'] }}">
              <td>{{ Ui::dateTime($r['createdAt']) }}</td>
              <td><x-badge :color="$ACTION[$r['action']] ?? 'gray'">{{ $r['action'] }}</x-badge></td>
              <td>{{ $r['table'] }}</td>
              <td class="max-w-[320px] truncate text-xs">{{ is_scalar($x = $rec['code'] ?? $rec['name'] ?? $rec['email'] ?? $r['recordId']) ? $x : $r['recordId'] }}</td>
              <td class="hidden text-xs md:table-cell">{{ $r['user'] ?? 'Sistema' }}</td>
            </tr>
          @empty
            <x-empty :cols="5" />
          @endforelse
        </tbody>
      </table>
      @include('partials.pager', ['meta' => $list['meta'] ?? null])
    </div>

    @if ($row)
      @php
        $keys = collect(array_keys($row['old'] ?? []))->merge(array_keys($row['new'] ?? []))->unique()->reject(fn ($k) => $k === 'updated_at');
        if ($row['action'] === 'UPDATE') { $keys = $keys->filter(fn ($k) => json_encode($row['old'][$k] ?? null) !== json_encode($row['new'][$k] ?? null)); }
      @endphp
      <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" wire:click.self="$set('sel', null)">
        <div class="max-h-[85vh] w-full max-w-4xl overflow-y-auto rounded-lg bg-white p-5 shadow-xl dark:bg-zinc-800" @keydown.escape.window="$wire.set('sel', null)">
          <div class="mb-2 flex items-center justify-between"><h3 class="text-base">{{ $row['action'] }} · {{ $row['table'] }}</h3>
            <button type="button" class="btn btn-subtle btn-icon" wire:click="$set('sel', null)" aria-label="Cerrar">{!! Ui::icon('x', 16) !!}</button></div>
          <p class="mb-3 text-xs dimmed">{{ Ui::dateTime($row['createdAt']) }} · {{ $row['user'] ?? 'Sistema' }} · traza {{ $row['traceId'] ?? '—' }}</p>
          <div class="grid grid-cols-[minmax(120px,auto)_1fr_1fr] gap-1 text-xs">
            <b>Campo</b><b>Antes</b><b>Después</b>
            @foreach ($keys as $k)
              <span class="mono">{{ $k }}</span>
              <code class="block whitespace-pre-wrap break-all rounded bg-zinc-100 p-1 dark:bg-zinc-900">{{ json_encode($row['old'][$k] ?? null, JSON_UNESCAPED_UNICODE) }}</code>
              <code class="block whitespace-pre-wrap break-all rounded bg-zinc-100 p-1 dark:bg-zinc-900">{{ json_encode($row['new'][$k] ?? null, JSON_UNESCAPED_UNICODE) }}</code>
            @endforeach
          </div>
        </div>
      </div>
    @endif
  @else
    <input type="search" wire:model.live.debounce.300ms="q" class="input mb-3 w-72" placeholder="Buscar por correo" aria-label="Buscar por correo">
    <div class="card overflow-x-auto p-0">
      <table class="tbl min-w-[640px]">
        <thead><tr><th class="w-40">Fecha</th><th class="w-44">Evento</th><th>Usuario</th><th class="hidden md:table-cell">IP</th><th class="hidden lg:table-cell">Navegador</th></tr></thead>
        <tbody>
          @forelse ($list['data'] ?? [] as $r)
            <tr wire:key="ac-{{ $r['id'] }}">
              <td>{{ Ui::dateTime($r['createdAt']) }}</td>
              <td><x-badge :color="$eventColor($r['event'])">{{ $r['event'] }}</x-badge></td>
              <td class="text-xs">{{ $r['user'] }} {{ $r['email'] ? '<'.$r['email'].'>' : '' }}</td>
              <td class="mono hidden md:table-cell">{{ $r['ip'] }}</td>
              <td class="hidden max-w-[260px] truncate text-xs lg:table-cell">{{ $r['userAgent'] }}</td>
            </tr>
          @empty
            <x-empty :cols="5" />
          @endforelse
        </tbody>
      </table>
      @include('partials.pager', ['meta' => $list['meta'] ?? null])
    </div>
  @endif
</div>
