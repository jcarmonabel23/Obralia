@extends('exports.layout')
@php
  $v = $d['valuation']; $s = $d['summary']; $a = $s['advance']; $e = $d['equivalent'];
  $n = fn ($x) => $x === null ? '' : number_format((float) $x, 2, ',', '.');
  $other = $e ? ($e['currency'] === 'USD' ? 'US$' : 'Bs.') : null;
  $conv = fn ($x) => $e ? $n($e['currency'] === 'VES' ? (float) $x * (float) $e['rate'] : (float) $x / (float) $e['rate']) : '';
@endphp
@section('content')
@include('exports.header')
<p style="font-size:10px"><b>{{ $v['title'] }}</b> · período del {{ $v['period_start'] ? implode('/', array_reverse(explode('-', $v['period_start']))) : '' }} al {{ implode('/', array_reverse(explode('-', $v['period_end']))) }}@if($v['is_final']) · <b>valuación final</b>@endif</p>
@if($v['status'] !== 'APPROVED')
<p style="color:#b45309;font-weight:bold">{{ $v['status'] === 'SUBMITTED' ? 'ENVIADA, PENDIENTE DE APROBACIÓN' : 'BORRADOR' }}: montos no definitivos.</p>
@endif
<table style="width:100%"><tr>
<td style="width:49%;vertical-align:top">
  <table class="grid"><thead><tr><th colspan="2">Contrato (sin IVA, {{ $symbol }})</th></tr></thead><tbody>
    @if((float) $s['changes'] != 0)
    <tr><td>Contrato original</td><td class="r">{{ $n($s['original']) }}</td></tr>
    <tr><td>Modificaciones aprobadas</td><td class="r">{{ $n($s['changes']) }}</td></tr>
    @endif
    <tr><td>Monto del contrato</td><td class="r">{{ $n($s['contract']) }}</td></tr>
    <tr><td>Valuado anterior</td><td class="r">{{ $n($s['previous']) }}</td></tr>
    <tr><td>Esta valuación</td><td class="r">{{ $n($s['current']) }}</td></tr>
    <tr class="b"><td>Valuado acumulado ({{ $n($s['accumulatedPct']) }} %)</td><td class="r">{{ $n($s['accumulated']) }}</td></tr>
    <tr><td>Por valuar</td><td class="r">{{ $n($s['remaining']) }}</td></tr>
  </tbody></table>
</td><td style="width:2%"></td>
<td style="width:49%;vertical-align:top">
  <table class="grid"><thead><tr><th colspan="2">Anticipo ({{ $n($a['pct']) }} %)</th></tr></thead><tbody>
    <tr><td>Recibido a la fecha</td><td class="r">{{ $n($a['received']) }}</td></tr>
    <tr><td>Amortizado anterior</td><td class="r">{{ $n($a['previous']) }}</td></tr>
    <tr><td>Amortizado en esta valuación</td><td class="r">{{ $n($a['current']) }}</td></tr>
    <tr class="b"><td>Saldo por amortizar</td><td class="r">{{ $n($a['balance']) }}</td></tr>
  </tbody></table>
</td></tr></table>
<br>
<table class="grid">
  <thead><tr><th>Concepto</th><th class="r" style="width:110px">{{ $symbol }}</th>@if($e)<th class="r" style="width:110px">{{ $other }}</th>@endif</tr></thead>
  <tbody>
  @foreach(app(\App\Services\Valuations\ValuationExporter::class)->coverLines($d) as [$label, $value])
    <tr @class(['b' => in_array($label, ['Neto', 'Total a pagar'])])><td>{{ $label }}</td><td class="r">{{ $n($value) }}</td>@if($e)<td class="r">{{ $conv($value) }}</td>@endif</tr>
  @endforeach
  </tbody>
</table>
@if($e)
<p class="muted">Equivalente con la tasa {{ $e['rateType'] === 'BCV' ? 'BCV' : 'paralela' }} de Bs. {{ number_format((float) $e['rate'], 4, ',', '.') }} por US$ del {{ implode('/', array_reverse(explode('-', $e['rateDate']))) }}{{ $e['estimated'] ? ' (estimado: la tasa se congela al aprobar)' : ', congelada al aprobar' }}.</p>
@endif
@if($v['notes'])<p><b>Observaciones:</b> {{ $v['notes'] }}</p>@endif
@include('exports.signatures')
@endsection
