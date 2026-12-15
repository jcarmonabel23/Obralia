@extends('exports.layout')
@php
  $o = $d['order']; $s = $d['summary'];
  $n = fn ($x, $dec = 2) => $x === null ? '' : number_format((float) $x, $dec, ',', '.');
  $date = fn ($x) => $x ? implode('/', array_reverse(explode('-', $x))) : '';
  $lines = collect($d['rows'])->where('row_type', 'ITEM')->filter(fn ($r) => (float) $r['change'] != 0);
  $groups = ['INCREASE' => 'Aumentos', 'DECREASE' => 'Disminuciones', 'EXTRA' => 'Obras extras'];
  $totals = ['INCREASE' => $o['increases'], 'DECREASE' => $o['decreases'], 'EXTRA' => $o['extras']];
@endphp
@section('content')
@include('exports.header')
<p><b>{{ $o['name'] }}</b> · {{ $o['title'] }} · fecha {{ $date($o['order_date']) }} · montos sin IVA en {{ $symbol }}@if($o['status'] !== 'APPROVED') · <b style="color:#b45309">{{ $o['status'] === 'SUBMITTED' ? 'pendiente de aprobación' : 'borrador' }}</b>@endif</p>
@if($o['reason'])<p><b>Justificación:</b> {{ $o['reason'] }}</p>@endif
<table class="grid">
  <thead><tr>
    <th>Nº</th><th>Descripción</th><th>Und.</th><th class="r">Precio</th><th class="r">Contratado</th><th class="r">Variación</th><th class="r">Nueva cantidad</th>
    <th class="r">Valuado</th><th class="r">Monto</th>
  </tr></thead>
  <tbody>
  @foreach($groups as $kind => $label)
    @php $rows = $lines->where('kind', $kind); @endphp
    @if($rows->isNotEmpty())
      <tr class="chapter"><td></td><td colspan="8">{{ mb_strtoupper($label) }}</td></tr>
      @foreach($rows as $r)
        <tr><td>{{ $r['number'] }}</td><td>{{ \Illuminate\Support\Str::limit($r['description'], 100) }}</td><td>{{ $r['unit_code'] }}</td>
          <td class="r">{{ $n($r['unit_price']) }}</td><td class="r">{{ $kind === 'EXTRA' ? '' : $n($r['contracted']) }}</td>
          <td class="r" style="font-weight:bold">{{ (float) $r['change'] > 0 ? '+' : '' }}{{ $n($r['change']) }}</td><td class="r">{{ $n($r['after']) }}</td>
          <td class="r">{{ (float) $r['valued'] ? $n($r['valued']) : '' }}</td><td class="r">{{ $n($r['amount']) }}</td></tr>
      @endforeach
      <tr class="b"><td colspan="8">Total {{ mb_strtolower($label) }}</td><td class="r">{{ $n($totals[$kind]) }}</td></tr>
    @endif
  @endforeach
  </tbody>
</table>
<table class="grid" style="width:55%; margin-top:10px">
  <tbody>
    <tr><td>Contrato original</td><td class="r">{{ $n($s['original']) }}</td></tr>
    <tr><td>Modificaciones aprobadas anteriores</td><td class="r">{{ $n($s['previousChanges']) }}</td></tr>
    <tr class="b"><td>Contrato antes de esta acta</td><td class="r">{{ $n($s['before']) }}</td></tr>
    <tr><td>Aumentos</td><td class="r">{{ $n($s['increases']) }}</td></tr>
    <tr><td>Disminuciones</td><td class="r">{{ $n($s['decreases']) }}</td></tr>
    <tr><td>Obras extras</td><td class="r">{{ $n($s['extras']) }}</td></tr>
    <tr class="b"><td>Variación de esta acta</td><td class="r">{{ $n($s['net']) }}</td></tr>
    <tr class="b"><td>Contrato modificado ({{ (float) $s['variationPct'] > 0 ? '+' : '' }}{{ $n($s['variationPct']) }} % sobre el original)</td><td class="r">{{ $n($s['after']) }}</td></tr>
  </tbody>
</table>
@include('exports.signatures')
@endsection
