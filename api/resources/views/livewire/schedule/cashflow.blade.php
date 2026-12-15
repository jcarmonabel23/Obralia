@php
  use App\Support\Web\Charts;
  $cur = $p['currency_code']; $b = $c['baseline'] ?? null; $a = $c['actual'] ?? null;
  $labels = array_map(fn ($x) => Charts::periodLabel($x['key'], $unit), $c['periods']);
  $longs = array_map(fn ($x) => Charts::periodLabel($x['key'], $unit, true), $c['periods']);
  $series = [['name' => 'Programado', 'values' => array_map(fn ($x) => (float) $x['cumulativePct'], $c['periods']), 'color' => 'var(--viz-2)']];
  if ($b) $series[] = ['name' => 'Línea base: '.$b['name'], 'values' => array_map(fn ($x) => (float) $x['baseCumulativePct'], $c['periods']), 'color' => 'var(--viz-1)'];
  if ($a) $series[] = ['name' => 'Valuado (real)', 'values' => array_map(fn ($x) => isset($x['actualCumulativePct']) ? (float) $x['actualCumulativePct'] : null, $c['periods']), 'color' => 'var(--viz-3)'];
  $actions = Ui::can('SCH_CASHFLOW', 'download') ? view('partials.download-menu', ['links' => [
    'PDF' => route('schedule.export', ['id' => $p['id'], 'what' => 'cashflow', 'format' => 'pdf', 'unit' => $unit]),
    'Excel (por partida)' => route('schedule.export', ['id' => $p['id'], 'what' => 'cashflow', 'format' => 'xlsx', 'unit' => $unit]),
  ]])->render() : null;
  $seg = fn ($prop, $v, $cur) => 'rounded px-3 py-1 '.($cur === $v ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed');
@endphp
<div>
  @include('partials.schedule-header', ['s' => $c['summary'], 'current' => 'SCH_CASHFLOW'])
  @if ($c['summary']['tasks'] === 0)
    <div class="card py-10 text-center dimmed">El presupuesto no tiene partidas.</div>
  @else
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <div class="flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700">
        @foreach (['MONTH' => 'Por mes', 'WEEK' => 'Por semana'] as $v => $l)<button type="button" wire:click="$set('unit', '{{ $v }}')" class="{{ $seg('unit', $v, $unit) }}">{{ $l }}</button>@endforeach
      </div>
      <span class="text-sm dimmed">Total sin IVA: <b>{{ Ui::money($c['total'], $cur) }}</b>{{ $b && $b['currency'] !== $cur ? ' · la línea base está en '.Ui::SYMBOL[$b['currency']] : '' }}</span>
      <span wire:loading class="text-xs dimmed">Cargando…</span>
    </div>
    <div class="mb-4 grid gap-4 lg:grid-cols-2">
      <div class="card">
        <h3 class="mb-1 text-sm font-semibold">Curva S: avance financiero acumulado</h3>
        @include('partials.charts.lines', ['labels' => $labels, 'longs' => $longs, 'series' => $series, 'fmt' => fn ($v) => Ui::num($v, fmod($v, 1) ? 1 : 0).' %', 'max' => 100])
      </div>
      <div class="card">
        <h3 class="mb-1 text-sm font-semibold">Desembolso por {{ $unit === 'MONTH' ? 'mes' : 'semana' }} ({{ Ui::SYMBOL[$cur] }})</h3>
        @include('partials.charts.columns', ['labels' => $labels, 'longs' => $longs, 'values' => array_map(fn ($x) => (float) $x['amount'], $c['periods']), 'name' => 'Desembolso',
          'color' => 'var(--viz-2)', 'height' => 260, 'fmt' => fn ($v) => Ui::money($v, $cur), 'axisFmt' => fn ($v) => Charts::compact($v),
          'detail' => fn ($i) => [['% del total', Ui::num($c['periods'][$i]['pct'], 2).' %'], ['Acumulado', Ui::money($c['periods'][$i]['cumulative'], $cur)]]])
      </div>
    </div>

    <div class="mb-2 inline-flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700">
      @foreach (['periods' => 'Por período', 'items' => 'Por partida'] as $v => $l)<button type="button" wire:click="$set('view', '{{ $v }}')" class="{{ $seg('view', $v, $view) }}">{{ $l }}</button>@endforeach
    </div>
    <div class="card overflow-hidden p-0"><div class="overflow-x-auto">
      @if ($view === 'periods')
        <table class="tbl min-w-[640px]">
          <thead><tr>
            <th>{{ $unit === 'MONTH' ? 'Mes' : 'Semana' }}</th><th class="num">Desembolso</th><th class="num">%</th><th class="num">Acumulado</th><th class="num">% acumulado</th>
            @if ($b)<th class="num">% línea base</th><th class="num">Diferencia</th>@endif
            @if ($a)<th class="num">Valuado acumulado</th><th class="num">% valuado</th>@endif
          </tr></thead>
          <tbody>
            @foreach ($c['periods'] as $i => $x)
              @php $diff = $b ? (float) $x['cumulativePct'] - (float) $x['baseCumulativePct'] : 0; @endphp
              <tr>
                <td>{{ $longs[$i] }}</td><td class="num">{{ Ui::num($x['amount'], 2) }}</td><td class="num">{{ Ui::num($x['pct'], 2) }}</td>
                <td class="num">{{ Ui::num($x['cumulative'], 2) }}</td><td class="num">{{ Ui::num($x['cumulativePct'], 2) }} %</td>
                @if ($b)<td class="num">{{ Ui::num($x['baseCumulativePct'], 2) }} %</td><td class="num">{{ $diff > 0 ? '+' : '' }}{{ Ui::num($diff, 2) }}</td>@endif
                @if ($a)<td class="num">{{ isset($x['actualCumulative']) ? Ui::num($x['actualCumulative'], 2) : '' }}</td><td class="num">{{ isset($x['actualCumulativePct']) ? Ui::num($x['actualCumulativePct'], 2).' %' : '' }}</td>@endif
              </tr>
            @endforeach
          </tbody>
        </table>
      @else
        <table class="tbl text-xs" style="min-width: {{ 400 + count($c['periods']) * 110 }}px">
          <thead><tr><th class="w-12">Nº</th><th class="min-w-[240px]">Partida</th><th class="num">Total</th>@foreach ($labels as $l)<th class="num">{{ $l }}</th>@endforeach</tr></thead>
          <tbody>
            @foreach ($c['rows'] as $r)
              <tr @class(['font-semibold' => $r['row_type'] === 'CHAPTER'])>
                <td class="mono">{{ $r['number'] }}</td><td>{{ mb_substr($r['description'], 0, 90) }}</td><td class="num">{{ Ui::num($r['total'], 2) }}</td>
                @foreach ($c['periods'] as $x)<td class="num">{{ ! empty($r['amounts'][$x['key']]) ? Ui::num($r['amounts'][$x['key']], 2) : '' }}</td>@endforeach
              </tr>
            @endforeach
          </tbody>
        </table>
      @endif
    </div></div>
    <p class="mt-2 text-xs dimmed">Montos sin IVA en {{ Ui::SYMBOL[$cur] }}, repartidos por igual entre los días laborables de cada partida.{{ $a ? ' Valuado (real): lo aprobado en valuaciones, '.Ui::num($a['pct'], 2).' % del contrato, en el período donde termina cada una.' : ' El avance real aparece al aprobar valuaciones.' }}</p>
  @endif
</div>
