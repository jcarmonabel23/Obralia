@extends('exports.layout')
@php
  $v = $d['valuation']; $s = $d['summary'];
  $n = fn ($x, $dec = 2) => $x === null ? '' : number_format((float) $x, $dec, ',', '.');
@endphp
@section('content')
@include('exports.header')
<p><b>{{ $v['title'] }}</b> · período del {{ $v['period_start'] ? implode('/', array_reverse(explode('-', $v['period_start']))) : '' }} al {{ implode('/', array_reverse(explode('-', $v['period_end']))) }} · montos sin IVA en {{ $symbol }}@if($v['status'] !== 'APPROVED') · <b style="color:#b45309">{{ $v['status'] === 'SUBMITTED' ? 'pendiente de aprobación' : 'borrador' }}</b>@endif</p>
<table class="grid">
  <thead><tr>
    <th>Nº</th><th>Descripción</th><th>Und.</th><th class="r">Precio</th><th class="r">Presupuestado</th><th class="r">Anterior</th><th class="r">Esta valuación</th>
    <th class="r">Acumulado</th><th class="r">Por ejecutar</th><th class="r">%</th><th class="r">Monto</th><th class="r">Monto acumulado</th>
  </tr></thead>
  <tbody>
  @foreach($d['rows'] as $r)
    @if($r['row_type'] === 'CHAPTER')
      <tr class="chapter"><td>{{ $r['number'] }}</td><td colspan="11">{{ $r['description'] }}</td></tr>
    @else
      <tr><td>{{ $r['number'] }}</td><td>{{ \Illuminate\Support\Str::limit($r['description'], 90) }}</td><td>{{ $r['unit_code'] }}</td>
        <td class="r">{{ $n($r['unit_price']) }}</td><td class="r">{{ $n($r['budget']) }}</td><td class="r">{{ $n($r['previous']) }}</td>
        <td class="r" style="font-weight:bold">{{ (float) $r['quantity'] ? $n($r['quantity']) : '' }}</td><td class="r">{{ $n($r['accumulated']) }}</td>
        <td class="r">{{ $n($r['remaining']) }}</td><td class="r">{{ $n($r['pct']) }}</td><td class="r">{{ (float) $r['amount'] ? $n($r['amount']) : '' }}</td>
        <td class="r">{{ $n($r['accumulatedAmount']) }}</td></tr>
    @endif
  @endforeach
  <tr class="b"><td colspan="10">Total</td><td class="r">{{ $n($v['gross']) }}</td><td class="r">{{ $n($s['accumulated']) }}</td></tr>
  </tbody>
</table>
@include('exports.signatures')
@endsection
