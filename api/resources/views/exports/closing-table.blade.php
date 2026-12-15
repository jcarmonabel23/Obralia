@extends('exports.layout')
@php
  $n = fn ($x, $dec = 2) => $x === null ? '' : number_format((float) $x, $dec, ',', '.');
  $c = $d['closing'];
@endphp
@section('content')
@include('exports.header')
<p>Cantidades y montos sin IVA en {{ $symbol }}@if($c) · terminación {{ \Illuminate\Support\Carbon::parse($c['completion_date'])->format('d/m/Y') }}@endif @if(! $c || $c['status'] !== 'APPROVED') · <b style="color:#b45309">no aprobado: montos no definitivos</b>@endif</p>
<table class="grid">
  <thead><tr>
    <th>Nº</th><th>Descripción</th><th>Und.</th><th class="r">Precio</th><th class="r">Original</th><th class="r">Modif.</th><th class="r">Contratado</th>
    <th class="r">Valuado</th><th class="r">Pendiente</th><th class="r">Monto contratado</th><th class="r">Monto valuado</th><th class="r">No ejecutado</th>
  </tr></thead>
  <tbody>
  @foreach($d['rows'] as $r)
    @if($r['row_type'] === 'CHAPTER')
      <tr class="chapter"><td>{{ $r['number'] }}</td><td colspan="11">{{ $r['description'] }}</td></tr>
    @else
      <tr><td>{{ $r['number'] }}</td><td>{{ \Illuminate\Support\Str::limit($r['description'], 80) }}</td><td>{{ $r['unit_code'] }}</td><td class="r">{{ $n($r['unit_price']) }}</td>
        <td class="r">{{ $n($r['original']) }}</td><td class="r">{{ (float) $r['changes'] ? $n($r['changes']) : '' }}</td><td class="r">{{ $n($r['contracted']) }}</td>
        <td class="r">{{ $n($r['valued']) }}</td><td class="r">{{ (float) $r['pending'] ? $n($r['pending']) : '' }}</td><td class="r">{{ $n($r['contracted_amount']) }}</td>
        <td class="r">{{ $n($r['valued_amount']) }}</td><td class="r">{{ (float) $r['pending_amount'] ? $n($r['pending_amount']) : '' }}</td></tr>
    @endif
  @endforeach
    <tr class="b"><td colspan="9">Total</td><td class="r">{{ $n($d['summary']['contract']) }}</td><td class="r">{{ $n($d['summary']['valued']) }}</td><td class="r">{{ $n($d['summary']['unexecuted']) }}</td></tr>
  </tbody>
</table>
@include('exports.closing-summary')
@include('exports.signatures')
@endsection
