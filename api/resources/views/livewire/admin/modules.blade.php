<div>
  <x-page-header title="Módulos" subtitle="Encienda o apague módulos para toda la plataforma. Un módulo «fuera de línea» se muestra con su mensaje y la API lo rechaza (503)." />
  <div class="card overflow-x-auto p-0">
    <table class="tbl min-w-[760px]">
      <thead><tr><th class="w-40">Código</th><th>Nombre</th><th class="w-28">Alcance</th><th class="w-28">Fuera de línea</th><th>Mensaje</th></tr></thead>
      <tbody>
        @foreach ($rows as $m)
          <tr wire:key="m-{{ $m['id'] }}">
            <td class="mono {{ $m['parent_code'] ? 'pl-7' : '' }}">{{ $m['code'] }}</td>
            <td>
              @if ($edit)
                <input class="input input-sm" value="{{ $m['name'] }}" x-data @change="$wire.patch('{{ $m['id'] }}', 'name', $el.value)">
              @else {{ $m['name'] }} @endif
            </td>
            <td><x-badge :color="['platform' => 'violet', 'global' => 'blue'][$m['scope']] ?? 'gray'">{{ ['company' => 'Empresa', 'global' => 'Global', 'platform' => 'Plataforma'][$m['scope']] ?? $m['scope'] }}</x-badge></td>
            <td><input type="checkbox" class="h-4 w-4 accent-ocre-700" @checked($m['is_offline']) @disabled(! $edit) x-data @change="$wire.patch('{{ $m['id'] }}', 'is_offline', $el.checked)" aria-label="Fuera de línea"></td>
            <td>
              @if ($edit)
                <input class="input input-sm" value="{{ $m['offline_message'] }}" x-data @change="$wire.patch('{{ $m['id'] }}', 'offline_message', $el.value)">
              @else {{ $m['offline_message'] }} @endif
            </td>
          </tr>
        @endforeach
      </tbody>
    </table>
  </div>
</div>
