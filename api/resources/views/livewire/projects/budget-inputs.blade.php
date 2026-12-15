@php $seg = 'rounded px-3 py-1.5'; @endphp
<div>
  <div class="mb-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
    @foreach (['MATERIAL' => 'Materiales', 'EQUIPMENT' => 'Equipos', 'LABOR' => 'Mano de obra', 'ALL' => 'Total insumos'] as $k => $l)
      <div class="card py-2.5"><div class="text-xs dimmed">{{ $l }}</div><div class="font-semibold">{{ Ui::money($totals[$k] ?? 0, $cur) }}</div></div>
    @endforeach
  </div>
  <div class="mb-3 flex flex-wrap items-center gap-3">
    <div class="flex rounded-md bg-zinc-100 p-0.5 text-sm dark:bg-zinc-700">
      @foreach (['ALL' => 'Todos', 'MATERIAL' => 'Materiales', 'EQUIPMENT' => 'Equipos', 'LABOR' => 'Mano de obra'] as $v => $l)
        <button type="button" wire:click="$set('type', '{{ $v }}')" class="{{ $seg }} {{ $type === $v ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed' }}">{{ $l }}</button>
      @endforeach
    </div>
    <div class="flex rounded-md bg-zinc-100 p-0.5 text-sm dark:bg-zinc-700">
      @foreach (['code' => 'Por código', 'cost' => 'Por costo'] as $v => $l)
        <button type="button" wire:click="$set('order', '{{ $v }}')" class="{{ $seg }} {{ $order === $v ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed' }}">{{ $l }}</button>
      @endforeach
    </div>
    <input type="search" class="input w-52" placeholder="Filtrar…" aria-label="Filtrar insumos" wire:model.live.debounce.300ms="term">
    @if ($edit)<button type="button" class="btn btn-light" wire:click="open">{!! Ui::icon('plus', 16) !!} Insumo propio</button>@endif
  </div>
  <div class="card overflow-hidden p-0">
    <div class="overflow-x-auto">
      <table class="tbl min-w-[860px]">
        <thead><tr>
          <th class="w-28">Código</th><th>Descripción</th><th class="w-14">Und</th><th class="num">Cantidad</th><th class="num">Precio</th>
          <th class="num">Total {{ $cur === 'USD' ? 'US$' : 'Bs.' }}</th><th class="num">Incid.</th><th class="num">Partidas</th>@if ($edit)<th class="w-20"></th>@endif
        </tr></thead>
        <tbody>
          @forelse ($rows as $r)
            <tr wire:key="pi-{{ $r['id'] }}">
              <td class="mono">{{ $r['code'] }}</td><td>{{ $r['description'] }}</td><td>{{ $r['input_type'] === 'MATERIAL' ? $r['unit_code'] : 'día' }}</td>
              <td class="num">{{ Ui::num($r['quantity'], 2) }}</td><td class="num">{{ Ui::money($r['price'], $r['currency_code']) }}</td><td class="num">{{ Ui::num($r['total'], 2) }}</td>
              <td class="num">{{ Ui::num($r['incidence'], 2) }} %</td><td class="num">{{ $r['uses'] }}</td>
              @if ($edit)
                <td class="whitespace-nowrap text-right">
                  <button type="button" class="btn btn-subtle btn-icon" wire:click="open('{{ $r['id'] }}')" aria-label="Editar {{ $r['code'] }}">{!! Ui::icon('pencil', 16) !!}</button>
                  @if ($r['uses'] === 0)<button type="button" class="btn btn-subtle btn-icon text-red-600" wire:click="remove('{{ $r['id'] }}')" aria-label="Eliminar {{ $r['code'] }}">{!! Ui::icon('trash', 16) !!}</button>@endif
                </td>
              @endif
            </tr>
          @empty
            <x-empty :cols="$edit ? 9 : 8" text="Sin insumos." />
          @endforelse
        </tbody>
      </table>
    </div>
  </div>
  <p class="mt-2 text-xs dimmed">Cantidades para ejecutar toda la obra. Los materiales incluyen desperdicio; equipos y mano de obra van en días. La mano de obra va a salario base, sin prestaciones ni bonos.</p>

  <x-modal wire:model="formOpen" :title="$rowId ? 'Insumo '.($form['code'] ?? '').' en esta obra' : 'Nuevo insumo de la obra'" width="max-w-2xl">
    <form wire:submit="save" id="pi-form">
      @include('partials.fields', ['fields' => $fields, 'values' => $form, 'editing' => (bool) $rowId])
    </form>
    <p class="mt-3 text-xs dimmed">El cambio solo afecta a esta obra; la base de precios queda igual.</p>
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="submit" form="pi-form" class="btn btn-primary">Guardar</button>
    </x-slot:footer>
  </x-modal>
</div>
