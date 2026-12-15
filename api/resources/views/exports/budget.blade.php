@extends('exports.layout')
@php
  $n = fn ($v, $d = 2) => number_format((float) $v, $d, ',', '.');
  $totals = array_column($b['chapters'], 'total', 'id');
  $t = $b['totals'];
  $eq = $t['equivalent'];
@endphp
@section('content')
@include('exports.header')
<table class="grid">
  <thead><tr><th class="c" style="width:22px">Nº</th><th style="width:66px">Código</th><th>Descripción</th><th class="c" style="width:32px">Und.</th><th class="r" style="width:56px">Cantidad</th><th class="r" style="width:66px">P. unitario</th><th class="r" style="width:80px">Total {{ $symbol }}</th></tr></thead>
  <tbody>
  @foreach($b['items'] as $r)
    @if($r['row_type'] === 'CHAPTER')
      <tr class="chapter"><td colspan="6">{{ $r['number'] }}. {{ $r['description'] }}</td><td class="r">{{ $n($totals[$r['id']] ?? 0) }}</td></tr>
    @else
      <tr><td class="c">{{ $r['alt_number'] ?: $r['number'] }}</td><td>{{ $r['covenin_code'] ?: $r['code'] }}</td><td>{!! nl2br(e($r['description'])) !!}</td><td class="c">{{ $r['unit_code'] }}</td><td class="r">{{ $n($r['quantity']) }}</td><td class="r">{{ $n($r['unit_price'], max(2, $p->unit_price_decimals)) }}</td><td class="r">{{ $n($r['total']) }}</td></tr>
    @endif
  @endforeach
  </tbody>
</table>
<table class="grid" style="width:46%; margin-left:54%; margin-top:8px; page-break-inside:avoid">
  <tr class="b"><td>{{ $vat ? 'Subtotal' : 'Total sin IVA' }}</td><td class="r">{{ $symbol }} {{ $n($t['subtotal']) }}</td></tr>
  @if($vat)
  <tr><td>IVA {{ $n($t['vatPct']) }} %{{ $t['vatApplication'] === 'UTILITY' ? ' (sobre la utilidad)' : '' }}</td><td class="r">{{ $symbol }} {{ $n($t['vat']) }}</td></tr>
  <tr class="b"><td>Total</td><td class="r">{{ $symbol }} {{ $n($t['total']) }}</td></tr>
  @endif
</table>
@if($eq)
<p class="muted r" style="font-size:7.5px">Equivalente: {{ $eq['currency'] === 'USD' ? 'US$' : 'Bs.' }} {{ $n($vat ? $eq['total'] : $eq['subtotal']) }} a la tasa {{ $eq['rateType'] === 'BCV' ? 'BCV' : 'paralela' }} de Bs. {{ $n($eq['rate'], 4) }} por US$, fecha valor {{ \Illuminate\Support\Carbon::parse($eq['rateDate'])->format('d/m/Y') }}.</p>
@endif
@include('exports.signatures')
@endsection
