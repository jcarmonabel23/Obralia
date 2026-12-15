{{--
  Líneas acumuladas (curva S). Variables: $labels, $longs, $series = [['name', 'values' => [float|null], 'color']], $fmt, $max, $height.
  Con varias series lleva leyenda; con una, el valor final junto a la línea.
--}}
@php
  $W = 640; $H = $height ?? 260; $P = ['t' => 12, 'r' => 60, 'b' => 26, 'l' => 64];
  $all = collect($series)->flatMap(fn ($s) => array_filter($s['values'], fn ($v) => $v !== null));
  $ticks = \App\Support\Web\Charts::niceTicks($max ?? max(0, $all->max() ?? 0)); $top = end($ticks) ?: 1;
  $n = count($labels); $plotW = $W - $P['l'] - $P['r']; $step = $n > 1 ? $plotW / ($n - 1) : 0;
  $x = fn ($i) => $P['l'] + ($n > 1 ? $step * $i : $plotW / 2);
  $y = fn ($v) => $P['t'] + ($H - $P['t'] - $P['b']) * (1 - $v / $top);
  $every = max(1, (int) ceil($n / 12));
  $last = fn ($s) => collect($s['values'])->filter(fn ($v) => $v !== null)->keys()->last();
  $tips = array_map(fn ($i) => ['title' => $longs[$i] ?? $labels[$i],
    'lines' => collect($series)->filter(fn ($s) => $s['values'][$i] !== null)->map(fn ($s) => [$s['name'], $fmt($s['values'][$i]), $s['color']])->values()->all()], range(0, max(0, $n - 1)));
  $cy = collect($series)->mapWithKeys(fn ($s, $k) => [$k => array_map(fn ($v) => $v === null ? null : round($y($v), 2), $s['values'])])->all();
@endphp
<div>
  @if (count($series) > 1)
    <div class="mb-1 flex flex-wrap gap-4 text-xs">
      @foreach ($series as $s)<span class="flex items-center gap-1.5"><span class="inline-block h-0.5 w-4 rounded" style="background: {{ $s['color'] }}"></span>{{ $s['name'] }}</span>@endforeach
    </div>
  @endif
  <div class="relative" x-data="{ i: null, px: 0, tips: @js($tips), cy: @js($cy) }" @mouseleave="i = null">
    <svg viewBox="0 0 {{ $W }} {{ $H }}" class="block h-auto w-full" role="img" aria-label="{{ collect($series)->pluck('name')->implode(', ') }}">
      @foreach ($ticks as $t)
        <line x1="{{ $P['l'] }}" x2="{{ $W - $P['r'] }}" y1="{{ $y($t) }}" y2="{{ $y($t) }}" stroke="var(--viz-grid)" stroke-width="1" />
        <text x="{{ $P['l'] - 8 }}" y="{{ $y($t) }}" dy="0.32em" text-anchor="end" font-size="11" class="fill-zinc-500 dark:fill-zinc-400">{{ $fmt($t) }}</text>
      @endforeach
      <template x-if="i !== null"><line :x1="{{ $P['l'] }} + {{ $step }} * i" :x2="{{ $P['l'] }} + {{ $step }} * i" y1="{{ $P['t'] }}" y2="{{ $y(0) }}" class="stroke-zinc-400" stroke-width="1" /></template>
      @foreach ($series as $k => $s)
        @php $pts = collect($s['values'])->map(fn ($v, $i) => $v === null ? null : round($x($i), 2).','.round($y($v), 2))->filter()->implode(' '); $li = $last($s); @endphp
        <polyline points="{{ $pts }}" fill="none" stroke="{{ $s['color'] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" />
        @if ($li !== null)<circle cx="{{ $x($li) }}" cy="{{ $y($s['values'][$li]) }}" r="4" fill="{{ $s['color'] }}" class="stroke-white dark:stroke-zinc-800" stroke-width="2" />@endif
        <template x-if="i !== null && cy[{{ $k }}][i] !== null"><circle :cx="{{ $P['l'] }} + {{ $step }} * i" :cy="cy[{{ $k }}][i]" r="4" fill="{{ $s['color'] }}" class="stroke-white dark:stroke-zinc-800" stroke-width="2" /></template>
      @endforeach
      @if (count($series) === 1 && ($li = $last($series[0])) !== null)
        <text x="{{ $x($li) + 8 }}" y="{{ $y($series[0]['values'][$li]) }}" dy="0.32em" font-size="11" class="fill-zinc-700 dark:fill-zinc-200">{{ $fmt($series[0]['values'][$li]) }}</text>
      @endif
      @foreach ($labels as $i => $l)
        <rect x="{{ $x($i) - max($step, 1) / 2 }}" y="{{ $P['t'] }}" width="{{ max($step, 1) }}" height="{{ $H - $P['t'] - $P['b'] }}" fill="transparent" @mouseenter="i = {{ $i }}; px = {{ round($x($i) / $W * 100, 2) }}" />
        @if ($i % $every === 0)<text x="{{ $x($i) }}" y="{{ $H - 8 }}" text-anchor="middle" font-size="11" class="fill-zinc-500 dark:fill-zinc-400">{{ $l }}</text>@endif
      @endforeach
    </svg>
    @include('partials.charts.tooltip')
  </div>
</div>
