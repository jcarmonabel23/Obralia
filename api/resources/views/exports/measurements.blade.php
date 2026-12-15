@extends('exports.layout')
@php
  $n = fn ($x, $dec = 2) => $x === null ? '' : number_format((float) $x, $dec, ',', '.');
  $date = fn ($x) => $x ? implode('/', array_reverse(explode('-', substr($x, 0, 10)))) : '';
@endphp
@section('content')
@include('exports.header')
<table class="grid">
  <thead><tr><th>Nº</th><th>Fecha</th><th>Descripción</th><th class="r">Largo</th><th class="r">Ancho</th><th class="r">Alto</th><th class="r">Veces</th><th class="r">Cantidad</th><th>Estado</th></tr></thead>
  <tbody>
  @forelse($groups as $itemId => $ms)
    @php $it = $summary[$itemId]; @endphp
    <tr class="chapter"><td>{{ $it['number'] }}</td><td colspan="8">{{ \Illuminate\Support\Str::limit($it['description'], 140) }} ({{ $it['unit_code'] }}) · presupuestado {{ $n($it['budget']) }}</td></tr>
    @foreach($ms as $m)
      <tr><td></td><td>{{ $date($m['measured_on']) }}</td><td>{{ $m['description'] }}</td><td class="r">{{ $n($m['length']) }}</td><td class="r">{{ $n($m['width']) }}</td>
        <td class="r">{{ $n($m['height']) }}</td><td class="r">{{ $n($m['times']) }}</td><td class="r">{{ $n($m['quantity']) }}</td>
        <td>{{ $m['status'] === 'APPROVED' ? 'Aprobada' : 'Por aprobar' }}@if($m['valuation_number']) · Val. {{ $m['valuation_label'] ?: $m['valuation_number'] }}@endif</td></tr>
    @endforeach
    <tr class="b"><td></td><td colspan="6">Total aprobado</td><td class="r">{{ $n($it['approved']) }}</td><td>{{ $it['pct'] !== null ? $n($it['pct']).' %' : '' }}</td></tr>
  @empty
    <tr><td colspan="9">Sin mediciones.</td></tr>
  @endforelse
  </tbody>
</table>
@include('exports.signatures')
@endsection
