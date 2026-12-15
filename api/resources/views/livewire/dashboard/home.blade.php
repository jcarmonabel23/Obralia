@php
  $L = \App\Livewire\Home::LEVEL;
  $pct = fn ($v) => $v === null ? '—' : Ui::num($v, 1).' %';
  $top = array_slice($alerts['alerts'], 0, 5);
  $total = count($alerts['alerts']);
  $stats = array_filter([
    $d['projects'] !== null ? ['Obras', $d['projects'], 'building-skyscraper', Ui::can('PRJ_PROJECTS') ? '/obras/listado' : '/obras/presupuestos'] : null,
    ...($d['prices'] ? [
      ['Bases de precios', $d['prices']['priceBooks'], 'books', '/precios/bases'],
      ['Partidas (APU)', $d['prices']['items'], 'list-details', '/precios/partidas'],
      ['Materiales', $d['prices']['materials'], 'box', '/precios/insumos'],
      ['Equipos', $d['prices']['equipment'], 'tool', '/precios/insumos'],
      ['Mano de obra', $d['prices']['labor'], 'users-group', '/precios/insumos'],
    ] : []),
    $d['users'] !== null ? ['Usuarios', $d['users'], 'users', '/seguridad/usuarios'] : null,
  ]);
  $rates = $d['rates'] ?? [];
  $seg = fn ($val, $cur) => 'rounded px-3 py-1 '.($cur === $val ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed');
  $dot = ['red' => 'bg-red-500', 'yellow' => 'bg-yellow-500', 'blue' => 'bg-sky-500'];
@endphp
<div class="space-y-4">
  <div>
    <h1 class="text-2xl font-semibold">Hola, {{ explode(' ', trim($user->name))[0] }}</h1>
    <p class="dimmed">{{ $d['company']['name'] ?? $company?->name }} · RIF {{ $company?->rif }}</p>
  </div>

  @if ($top)
    <div class="card">
      <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">{!! Ui::icon('bell', 18) !!}<b>Alertas</b>
          @foreach ($L as $lv => [$one, $many, $color])@if ($alerts['counts'][$lv] > 0){!! Ui::badge($alerts['counts'][$lv].' '.mb_strtolower($many), $color) !!}@endif @endforeach
        </div>
        @if (Ui::can('DSH_ALERTS'))<a href="{{ url('tablero/alertas') }}" wire:navigate class="text-sm text-ocre-700 hover:underline dark:text-ocre-400">{{ $total > count($top) ? 'Ver las '.$total : 'Ver todas' }}</a>@endif
      </div>
      <ul class="space-y-1.5">
        @foreach ($top as $a)
          <li class="flex items-start gap-3 text-sm">
            <span class="inline-flex w-32 shrink-0 items-center gap-1.5 text-xs"><span class="h-2 w-2 rounded-full {{ $dot[$L[$a['level']][2]] }}"></span>{{ $L[$a['level']][0] }}</span>
            <span><a href="{{ url($a['link']) }}" wire:navigate class="font-semibold text-ocre-700 hover:underline dark:text-ocre-400">{{ $a['title'] }}</a>@if ($a['project'])<span class="dimmed"> · {{ $a['project']['code'] }}</span>@endif @if ($a['message'])<span> — {{ $a['message'] }}</span>@endif</span>
          </li>
        @endforeach
      </ul>
    </div>
  @endif

  @if ($portfolio)
    @php $s = $portfolio['summary']; $active = ($s['byStatus']['IN_PROGRESS'] ?? 0) + ($s['byStatus']['SUSPENDED'] ?? 0); @endphp
    <div class="card">
      <div class="mb-3 flex items-center justify-between gap-2">
        <b>Cartera de obras</b>
        @if (Ui::can('DSH_INDICATORS', 'download'))
          @include('partials.download-menu', ['links' => ['PDF' => route('dashboard.export', ['format' => 'pdf']), 'Excel' => route('dashboard.export', ['format' => 'xlsx'])]])
        @endif
      </div>
      <div class="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach ([
          ['Obras en ejecución', $active, $s['projects'].' en total', null],
          ['Atrasadas', $s['behind'], 'más de '.$portfolio['behindPoints'].' puntos bajo lo programado', $s['behind'] > 0 ? ['alert-triangle', 'text-orange-600'] : null],
          ['Plazo vencido', $s['overdue'], 'sin cerrar', $s['overdue'] > 0 ? ['clock', 'text-red-600'] : null],
          ['Documentos en trámite', $s['pending'], 'enviados a aprobación', null],
        ] as [$l, $v, $h, $ic])
          <div class="rounded-md border border-zinc-200 p-3 dark:border-zinc-700">
            <div class="flex items-center justify-between text-xs font-semibold uppercase dimmed">{{ $l }}@if ($ic)<span class="{{ $ic[1] }}">{!! Ui::icon($ic[0], 16) !!}</span>@endif</div>
            <div class="text-2xl font-bold">{{ Ui::num($v, 0) }}</div>
            <div class="text-xs dimmed">{{ $h }}</div>
          </div>
        @endforeach
      </div>
      <div @class(['mb-4 grid gap-3', 'sm:grid-cols-2' => count($s['currencies']) > 1])>
        @foreach ($s['currencies'] as $cur => $m)
          <div class="rounded-md border border-zinc-200 p-3 dark:border-zinc-700">
            <div class="mb-1 flex justify-between text-sm"><b>Obras en {{ Ui::SYMBOL[$cur] }} ({{ $m['projects'] }})</b><span class="dimmed">sin IVA</span></div>
            <div class="grid grid-cols-2 gap-2 md:grid-cols-4">
              @foreach (['Contratado' => $m['contract'], 'Valuado' => $m['valued'], 'Por valuar' => $m['toValue'], 'Reconsideraciones' => $m['escalations']] as $l => $v)
                <div><div class="text-xs dimmed">{{ $l }}</div><div class="font-semibold">{{ Ui::money($v, $cur) }}</div></div>
              @endforeach
            </div>
            <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700" role="progressbar" aria-label="Avance financiero"><div class="h-full rounded-full bg-ocre-600" style="width: {{ min(100, (float) ($m['financialPct'] ?? 0)) }}%"></div></div>
            <p class="mt-1 text-xs dimmed">Avance financiero de la cartera: {{ $pct($m['financialPct']) }}</p>
          </div>
        @endforeach
      </div>
      <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
        <div class="flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700">
          @foreach (['active' => 'En ejecución', 'attention' => 'Requieren atención', 'all' => 'Todas'] as $v => $l)<button type="button" wire:click="$set('filter', '{{ $v }}')" class="{{ $seg($v, $filter) }}">{{ $l }}</button>@endforeach
        </div>
        <input type="search" class="input input-sm w-60" placeholder="Buscar obra…" aria-label="Buscar obra" wire:model.live.debounce.300ms="q">
      </div>
      <div class="overflow-x-auto"><table class="tbl min-w-[900px]">
        <thead><tr><th>Obra</th><th>Estado</th><th class="num">Contrato modificado</th><th class="num">Valuado</th><th class="w-48">Avance real / programado</th><th class="num">Desvío</th><th>Plazo</th><th>Última valuación</th><th class="num">En trámite</th></tr></thead>
        <tbody>
          @forelse ($rows as $r)
            @php $link = Ui::can('VAL_VALUATIONS', 'view') ? url('valuaciones/listado/'.$r['id']) : url('obras/presupuestos/'.$r['id']); @endphp
            <tr wire:key="pf-{{ $r['id'] }}">
              <td><a href="{{ $link }}" wire:navigate class="font-semibold text-ocre-700 hover:underline dark:text-ocre-400">{{ $r['code'] }}</a><div class="line-clamp-1 text-xs dimmed">{{ $r['name'] }}</div></td>
              <td>{!! \App\Support\Web\Options::statusBadge($r['status']) !!}@if ($r['closed'])<div class="text-xs dimmed">cerrada</div>@endif</td>
              <td class="num">{{ Ui::money($r['contract'], $r['currency_code']) }}</td>
              <td class="num">{{ Ui::money($r['valued'], $r['currency_code']) }}</td>
              <td title="Real {{ $pct($r['actualPct']) }} · programado {{ $pct($r['programmedPct']) }} (sobre el presupuesto original)">
                <div class="relative h-2 rounded-full bg-zinc-200 dark:bg-zinc-700">
                  <div class="h-full rounded-full {{ $r['behind'] ? 'bg-orange-500' : 'bg-teal-500' }}" style="width: {{ min(100, (float) ($r['actualPct'] ?? 0)) }}%"></div>
                  @if ($r['programmedPct'] !== null)<div class="absolute -top-1 h-4 w-0.5 bg-zinc-800 dark:bg-zinc-100" style="left: calc({{ min(100, (float) $r['programmedPct']) }}% - 1px)"></div>@endif
                </div>
                <div class="mt-1 text-xs dimmed">{{ $pct($r['actualPct']) }}{{ $r['programmedPct'] !== null ? ' de '.$pct($r['programmedPct']) : '' }}</div>
              </td>
              <td @class(['num', 'font-semibold text-orange-700' => $r['behind']])>{{ $r['deviation'] === null ? '—' : ((float) $r['deviation'] > 0 ? '+' : '').Ui::num($r['deviation'], 1) }}</td>
              <td @class(['whitespace-nowrap', 'font-semibold text-red-700' => $r['overdue']])>{{ $r['end_date'] ? Ui::date($r['end_date']).($r['overdue'] ? ' · vencido' : '') : '—' }}</td>
              <td>{{ $r['lastValuation'] ? Ui::date($r['lastValuation']) : '—' }}</td>
              <td class="num">{{ $r['pending'] ?: '' }}</td>
            </tr>
          @empty
            <x-empty :cols="9" text="No hay obras con este filtro." />
          @endforelse
        </tbody>
      </table></div>
      <p class="mt-2 text-xs dimmed">Montos sin IVA en la moneda de cada obra. La raya marca lo programado a hoy según la curva S del cronograma; el desvío es real menos programado, en puntos.</p>
    </div>
  @endif

  <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    @foreach (['BCV', 'PARALLEL'] as $t)
      @php $r = $rates[$t] ?? null; @endphp
      <div class="card">
        <div class="flex items-center justify-between"><b>Tasa {{ Ui::RATE_LABEL[$t] }}</b>@if ($r){!! Ui::badge($r['source'], $t === 'BCV' ? 'ocre' : 'gray') !!}@endif</div>
        <div class="mt-1 text-3xl font-bold">{{ $r ? 'Bs. '.Ui::num($r['rate'], 4) : '—' }}</div>
        <div class="text-sm dimmed">{{ $r ? 'por 1 US$ · fecha valor '.Ui::date($r['date']) : 'Sin tasa registrada' }}</div>
      </div>
    @endforeach
    <div class="card" x-data="{ amount: 100, dir: 'USD', type: 'BCV', rates: @js(['BCV' => isset($rates['BCV']['rate']) ? (float) $rates['BCV']['rate'] : null, 'PARALLEL' => isset($rates['PARALLEL']['rate']) ? (float) $rates['PARALLEL']['rate'] : null]),
        get result() { const r = this.rates[this.type]; if (!r) return null; const n = Number(this.amount) || 0; return this.dir === 'USD' ? n * r : n / r; },
        fmt(v) { return v.toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); } }">
      <b class="mb-1.5 block">Conversor</b>
      <div class="mb-2 flex flex-wrap gap-2 text-xs">
        <div class="flex rounded-md bg-zinc-100 p-0.5 dark:bg-zinc-700">
          <template x-for="o in [['USD', 'US$ → Bs.'], ['VES', 'Bs. → US$']]"><button type="button" class="rounded px-3 py-1" :class="dir === o[0] ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed'" @click="dir = o[0]" x-text="o[1]"></button></template>
        </div>
        <div class="flex rounded-md bg-zinc-100 p-0.5 dark:bg-zinc-700">
          <template x-for="o in [['BCV', 'BCV'], ['PARALLEL', 'Paralela']]"><button type="button" class="rounded px-3 py-1" :class="type === o[0] ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed'" @click="type = o[0]" x-text="o[1]"></button></template>
        </div>
      </div>
      <input type="number" step="any" min="0" class="input num" aria-label="Monto" x-model="amount">
      <div class="mt-1.5 text-2xl font-bold" x-text="result === null ? 'Sin tasa' : (dir === 'USD' ? 'Bs. ' : 'US$ ') + fmt(result)"></div>
    </div>
  </div>

  @if ($stats)
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
      @foreach ($stats as [$l, $v, $ic, $to])
        <a href="{{ url($to) }}" wire:navigate class="card flex items-start justify-between hover:border-ocre-300">
          <div><div class="text-xs font-semibold uppercase dimmed">{{ $l }}</div><div class="text-2xl font-bold">{{ Ui::num($v, 0) }}</div></div>
          <span class="grid h-8 w-8 place-items-center rounded-md bg-ocre-50 text-ocre-700 dark:bg-ocre-900/40">{!! Ui::icon($ic, 18) !!}</span>
        </a>
      @endforeach
    </div>
  @endif

  @if ($upcoming->isNotEmpty())
    <div class="card">
      <b class="mb-2 block">Próximos módulos</b>
      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($upcoming as $m)
          <div class="flex items-start gap-3"><span class="grid h-8 w-8 shrink-0 place-items-center rounded-md bg-zinc-100 dimmed dark:bg-zinc-700">{!! Ui::icon($m->icon, 18) !!}</span>
            <div><div class="text-sm font-medium">{{ $m->name }}</div><div class="text-xs dimmed">{{ $m->offline_message }}</div></div></div>
        @endforeach
      </div>
    </div>
  @endif
</div>
