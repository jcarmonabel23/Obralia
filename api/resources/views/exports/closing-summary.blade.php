@php
  $s = $d['summary'];
  $n = fn ($x, $dec = 2) => $x === null ? '' : number_format((float) $x, $dec, ',', '.');
  $bal = (float) $s['balance'];
@endphp
<table class="grid" style="width:60%; margin-top:10px">
  <tbody>
    <tr><td>Contrato original</td><td class="r">{{ $n($s['original']) }}</td></tr>
    <tr><td>Aumentos</td><td class="r">{{ $n($s['increases']) }}</td></tr>
    <tr><td>Disminuciones</td><td class="r">{{ $n($s['decreases']) }}</td></tr>
    <tr><td>Obras extras</td><td class="r">{{ $n($s['extras']) }}</td></tr>
    <tr class="b"><td>Contrato modificado</td><td class="r">{{ $n($s['contract']) }}</td></tr>
    <tr><td>Valuado ({{ $s['valuations'] }} valuación(es), {{ $n($s['executionPct']) }} % del contrato)</td><td class="r">{{ $n($s['valued']) }}</td></tr>
    <tr><td>Obra no ejecutada</td><td class="r">{{ $n($s['unexecuted']) }}</td></tr>
    <tr><td>Reconsideraciones de precios aprobadas</td><td class="r">{{ $n($s['escalations']) }}</td></tr>
    <tr class="b"><td>Total reconocido (valuado + reconsideraciones)</td><td class="r">{{ $n($s['recognized']) }}</td></tr>
    <tr><td>Anticipo recibido</td><td class="r">{{ $n($s['advanceReceived']) }}</td></tr>
    <tr><td>Anticipo amortizado</td><td class="r">{{ $n($s['advanceAmortized']) }}</td></tr>
    <tr><td>Anticipo por amortizar</td><td class="r">{{ $n($s['advancePending']) }}</td></tr>
    @foreach($s['retentions'] as $r)
      <tr><td>{{ $r['name'] }} (acumulada)</td><td class="r">{{ $n($r['amount']) }}</td></tr>
    @endforeach
    <tr class="b"><td>Saldo de la liquidación ({{ $bal > 0 ? 'a favor del contratista' : ($bal < 0 ? 'a favor del propietario' : 'sin saldo') }}): reconsideraciones - anticipo por amortizar</td><td class="r">{{ $n($s['balance']) }}</td></tr>
  </tbody>
</table>
@if($d['equivalent'])
<p class="muted">Equivalente con la tasa de Bs. {{ $n($d['equivalent']['rate'], 4) }} por US$ del {{ implode('/', array_reverse(explode('-', $d['equivalent']['date']))) }}: contrato {{ $n($d['equivalent']['contract']) }}, valuado {{ $n($d['equivalent']['valued']) }}, saldo {{ $n($d['equivalent']['balance']) }} {{ $d['equivalent']['currency'] === 'VES' ? 'Bs.' : 'US$' }}@if($d['equivalent']['estimated']) (estimado: la tasa se congela al aprobar)@endif</p>
@endif
