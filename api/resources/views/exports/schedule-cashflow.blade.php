@extends('exports.layout')
@php
  $s = $d['summary'];
  $n = fn ($v, $dec = 2) => $v === null ? '' : number_format((float) $v, $dec, ',', '.');
  $date = fn ($v) => $v ? implode('/', array_reverse(explode('-', $v))) : '—';
  $b = $d['baseline'];
@endphp
@section('content')
@include('exports.header')
<p>Inicio {{ $date($s['start']) }} · fin {{ $date($s['finish']) }} · montos sin IVA en {{ $symbol }}, repartidos por igual entre los días laborables de cada partida.</p>
<table class="grid">
  <thead><tr>
    <th>{{ $unitName }}</th><th class="r">Desembolso</th><th class="r">%</th><th class="r">Acumulado</th><th class="r">% acumulado</th>
    @if($b)<th class="r">Acumulado línea base</th><th class="r">% línea base</th><th class="r">Diferencia %</th>@endif
    @if($d['actual'])<th class="r">Valuado acumulado</th><th class="r">% valuado</th>@endif
  </tr></thead>
  <tbody>
  @foreach($d['periods'] as $x)
  <tr><td>{{ $labels[$x['key']] }}</td><td class="r">{{ $n($x['amount']) }}</td><td class="r">{{ $n($x['pct']) }}</td><td class="r">{{ $n($x['cumulative']) }}</td><td class="r">{{ $n($x['cumulativePct']) }}</td>
    @if($b)<td class="r">{{ $n($x['baseCumulative']) }}</td><td class="r">{{ $n($x['baseCumulativePct']) }}</td><td class="r">{{ $n((float) $x['cumulativePct'] - (float) $x['baseCumulativePct']) }}</td>@endif
    @if($d['actual'])<td class="r">{{ isset($x['actualCumulative']) ? $n($x['actualCumulative']) : '' }}</td><td class="r">{{ isset($x['actualCumulativePct']) ? $n($x['actualCumulativePct']) : '' }}</td>@endif
  </tr>
  @endforeach
  <tr class="b"><td>Total</td><td class="r">{{ $n($d['total']) }}</td><td class="r">100,00</td><td></td><td></td>@if($b)<td class="r">{{ $n($b['total']) }}</td><td></td><td></td>@endif @if($d['actual'])<td class="r">{{ $n($d['actual']['total']) }}</td><td class="r">{{ $n($d['actual']['pct']) }}</td>@endif</tr>
  </tbody>
</table>
@if($b)<p class="muted">Línea base «{{ $b['name'] }}», en {{ $b['currency'] === 'USD' ? 'US$' : 'Bs.' }}.</p>@endif
@include('exports.signatures')
@endsection
