@php
  $base = route('budget', $p['id']);
  $sym = $cur === 'USD' ? 'US$' : 'Bs.';
  $t = $b['totals']; $e = $t['equivalent'] ?? null;
  $w = $b['warnings'];
  $msgs = array_filter([
    $w['noApu'] ? $w['noApu'].' partida(s) sin análisis ni precio asumido' : null,
    $w['zeroPrice'] ? $w['zeroPrice'].' con precio cero' : null,
    $w['zeroQuantity'] ? $w['zeroQuantity'].' con cantidad cero' : null,
  ]);
@endphp
<div class="space-y-4">
  {{-- Encabezado --}}
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div class="max-w-[760px] space-y-1">
      <a href="{{ route('budgets') }}" wire:navigate class="inline-flex items-center gap-1 text-sm text-ocre-700 hover:underline dark:text-ocre-400">{!! Ui::icon('arrow-left', 14) !!} Presupuestos</a>
      <h1 class="text-xl font-semibold">{{ $p['name'] }}</h1>
      <div class="flex flex-wrap items-center gap-2 text-sm">
        <x-badge class="mono">{{ $p['code'] }}</x-badge>
        {!! \App\Support\Web\Options::statusBadge($p['status']) !!}
        @if ($p['is_protected'])<x-badge color="gray">{!! Ui::icon('lock', 11) !!} Protegido</x-badge>@endif
        <span class="dimmed">{{ Ui::date($p['budget_date']) }}{{ $p['budget_rate'] ? ' · tasa '.(Ui::RATE_LABEL[$p['rate_type']] ?? $p['rate_type']).' Bs. '.Ui::num($p['budget_rate'], 4).' ('.Ui::date($p['budget_rate_date']).')' : ' · sin tasa de cambio' }}</span>
      </div>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      @if (Ui::can('SCH_GANTT', 'view'))<a href="{{ url('cronograma/gantt/'.$p['id']) }}" wire:navigate class="btn btn-default">{!! Ui::icon('chart-gantt', 16) !!} Cronograma</a>@endif
      @if (Ui::can('VAL_VALUATIONS', 'view'))<a href="{{ url('valuaciones/listado/'.$p['id']) }}" wire:navigate class="btn btn-default">{!! Ui::icon('file-invoice', 16) !!} Valuaciones</a>@endif
      @if ($edit)
        <button type="button" class="btn btn-primary" wire:click="openAdd">{!! Ui::icon('plus', 16) !!} Agregar partidas</button>
        <button type="button" class="btn btn-default" wire:click="openChapter">{!! Ui::icon('folder-plus', 16) !!} Capítulo</button>
      @endif
      @if ($edit || Ui::can('PRJ_BUDGETS', 'configure'))
        <x-dropdown width="w-80">
          <x-slot:trigger><button type="button" class="btn btn-default" wire:loading.attr="disabled">Operaciones {!! Ui::icon('chevron-down', 14) !!}</button></x-slot:trigger>
          @if ($edit)
            <button type="button" class="menu-item" data-close wire:click="addBlank">{!! Ui::icon('plus', 16) !!} Partida en blanco</button>
            <button type="button" class="menu-item" data-close wire:click="op('sort')">{!! Ui::icon('sort-ascending', 16) !!} Ordenar por código COVENIN</button>
            <div class="menu-divider"></div>
            <button type="button" class="menu-item" data-close wire:click="op('recalculate')">{!! Ui::icon('refresh', 16) !!} Recalcular todo</button>
            <button type="button" class="menu-item" data-close x-on:click="$store.confirm.ask('Los insumos que vienen de la base de precios tomarán su precio actual. Se pierden los precios que haya ajustado en esta obra.', () => $wire.op('refresh-prices'), { title: 'Actualizar precios', ok: 'Continuar' })">{!! Ui::icon('search', 16) !!} Traer precios de la base</button>
            <button type="button" class="menu-item" data-close wire:click="op('refresh-rate')">{!! Ui::icon('currency-dollar', 16) !!} Actualizar tasa a la fecha del presupuesto</button>
            <button type="button" class="menu-item" data-close x-on:click="$store.confirm.ask('Se reemplazan los porcentajes, el IVA y los bonos de esta obra por los que tiene hoy la empresa.', () => $wire.op('sync-parameters'), { title: 'Copiar parámetros de la empresa', ok: 'Continuar' })">{!! Ui::icon('percentage', 16) !!} Copiar parámetros de la empresa</button>
          @endif
          @if (Ui::can('PRJ_BUDGETS', 'configure'))
            @if ($edit)<div class="menu-divider"></div>@endif
            @if ($p['is_protected'])
              <button type="button" class="menu-item" data-close x-on:click="$store.confirm.ask('Se podrá volver a modificar.', () => $wire.op('unprotect'), { title: 'Desproteger presupuesto', ok: 'Continuar' })">{!! Ui::icon('lock-open', 16) !!} Desproteger presupuesto</button>
            @else
              <button type="button" class="menu-item" data-close wire:click="op('protect')">{!! Ui::icon('lock', 16) !!} Proteger presupuesto</button>
            @endif
          @endif
        </x-dropdown>
      @endif
      @if (Ui::can('PRJ_BUDGETS', 'download'))
        <x-dropdown width="w-64">
          <x-slot:trigger><button type="button" class="btn btn-default">{!! Ui::icon('download', 16) !!} Descargar</button></x-slot:trigger>
          <label class="menu-item cursor-pointer"><input type="checkbox" wire:model.live="vat" class="h-4 w-4 accent-ocre-700"> Presupuesto con IVA</label>
          @foreach (['budget' => 'Presupuesto', 'apu' => 'Análisis de precios', 'inputs' => 'Insumos'] as $doc => $label)
            <div class="menu-label">{{ $label }}</div>
            @foreach (['pdf' => 'PDF', 'xlsx' => 'Excel'] as $fmt => $fl)
              @if ($b['itemsCount'])
                <a class="menu-item" data-close href="{{ route('budget.export', ['id' => $p['id'], 'doc' => $doc, 'format' => $fmt, 'vat' => $vat ? 1 : 0]) }}">{{ $fl }}</a>
              @else
                <button type="button" class="menu-item" disabled>{{ $fl }}</button>
              @endif
            @endforeach
          @endforeach
        </x-dropdown>
      @endif
    </div>
  </div>

  {{-- Totales --}}
  <div class="card grid gap-4 sm:grid-cols-3">
    @foreach ([['Subtotal', $t['subtotal'], $e['subtotal'] ?? null, false], ['IVA '.Ui::num($t['vatPct'], 2).' %'.($t['vatApplication'] === 'UTILITY' ? ' sobre la utilidad' : ''), $t['vat'], $e['vat'] ?? null, false], ['Total', $t['total'], $e['total'] ?? null, true]] as [$label, $v, $eq, $strong])
      <div>
        <div class="text-xs dimmed">{{ $label }}</div>
        <div @class(['num text-left', 'text-[22px] font-extrabold text-ocre-700 dark:text-ocre-400' => $strong, 'text-lg font-semibold' => ! $strong])>{{ Ui::money($v, $cur) }}</div>
        @if ($e && $eq !== null)<div class="text-xs dimmed">{{ Ui::money($eq, $e['currency']) }}</div>@endif
      </div>
    @endforeach
  </div>
  @if ($msgs)
    <div class="rounded-md border border-yellow-200 bg-yellow-50 px-3 py-2 text-sm text-yellow-900 dark:border-yellow-900 dark:bg-yellow-950/40 dark:text-yellow-200">Revise el presupuesto: {{ implode(', ', $msgs) }}.</div>
  @endif

  {{-- Pestañas --}}
  <div class="flex gap-1 border-b border-zinc-200 dark:border-zinc-700" role="tablist">
    @foreach (['items' => 'Partidas ('.$b['itemsCount'].')', 'inputs' => 'Insumos', 'summary' => 'Resumen'] as $k => $label)
      <button type="button" role="tab" @class(['tab', 'active' => $tab === $k]) wire:click="$set('tab', '{{ $k }}')">{{ $label }}</button>
    @endforeach
  </div>

  @if ($tab === 'items')
    @if (! count($b['items']))
      <div class="card py-10 text-center dimmed">El presupuesto está vacío.{{ $edit ? ' Agregue partidas desde la base de precios o cree un capítulo.' : '' }}</div>
    @else
      <div class="card overflow-hidden p-0">
        <div class="overflow-x-auto">
          <table class="tbl min-w-[820px]">
            <thead><tr>
              <th class="w-12">Nº</th><th class="w-28">Código</th><th>Descripción</th><th class="w-14">Und</th>
              <th class="num w-32">Cantidad</th><th class="num w-32">P. unitario</th><th class="num w-36">Total {{ $sym }}</th><th class="w-11"></th>
            </tr></thead>
            <tbody>
              @foreach ($b['items'] as $i => $r)
                @php $isCh = $r['row_type'] === 'CHAPTER'; $up = \App\Livewire\Projects\Budget::target($b['items'], $i, -1); $down = \App\Livewire\Projects\Budget::target($b['items'], $i, 1); @endphp
                <tr wire:key="row-{{ $r['id'] }}" @class(['bg-zinc-50 dark:bg-zinc-800/60' => $isCh, 'clickable' => ! $isCh])
                    @unless ($isCh) x-data @click="if (!$event.target.closest('button,a,input,[role=menu]')) Livewire.navigate('{{ route('budget.item', ['id' => $p['id'], 'itemId' => $r['id']]) }}')" @endunless>
                  @if ($isCh)
                    <td colspan="6" class="font-bold">{{ $r['number'] }}. {{ $r['description'] }}</td>
                    <td class="num font-bold">{{ Ui::num($chapterTotal[$r['id']] ?? 0, 2) }}</td>
                  @else
                    <td>{{ $r['alt_number'] ?: $r['number'] }}</td>
                    <td class="mono">{{ $r['covenin_code'] ?: ($r['code'] ?: '—') }}</td>
                    <td><span class="line-clamp-2">{{ $r['description'] }}</span></td>
                    <td>{{ $r['unit_code'] ?? '' }}</td>
                    <td class="num">
                      @if ($edit)
                        <input type="number" step="any" min="0" class="input input-sm num" aria-label="Cantidad de la partida {{ $r['number'] }}"
                               x-data="{ v: @js((float) $r['quantity']), o: @js((float) $r['quantity']) }" x-model="v"
                               @keydown.enter.prevent="$el.blur()" @keydown.escape="v = o; $el.blur()"
                               @blur="if (v === '' || v === null) { v = o } else if (Number(v) !== o) { $wire.saveQuantity('{{ $r['id'] }}', v) }">
                      @else
                        {{ Ui::num($r['quantity'], 2) }}
                      @endif
                    </td>
                    <td class="num">{{ Ui::num($r['unit_price'], $decimals) }}@if ($r['assumed_price'] !== null)<div class="text-xs text-orange-600">asumido</div>@endif</td>
                    <td class="num">{{ Ui::num($r['total'], 2) }}</td>
                  @endif
                  <td>
                    @if ($edit)
                      <x-dropdown width="w-56">
                        <x-slot:trigger><button type="button" class="btn btn-subtle btn-icon dimmed" aria-label="Acciones del renglón {{ $r['number'] }}">{!! Ui::icon('dots-vertical', 16) !!}</button></x-slot:trigger>
                        @if ($isCh)<button type="button" class="menu-item" data-close wire:click="openChapter('{{ $r['id'] }}')">{!! Ui::icon('pencil', 14) !!} Cambiar nombre</button>@endif
                        <button type="button" class="menu-item" data-close @disabled($up === false) wire:click="move('{{ $r['id'] }}', -1)">{!! Ui::icon('arrow-up', 14) !!} Subir</button>
                        <button type="button" class="menu-item" data-close @disabled($down === false) wire:click="move('{{ $r['id'] }}', 1)">{!! Ui::icon('arrow-down', 14) !!} Bajar</button>
                        <button type="button" class="menu-item" data-close wire:click="openAdd('{{ $r['id'] }}')">{!! Ui::icon('plus', 14) !!} Insertar partidas antes</button>
                        <button type="button" class="menu-item" data-close wire:click="openChapter(null, '{{ $r['id'] }}')">{!! Ui::icon('folder-plus', 14) !!} Insertar capítulo antes</button>
                        <div class="menu-divider"></div>
                        <button type="button" class="menu-item text-red-600" data-close
                                x-on:click="$store.confirm.ask(@js($isCh ? 'Se elimina el título «'.$r['description'].'». Sus partidas se conservan y pasan al capítulo anterior.' : '¿Eliminar la partida '.$r['number'].', «'.mb_substr($r['description'], 0, 120).'»?'), () => $wire.remove('{{ $r['id'] }}'), { title: @js($isCh ? 'Eliminar capítulo' : 'Eliminar partida'), ok: 'Eliminar', danger: true })">{!! Ui::icon('trash', 14) !!} Eliminar</button>
                      </x-dropdown>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>
      </div>
    @endif
  @elseif ($tab === 'inputs')
    <livewire:projects.budget-inputs :project="$p" :edit="$edit" :key="'inputs-'.$p['id']" />
  @else
    @php
      $sub = (float) $t['subtotal'];
      $parts = array_filter([['Materiales', $b['costs']['materials']], ['Equipos', $b['costs']['equipment']], ['Mano de obra', $b['costs']['labor']], ['Administración, utilidad y financiamiento', $b['costs']['indirect']], ['Partidas con precio asumido', $b['costs']['assumed']]], fn ($x) => (float) $x[1] !== 0.0);
      $line = fn ($label, $v, $pct) => '<div><div class="flex justify-between gap-2 text-sm"><span>'.e($label).'</span><span class="num font-semibold">'.e(Ui::money($v, $cur).' · '.Ui::num($pct, 2).' %').'</span></div>'
        .'<div class="mt-1 h-1.5 rounded-full bg-zinc-100 dark:bg-zinc-700"><div class="h-1.5 rounded-full bg-ocre-600" style="width: '.max(0, min(100, $pct)).'%"></div></div></div>';
    @endphp
    <div class="grid gap-4 lg:grid-cols-2">
      <div class="card space-y-3"><div class="font-semibold">Por capítulo</div>
        @forelse ($b['chapters'] as $c)
          {!! $line(($c['number'] ? $c['number'].'. ' : '').$c['name'].' ('.$c['items'].')', $c['total'], (float) $c['pct']) !!}
        @empty <p class="text-sm dimmed">Sin partidas.</p> @endforelse
      </div>
      <div class="card space-y-3"><div class="font-semibold">Por componente del precio</div>
        @forelse ($parts as [$l, $v])
          {!! $line($l, $v, $sub ? ((float) $v / $sub) * 100 : 0) !!}
        @empty <p class="text-sm dimmed">Sin partidas.</p> @endforelse
        <p class="text-xs dimmed">La mano de obra incluye prestaciones y bonos. La suma puede diferir en céntimos del subtotal por el redondeo de cada partida.</p>
      </div>
    </div>
  @endif

  {{-- Agregar partidas de la base --}}
  <x-modal wire:model="addOpen" title="Agregar partidas de la base de precios" width="max-w-4xl">
    @if ($addOpen)
      <div class="mb-3 grid gap-3 sm:grid-cols-2">
        <x-field label="Base de precios" for="add-book">
          <select id="add-book" class="input" wire:model.live="addBook">@foreach ($books as $id => $l)<option value="{{ $id }}">{{ $l }}</option>@endforeach</select>
        </x-field>
        <x-field label="Buscar" for="add-q">
          <input id="add-q" type="search" class="input" wire:model.live.debounce.300ms="addQ" placeholder="Código, COVENIN o descripción (* busca en cualquier parte)" autofocus>
        </x-field>
      </div>
      <div class="h-72 overflow-y-auto rounded-md border border-zinc-200 dark:border-zinc-700">
        <table class="tbl">
          <thead class="sticky top-0 bg-white dark:bg-zinc-800"><tr><th class="w-9"></th><th class="w-28">Código</th><th>Descripción</th><th class="w-14">Und</th></tr></thead>
          <tbody>
            @forelse ($templates as $tp)
              <tr class="clickable" wire:key="tp-{{ $tp['id'] }}" wire:click="toggle('{{ $tp['id'] }}')">
                <td><input type="checkbox" @checked(isset($picked[$tp['id']])) class="pointer-events-none h-4 w-4 accent-ocre-700" aria-label="Elegir {{ $tp['code'] }}" tabindex="-1"></td>
                <td class="mono">{{ $tp['code'] }}</td><td><span class="line-clamp-2">{{ $tp['description'] }}</span></td><td>{{ $tp['unit_code'] }}</td>
              </tr>
            @empty
              <tr><td colspan="4" class="py-6 text-center dimmed">Sin resultados.</td></tr>
            @endforelse
          </tbody>
        </table>
      </div>
      @if ($picked)
        <div class="mt-3 space-y-1.5">
          <div class="text-sm font-semibold">Cantidades</div>
          @foreach ($picked as $id => $x)
            <div class="flex items-center gap-3 text-sm" wire:key="pk-{{ $id }}">
              <span class="mono w-28 truncate">{{ $x['code'] }}</span><span class="line-clamp-1 flex-1">{{ $x['description'] }}</span>
              <div class="flex w-40 items-center gap-1"><input type="number" step="any" min="0" class="input input-sm num" aria-label="Cantidad de {{ $x['code'] }}" wire:model="picked.{{ $id }}.quantity"><span class="w-10 text-xs dimmed">{{ $x['unit_code'] }}</span></div>
            </div>
          @endforeach
        </div>
      @endif
      @error('add.items')<div class="field-error mt-2">{{ $message }}</div>@enderror
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="button" class="btn btn-primary" wire:click="addItems" @disabled(! $picked) wire:loading.attr="disabled">Agregar {{ count($picked) ?: '' }}</button>
    </x-slot:footer>
  </x-modal>

  {{-- Capítulo --}}
  <x-modal wire:model="chapterOpen" :title="$chapterId ? 'Cambiar nombre del capítulo' : 'Nuevo capítulo'">
    <form wire:submit="saveChapter" id="ch-form">
      <x-field label="Nombre" for="ch-name" error="chapter.description">
        <textarea id="ch-name" rows="2" class="input uppercase" wire:model="chapterName"></textarea>
      </x-field>
      <p class="mt-2 text-xs dimmed">Un capítulo agrupa las partidas que le siguen hasta el próximo capítulo.</p>
    </form>
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="submit" form="ch-form" class="btn btn-primary">Guardar</button>
    </x-slot:footer>
  </x-modal>
</div>
