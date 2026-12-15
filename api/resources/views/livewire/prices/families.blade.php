<div>
  @include('livewire.crud')
  @if ($family)
    <div class="fixed inset-0 z-50 flex justify-end bg-black/30" wire:click.self="$set('fam', null)">
      <div class="flex h-full w-full max-w-md flex-col bg-white p-5 shadow-xl dark:bg-zinc-800" @keydown.escape.window="$wire.set('fam', null)">
        <div class="mb-3 flex items-center justify-between"><h3 class="text-base">{{ $family['code'] }} · {{ $family['name'] }}</h3>
          <button type="button" class="btn btn-subtle btn-icon" wire:click="$set('fam', null)" aria-label="Cerrar">{!! Ui::icon('x', 16) !!}</button></div>
        @if (Ui::can('PRC_FAMILIES', 'edit'))
          <form wire:submit="saveIndex" class="mb-3 flex items-end gap-2">
            <x-field label="Año" for="ix-y" class="w-20"><input id="ix-y" type="number" min="1950" max="2100" wire:model="idx.year" class="input num"></x-field>
            <x-field label="Mes" for="ix-m" class="w-16"><input id="ix-m" type="number" min="1" max="12" wire:model="idx.month" class="input num"></x-field>
            <x-field label="Índice" for="ix-v" class="w-32" error="idx.indexes.0.value"><input id="ix-v" type="number" step="any" min="0" wire:model="idx.value" class="input num"></x-field>
            <button type="submit" class="btn btn-primary">Guardar</button>
          </form>
          @error('idx.indexes')<div class="field-error mb-2">{{ $message }}</div>@enderror
        @endif
        <p class="mb-2 text-xs dimmed">{{ count($indexes) }} índices registrados (más recientes primero).</p>
        <div class="flex-1 overflow-y-auto">
          <table class="tbl">
            <thead><tr><th>Período</th><th class="num">Índice</th><th>Fuente</th><th></th></tr></thead>
            <tbody>
              @foreach ($indexes as $i)
                <tr wire:key="ix-{{ $i['id'] }}">
                  <td>{{ \App\Livewire\Prices\Families::MONTHS[$i['month'] - 1] }} {{ $i['year'] }}</td>
                  <td class="num">{{ Ui::num($i['value'], 4) }}</td>
                  <td><x-badge :color="$i['source'] === 'MANUAL' ? 'blue' : 'violet'">{{ $i['source'] }}</x-badge></td>
                  <td class="text-right">@if (Ui::can('PRC_FAMILIES', 'edit'))<button type="button" class="btn btn-subtle btn-icon text-red-600" wire:click="deleteIndex('{{ $i['id'] }}')" aria-label="Eliminar">{!! Ui::icon('trash', 14) !!}</button>@endif</td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    </div>
  @endif
</div>
