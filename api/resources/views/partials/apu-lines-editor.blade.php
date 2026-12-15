{{-- Editor de líneas de un APU. Variables: $found (resultados de búsqueda), acción de guardado $saveAction. --}}
@php $used = collect($this->lines)->pluck('input_id')->flip(); @endphp
<div class="card">
  <div class="mb-3 flex items-center justify-between">
    <b>Insumos de la partida</b>
    <div class="flex gap-2">
      <button type="button" class="btn btn-default btn-sm" wire:click="cancelEditing">{!! Ui::icon('x', 14) !!} Cancelar</button>
      <button type="button" class="btn btn-primary btn-sm" wire:click="{{ $saveAction ?? 'saveLines' }}" wire:loading.attr="disabled">{!! Ui::icon('device-floppy', 14) !!} Guardar</button>
    </div>
  </div>
  <div class="mb-3 flex flex-wrap items-start gap-2">
    <div class="flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700">
      @foreach (['MATERIAL' => 'Material', 'EQUIPMENT' => 'Equipo', 'LABOR' => 'M. obra'] as $v => $l)
        <button type="button" wire:click="$set('lkType', '{{ $v }}')" class="rounded px-2.5 py-1.5 {{ $this->lkType === $v ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed' }}">{{ $l }}</button>
      @endforeach
    </div>
    <div class="relative min-w-[240px] flex-1" x-data="{ open: true }" @click.outside="open = false">
      <span class="pointer-events-none absolute left-2.5 top-2 dimmed">{!! Ui::icon('plus', 14) !!}</span>
      <input type="search" class="input input-sm pl-7" wire:model.live.debounce.300ms="lkQ" @focus="open = true" @input="open = true" @keydown.escape="open = false"
             placeholder="Buscar insumo por código o descripción (mín. 2 letras)…" aria-label="Buscar insumo">
      @if (mb_strlen(trim($this->lkQ)) >= 2)
        <div x-show="open" class="absolute z-30 mt-1 max-h-72 w-full overflow-y-auto rounded-md border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-800">
          @forelse ($found as $i)
            <button type="button" @disabled($used->has($i['id'])) wire:click="addLine('{{ $i['id'] }}')"
                    class="block w-full px-3 py-1.5 text-left text-sm hover:bg-ocre-50 disabled:opacity-40 dark:hover:bg-zinc-700">
              <span class="mono">{{ $i['code'] }}</span> · {{ $i['description'] }} <span class="dimmed">({{ $i['unit_code'] ?? '' }}){{ isset($i['hint']) ? ' · '.$i['hint'] : '' }}</span>
            </button>
          @empty
            <div class="px-3 py-2 text-sm dimmed">Sin resultados</div>
          @endforelse
        </div>
      @endif
    </div>
  </div>
  @foreach (Ui::INPUT_TYPE as $tp => $label)
    @php $rows = collect($this->lines)->filter(fn ($l) => ($l['input']['input_type'] ?? null) === $tp); @endphp
    @if ($rows->isNotEmpty())
      <div class="mt-2 text-sm font-semibold">{{ $label }}</div>
      <div class="overflow-x-auto">
        <table class="tbl min-w-[560px]">
          <tbody>
            @foreach ($rows as $idx => $l)
              <tr wire:key="ln-{{ $l['input_id'] }}">
                <td class="mono w-28">{{ $l['input']['code'] }}</td>
                <td>{{ $l['input']['description'] }}</td>
                <td class="w-32"><input type="number" step="any" min="0" class="input input-sm num @error('lines.lines.'.$idx.'.quantity') is-invalid @enderror" aria-label="Cantidad" wire:model="lines.{{ $idx }}.quantity"></td>
                <td class="w-28">
                  @if ($tp === 'MATERIAL')
                    <input type="number" step="any" min="0" class="input input-sm num" aria-label="Desperdicio %" placeholder="{{ Ui::num($l['input']['waste_pct'] ?? 0, 2) }} %" wire:model="lines.{{ $idx }}.waste_pct">
                  @elseif ($tp === 'EQUIPMENT')
                    <input type="number" step="any" min="0" class="input input-sm num" aria-label="Depreciación" placeholder="{{ Ui::num($l['input']['depreciation'] ?? 0, 4) }}" wire:model="lines.{{ $idx }}.depreciation">
                  @endif
                </td>
                <td class="w-10"><button type="button" class="btn btn-subtle btn-icon text-red-600" wire:click="removeLine({{ $idx }})" aria-label="Quitar">{!! Ui::icon('trash', 14) !!}</button></td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>
    @endif
  @endforeach
  @if (empty($this->lines))<p class="text-sm dimmed">La partida no tiene insumos. Búsquelos arriba para agregarlos.</p>@endif
  @if ($errors->has('lines.*'))<div class="field-error mt-2">{{ collect($errors->getMessages())->filter(fn ($v, $k) => str_starts_with($k, 'lines.'))->flatten()->first() }}</div>@endif
  <p class="mt-3 text-xs dimmed">Desperdicio y depreciación vacíos usan el valor del insumo.</p>
</div>
