@php
  $itemUrl = fn ($id) => route('budget.item', ['id' => $p['id'], 'itemId' => $id]);
  $extra = '<hr class="my-2 border-zinc-200 dark:border-zinc-700">'
    .($t['assumed_price'] !== null ? '<div class="flex justify-between text-sm font-semibold text-orange-600"><span>Precio asumido</span><span>'.e(Ui::money($t['assumed_price'], $cur)).'</span></div>' : '')
    .'<div class="flex justify-between text-sm"><span>Total de la partida</span><b>'.e(Ui::money($t['total'], $cur)).'</b></div>'
    .(! empty($a['rate']) ? '<p class="text-xs dimmed">Tasa congelada en la obra: Bs. '.e(Ui::num($a['rate'], 4)).' por US$.</p>' : '');
@endphp
<div class="space-y-4">
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div class="max-w-[860px] space-y-1">
      <a href="{{ route('budget', $p['id']) }}" wire:navigate class="inline-flex items-center gap-1 text-sm text-ocre-700 hover:underline dark:text-ocre-400">{!! Ui::icon('arrow-left', 14) !!} {{ $p['code'] }} · {{ $p['name'] }}</a>
      <div class="flex flex-wrap items-center gap-2">
        <h1 class="text-xl font-semibold">Partida {{ $t['alt_number'] ?: $t['number'] }}</h1>
        @if ($t['code'] || $t['covenin_code'])<x-badge class="mono">{{ implode(' · ', array_filter([$t['code'], $t['covenin_code']])) }}</x-badge>@endif
        @if ($p['is_protected'])<x-badge>Protegido</x-badge>@endif
      </div>
      <p class="whitespace-pre-line">{{ $t['description'] }}</p>
      <p class="text-sm dimmed">Cantidad <b>{{ Ui::num($t['quantity'], 2) }} {{ $t['unit_code'] ?? '' }}</b> · rendimiento <b>{{ Ui::num($t['yield'], 4) }}</b> {{ $t['unit_code'] ?? 'und' }}/día{{ $t['notes'] ? ' · '.$t['notes'] : '' }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      @if ($prev)<a href="{{ $itemUrl($prev) }}" wire:navigate class="btn btn-default btn-icon" aria-label="Partida anterior">{!! Ui::icon('chevron-left', 18) !!}</a>
      @else<button type="button" class="btn btn-default btn-icon" disabled aria-label="Partida anterior">{!! Ui::icon('chevron-left', 18) !!}</button>@endif
      @if ($next)<a href="{{ $itemUrl($next) }}" wire:navigate class="btn btn-default btn-icon" aria-label="Partida siguiente">{!! Ui::icon('chevron-right', 18) !!}</a>
      @else<button type="button" class="btn btn-default btn-icon" disabled aria-label="Partida siguiente">{!! Ui::icon('chevron-right', 18) !!}</button>@endif
      @if ($edit)
        <button type="button" class="btn btn-default" wire:click="openData">{!! Ui::icon('pencil', 16) !!} Datos y precio</button>
        <button type="button" class="btn btn-default" wire:click="openSolve">{!! Ui::icon('target-arrow', 16) !!} Llegar a un precio</button>
      @endif
      @if (Ui::can('PRJ_BUDGETS', 'download'))
        <a href="{{ route('budget.export', ['id' => $p['id'], 'doc' => 'apu', 'format' => 'pdf', 'itemId' => $t['id']]) }}" class="btn btn-default btn-icon" title="Descargar este análisis en PDF" aria-label="Descargar PDF">{!! Ui::icon('download', 18) !!}</a>
      @endif
    </div>
  </div>

  @foreach ($a['warnings'] ?? [] as $w)
    <div class="rounded-md border border-yellow-200 bg-yellow-50 px-3 py-2 text-sm text-yellow-900 dark:border-yellow-900 dark:bg-yellow-950/40 dark:text-yellow-200">{{ $w }}</div>
  @endforeach

  @if ($a)
    <div class="grid gap-4 lg:grid-cols-3">
      <div class="lg:col-span-2">
        @if ($editing)
          @include('partials.apu-lines-editor', ['found' => $found])
        @else
          @if ($edit)<div class="mb-2 flex justify-end"><button type="button" class="btn btn-light btn-sm" wire:click="startEditing">{!! Ui::icon('pencil', 14) !!} Editar insumos</button></div>@endif
          @include('partials.apu-tables', ['a' => $a, 'cur' => $cur])
        @endif
      </div>
      <div>@include('partials.apu-summary', ['a' => $a, 'cur' => $cur, 'unit' => $t['unit_code'], 'extra' => $extra])</div>
    </div>
  @else
    <div class="rounded-md border border-orange-200 bg-orange-50 px-3 py-2 text-sm text-orange-900">No se pudo calcular el análisis de esta partida.</div>
  @endif

  <x-modal wire:model="dataOpen" :title="'Partida '.($t['alt_number'] ?: $t['number'])" width="max-w-2xl">
    <form wire:submit="saveData" id="bi-form">
      @include('partials.fields', ['fields' => $fields, 'values' => $form, 'editing' => true])
    </form>
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="submit" form="bi-form" class="btn btn-primary">Guardar</button>
    </x-slot:footer>
  </x-modal>

  <x-modal wire:model="solveOpen" title="Llegar a un precio unitario">
    <div class="space-y-3">
      <p class="text-sm">Precio calculado hoy: <b>{{ Ui::money($a['unitPrice'] ?? 0, $cur) }}</b></p>
      <x-field label="Precio unitario deseado" for="sv-target"><input id="sv-target" type="number" step="any" min="0" class="input num" wire:model.live.debounce.400ms="target"></x-field>
      <div><div class="label">Ajustando</div>
        <div class="grid grid-cols-2 rounded-md bg-zinc-100 p-0.5 text-sm dark:bg-zinc-700">
          @foreach (['UTILITY' => 'La utilidad', 'YIELD' => 'El rendimiento'] as $v => $l)
            <button type="button" wire:click="$set('method', '{{ $v }}')" class="rounded px-3 py-1.5 {{ $method === $v ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed' }}">{{ $l }}</button>
          @endforeach
        </div></div>
      @if ($solveError)<div class="rounded-md border border-orange-200 bg-orange-50 px-3 py-2 text-sm text-orange-900 dark:border-orange-900 dark:bg-orange-950/40 dark:text-orange-200">{{ $solveError }}</div>@endif
      @if ($solved)
        <div class="rounded-md border border-teal-200 bg-teal-50 px-3 py-2 text-sm text-teal-900 dark:border-teal-900 dark:bg-teal-950/40 dark:text-teal-200">
          {{ $solved['field'] === 'yield' ? 'Rendimiento' : 'Utilidad' }}: de {{ Ui::num($solved['before'], 4) }} a <b>{{ Ui::num($solved['value'], 4) }}</b>{{ $solved['field'] === 'yield' ? ' '.($t['unit_code'] ?? 'und').'/día' : ' %' }}.
          El precio queda en <b>{{ Ui::money($solved['achieved'], $cur) }}</b>.{{ $t['assumed_price'] !== null ? ' Se quitará el precio asumido.' : '' }}
        </div>
      @endif
    </div>
    <x-slot:footer>
      <button type="button" class="btn btn-default" wire:click="solve(false)" @disabled(! (float) $target) wire:loading.attr="disabled">Calcular</button>
      <button type="button" class="btn btn-primary" wire:click="solve(true)" @disabled(! $solved) wire:loading.attr="disabled">Aplicar a la partida</button>
    </x-slot:footer>
  </x-modal>
</div>
