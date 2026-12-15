@php
  use App\Support\Web\Charts;
  $T = \App\Livewire\Schedule\Resources::TYPES;
  $labels = array_map(fn ($x) => Charts::periodLabel($x['key'], $unit), $r['periods']);
  $longs = array_map(fn ($x) => Charts::periodLabel($x['key'], $unit, true), $r['periods']);
  $daysLabel = $type === 'LABOR' ? 'Días-hombre' : 'Días-equipo';
  $actions = Ui::can('SCH_RESOURCES', 'download') ? view('partials.download-menu', ['links' => [
    'PDF' => route('schedule.export', ['id' => $p['id'], 'what' => 'resources', 'format' => 'pdf', 'unit' => $unit]),
    'Excel' => route('schedule.export', ['id' => $p['id'], 'what' => 'resources', 'format' => 'xlsx', 'unit' => $unit]),
  ]])->render() : null;
  $seg = fn ($v, $cur) => 'rounded px-3 py-1 '.($cur === $v ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed');
@endphp
<div>
  @include('partials.schedule-header', ['s' => $r['summary'], 'current' => 'SCH_RESOURCES'])
  @if ($r['summary']['tasks'] === 0)
    <div class="card py-10 text-center dimmed">El presupuesto no tiene partidas.</div>
  @else
    <div class="mb-3 flex flex-wrap items-center gap-3">
      <div class="flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700">
        @foreach ($T as $v => $l)<button type="button" wire:click="$set('type', '{{ $v }}')" class="{{ $seg($v, $type) }}">{{ $l }}</button>@endforeach
      </div>
      <div class="flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700">
        @foreach (['WEEK' => 'Por semana', 'MONTH' => 'Por mes'] as $v => $l)<button type="button" wire:click="$set('unit', '{{ $v }}')" class="{{ $seg($v, $unit) }}">{{ $l }}</button>@endforeach
      </div>
      <span wire:loading class="text-xs dimmed">Cargando…</span>
    </div>
    <div class="card mb-4">
      <div class="mb-1 flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-sm font-semibold">{{ $chosen ? $chosen['code'].' · '.$chosen['description'] : $T[$type].': total en obra' }}</h3>
        <div class="flex items-center gap-4 text-sm dimmed">
          <span>Máximo simultáneo: <b>{{ Ui::num($h['peak'], 1) }}</b></span>
          <span>{{ $daysLabel }}: <b>{{ Ui::num($h['days'], 1) }}</b></span>
          @if ($chosen)<button type="button" class="btn btn-subtle btn-sm" wire:click="$set('pick', null)">Ver el total</button>@endif
        </div>
      </div>
      @if ((float) $h['days'] === 0.0)
        <p class="py-6 text-center dimmed">La obra no usa {{ mb_strtolower($T[$type]) }}.</p>
      @else
        @include('partials.charts.columns', ['labels' => $labels, 'longs' => $longs, 'values' => array_map(fn ($v) => (float) $v['peak'], $h['values']), 'name' => 'Máximo simultáneo',
          'height' => 240, 'fmt' => fn ($v) => Ui::num($v, 1),
          'detail' => fn ($i) => [[$daysLabel, Ui::num($h['values'][$i]['days'], 1)], ['Días laborables', (string) $r['periods'][$i]['workDays']]]])
      @endif
    </div>
    <div class="card overflow-hidden p-0"><div class="overflow-x-auto">
      <table class="tbl min-w-[560px]">
        <thead><tr><th class="w-32">Código</th><th>{{ $T[$type] }}</th><th class="num w-36">{{ $daysLabel }}</th><th class="num w-36">Máximo simultáneo</th></tr></thead>
        <tbody>
          @forelse ($rows as $x)
            <tr wire:key="rs-{{ $x['id'] }}" @class(['clickable', 'bg-ocre-50 dark:bg-zinc-700/60' => $x['id'] === $pick]) wire:click="$set('pick', '{{ $x['id'] }}')">
              <td class="mono">{{ $x['code'] }}</td><td>{{ $x['description'] }}</td><td class="num">{{ Ui::num($x['days'], 2) }}</td><td class="num">{{ Ui::num($x['peak'], 2) }}</td>
            </tr>
          @empty
            <x-empty :cols="4" :text="'Sin '.mb_strtolower($T[$type]).' en los análisis.'" />
          @endforelse
        </tbody>
      </table>
    </div></div>
    <p class="mt-2 text-xs dimmed">Haga clic en un recurso para ver su histograma. Máximo simultáneo: los que coinciden en un mismo día del período. Los días suman lo mismo que la explosión de insumos del presupuesto.</p>
  @endif
</div>
