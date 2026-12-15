<div>
  <div class="mb-3 flex gap-1 border-b border-zinc-200 dark:border-zinc-700" role="tablist">
    @foreach (Ui::INPUT_TYPE as $t => $label)
      <button type="button" role="tab" @class(['tab', 'active' => $this->type === $t]) aria-selected="{{ $this->type === $t ? 'true' : 'false' }}" wire:click="$set('type', '{{ $t }}')">{{ $label }}</button>
    @endforeach
  </div>
  @include('livewire.crud')

  @if ($input)
    <div class="fixed inset-0 z-50 flex justify-end bg-black/30" wire:click.self="$set('hist', null)">
      <div class="flex h-full w-full max-w-md flex-col gap-3 bg-white p-5 shadow-xl dark:bg-zinc-800" @keydown.escape.window="$wire.set('hist', null)">
        <div class="flex items-center justify-between"><h3 class="text-base">Historial · {{ $input['code'] }}</h3>
          <button type="button" class="btn btn-subtle btn-icon" wire:click="$set('hist', null)" aria-label="Cerrar">{!! Ui::icon('x', 16) !!}</button></div>
        <p class="text-sm">{{ $input['description'] }}</p>
        <p class="text-sm">Precio actual: <b>{{ Ui::money($input['price'], $input['currency_code'], 4) }}</b></p>
        <div class="flex-1 overflow-y-auto">
          <table class="tbl">
            <thead><tr><th>Registrado</th><th>Fecha precio</th><th class="num">Precio anterior</th></tr></thead>
            <tbody>
              @forelse ($history as $h)
                <tr><td>{{ Ui::dateTime($h['created_at']) }}</td><td>{{ Ui::date($h['price_date']) }}</td><td class="num">{{ Ui::money($h['price'], $h['currency_code'], 4) }}</td></tr>
              @empty
                <tr><td colspan="3" class="dimmed">Sin cambios de precio registrados.</td></tr>
              @endforelse
            </tbody>
          </table>
        </div>
      </div>
    </div>
  @endif

  <x-modal wire:model="adjustOpen" title="Ajuste porcentual de precios">
    <form wire:submit="adjust" id="adj-form" class="space-y-3">
      <p class="text-sm">Se aplicará a todos los insumos de tipo <b>{{ mb_strtolower(\App\Support\Web\Options::INPUT_TYPE[$this->type]) }}</b> de la base seleccionada{{ $this->family ? ' y de la familia filtrada' : '' }}.</p>
      <x-field label="Porcentaje (negativo para rebajar)" for="pct" error="adj.percent">
        <div class="flex items-center gap-2"><input id="pct" type="number" step="any" min="-90" max="1000" wire:model="pct" class="input num w-32"><span class="dimmed">%</span></div>
      </x-field>
    </form>
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="submit" form="adj-form" class="btn btn-primary" wire:loading.attr="disabled" wire:target="adjust">Aplicar</button>
    </x-slot:footer>
  </x-modal>
</div>
