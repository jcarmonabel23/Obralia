@extends('exports.layout')
@php
  $e = $d['escalation']; $s = $d['summary'];
  $n = fn ($x, $dec = 2) => $x === null ? '' : number_format((float) $x, $dec, ',', '.');
  $date = fn ($x) => $x ? implode('/', array_reverse(explode('-', $x))) : '';
  $month = fn ($x) => \App\Services\Valuations\EscalationService::monthName($x);
  $val = $e['valuation'];
@endphp
@section('content')
@include('exports.header')
<p><b>{{ $e['name'] }}</b> · {{ $e['methodLabel'] }} · {{ $val['name'] }} (del {{ $date($val['period_start']) }} al {{ $date($val['period_end']) }}) · montos sin IVA en {{ $symbol }}@if($e['status'] !== 'APPROVED') · <b style="color:#b45309">{{ $e['status'] === 'SUBMITTED' ? 'pendiente de aprobación' : 'borrador' }}</b>@endif</p>
@if($e['method'] === 'POLYNOMIAL')
<p>Índices base de {{ $month($e['base_month']) }} (mes del presupuesto) y de ejecución de {{ $month($e['current_month']) }}. Variación = monto × coeficiente × (I1 ÷ I0 - 1).</p>
<table class="grid">
  <thead><tr><th>Código</th><th>Familia</th><th class="r">Coeficiente</th><th class="r">Monto valuado</th><th class="r">Índice base (I0)</th><th class="r">Índice actual (I1)</th><th class="r">I1 ÷ I0</th><th class="r">Variación</th></tr></thead>
  <tbody>
  @foreach($d['families'] as $f)
    <tr><td>{{ $f['code'] }}</td><td>{{ $f['description'] }}</td><td class="r">{{ $n($f['coefficient'], 4) }}</td><td class="r">{{ $n($f['amount']) }}</td>
      <td class="r">{{ $n($f['base_value'], 2) }}</td><td class="r">{{ $n($f['current_value'], 2) }}</td>
      <td class="r">{{ $f['base_value'] && (float) $f['base_value'] ? $n((float) $f['current_value'] / (float) $f['base_value'], 4) : '' }}</td><td class="r">{{ $n($f['variation']) }}</td></tr>
  @endforeach
    <tr class="b"><td colspan="2">Total</td><td class="r">{{ $n(collect($d['families'])->sum(fn ($f) => (float) $f['coefficient']), 4) }}</td><td class="r">{{ $n($s['valued']) }}</td><td colspan="3"></td><td class="r">{{ $n($s['gross']) }}</td></tr>
  </tbody>
</table>
@else
@if($e['method'] === 'EXCHANGE')
<p>Tasa del presupuesto: Bs. {{ $n($e['base_rate'], 4) }} por US$ · tasa de ejecución: Bs. {{ $n($e['current_rate'], 4) }} por US$. Cada partida se recalcula con la tasa de ejecución.</p>
@else
<table class="grid">
  <thead><tr><th>Código</th><th>Insumo</th><th>Und.</th><th>Moneda</th><th class="r">Cantidad usada</th><th class="r">Precio base</th><th class="r">Precio nuevo</th><th class="r">Variación %</th></tr></thead>
  <tbody>
  @foreach(collect($d['inputs'])->filter(fn ($i) => (float) $i['current_value'] != (float) $i['base_value']) as $i)
    <tr><td>{{ $i['code'] }}</td><td>{{ \Illuminate\Support\Str::limit($i['description'], 80) }}</td><td>{{ $i['unit_code'] }}</td><td>{{ $i['currency_code'] }}</td>
      <td class="r">{{ $n($i['quantity']) }}</td><td class="r">{{ $n($i['base_value'], 4) }}</td><td class="r">{{ $n($i['current_value'], 4) }}</td>
      <td class="r">{{ (float) $i['base_value'] ? $n(((float) $i['current_value'] / (float) $i['base_value'] - 1) * 100) : '' }}</td></tr>
  @endforeach
  </tbody>
</table>
<p style="margin-top:6px">Solo se listan los insumos cuyo precio cambió. Cada partida se recalcula con los precios nuevos.</p>
@endif
<table class="grid">
  <thead><tr><th>Nº</th><th>Partida</th><th>Und.</th><th class="r">Cantidad valuada</th><th class="r">Precio contrato</th><th class="r">Precio reconsiderado</th><th class="r">Monto valuado</th><th class="r">Variación</th></tr></thead>
  <tbody>
  @foreach($d['items'] as $r)
    <tr><td>{{ $r['code'] }}</td><td>{{ \Illuminate\Support\Str::limit($r['description'], 90) }}</td><td>{{ $r['unit_code'] }}</td><td class="r">{{ $n($r['quantity']) }}</td>
      <td class="r">{{ $n($r['base_value']) }}</td><td class="r">{{ $n($r['current_value']) }}</td><td class="r">{{ $n($r['amount']) }}</td><td class="r">{{ $n($r['variation']) }}</td></tr>
  @endforeach
    <tr class="b"><td colspan="6">Total</td><td class="r">{{ $n($s['valued']) }}</td><td class="r">{{ $n($s['gross']) }}</td></tr>
  </tbody>
</table>
@endif
@foreach($d['checks'] as $c)
<p style="color:{{ $c['level'] === 'error' ? '#b91c1c' : '#b45309' }}">{{ $c['message'] }}@if($c['items']) {{ implode('; ', $c['items']) }}@endif</p>
@endforeach
<table class="grid" style="width:55%; margin-top:10px">
  <tbody>
    <tr><td>Monto valuado</td><td class="r">{{ $n($s['valued']) }}</td></tr>
    <tr><td>Variación de precios sobre lo valuado</td><td class="r">{{ $n($s['gross']) }}</td></tr>
    <tr><td>Menos: parte cubierta por el anticipo ({{ $n($s['advancePct']) }} % amortizado en la valuación)</td><td class="r">{{ $n(-1 * (float) $s['advanceShare']) }}</td></tr>
    <tr class="b"><td>Reconsideración a reconocer ({{ (float) $s['variationPct'] > 0 ? '+' : '' }}{{ $n($s['variationPct']) }} % de lo valuado)</td><td class="r">{{ $n($s['variation']) }}</td></tr>
  </tbody>
</table>
@if($e['notes'])<p><b>Notas:</b> {{ $e['notes'] }}</p>@endif
@include('exports.signatures')
@endsection
