{{--
  Columnas de una sola serie. Variables: $labels (cortas), $longs (títulos), $values, $name, $fmt (valor), $axisFmt (eje),
  $color (var CSS), $height, $detail (fn (int $i) => [[nombre, valor], ...]).
--}}
@php
  $W = 640; $H = $height ?? 220; $P = ['t' => 12, 'r' => 16, 'b' => 26, 'l' => 64];
  $axisFmt ??= $fmt; $color ??= 'var(--viz-1)'; $detail ??= fn ($i) => [];
  $ticks = \App\Support\Web\Charts::niceTicks(max([0, ...$values])); $top = end($ticks) ?: 1;
  $n = max(1, count($values)); $plotW = $W - $P['l'] - $P['r']; $band = $plotW / $n; $barW = max(2, min(24, $band - 2));
  $y = fn ($v) => $P['t'] + ($H - $P['t'] - $P['b']) * (1 - $v / $top);
  $x = fn ($i) => $P['l'] + $band * ($i + 0.5);
  $every = max(1, (int) ceil(count($labels) / 12));
  $tips = array_map(fn ($i) => ['title' => $longs[$i] ?? $labels[$i], 'lines' => array_merge([[$name, $fmt($values[$i]), $color]], $detail($i))], array_keys($values));
@endphp
<div class="relative" x-data="{ i: null, px: 0, tips: @js($tips) }" @mouseleave="i = null">
  <svg viewBox="0 0 {{ $W }} {{ $H }}" class="block h-auto w-full" role="img" aria-label="{{ $name }}">
    @foreach ($ticks as $t)
      <line x1="{{ $P['l'] }}" x2="{{ $W - $P['r'] }}" y1="{{ $y($t) }}" y2="{{ $y($t) }}" stroke="var(--viz-grid)" stroke-width="1" />
      <text x="{{ $P['l'] - 8 }}" y="{{ $y($t) }}" dy="0.32em" text-anchor="end" font-size="11" class="fill-zinc-500 dark:fill-zinc-400">{{ $axisFmt($t) }}</text>
    @endforeach
    @foreach ($values as $i => $v)
      @php $h = max(0, $y(0) - $y($v)); $r = min(4, $h, $barW / 2); $x0 = $x($i) - $barW / 2; $yb = $y(0); @endphp
      @if ($h > 0)
        <path d="M{{ $x0 }},{{ $yb }} V{{ $yb - $h + $r }} Q{{ $x0 }},{{ $yb - $h }} {{ $x0 + $r }},{{ $yb - $h }} H{{ $x0 + $barW - $r }} Q{{ $x0 + $barW }},{{ $yb - $h }} {{ $x0 + $barW }},{{ $yb - $h + $r }} V{{ $yb }} Z"
              fill="{{ $color }}" :opacity="i === null || i === {{ $i }} ? 1 : 0.55" />
      @endif
      <rect x="{{ $x($i) - $band / 2 }}" y="{{ $P['t'] }}" width="{{ $band }}" height="{{ $H - $P['t'] - $P['b'] }}" fill="transparent" @mouseenter="i = {{ $i }}; px = {{ round($x($i) / $W * 100, 2) }}" />
    @endforeach
    @foreach ($labels as $i => $l)
      @if ($i % $every === 0)<text x="{{ $x($i) }}" y="{{ $H - 8 }}" text-anchor="middle" font-size="11" class="fill-zinc-500 dark:fill-zinc-400">{{ $l }}</text>@endif
    @endforeach
  </svg>
  @include('partials.charts.tooltip')
</div>
