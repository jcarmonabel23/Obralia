@extends('exports.layout')
@php
  $n = fn ($x, $dec = 2) => $x === null ? '' : number_format((float) $x, $dec, ',', '.');
  $d = fn ($x) => $x ? \Illuminate\Support\Carbon::parse($x)->format('d/m/Y') : '';
@endphp
@section('content')
@include('exports.company-header')
<p>Valuaciones de todas las obras, cada una en la moneda de su contrato. Los totales suman solo las aprobadas.</p>
<table class="grid">
  <thead><tr>
    <th>Obra</th><th>Nº</th><th>Período</th><th>Fecha</th><th>Estado</th><th>Mon.</th><th class="r">Monto valuado</th><th class="r">Amortización</th>
    <th class="r">Retenciones</th><th class="r">IVA</th><th class="r">A pagar</th><th class="r">Tasa</th>
  </tr></thead>
  <tbody>
  @forelse($rows as $r)
    <tr><td>{{ $r['code'] }} · {{ \Illuminate\Support\Str::limit($r['name'], 40) }}</td><td>{{ $r['number'] }}@if($r['is_final']) (final)@endif</td>
      <td>{{ $d($r['period_start']) }} al {{ $d($r['period_end']) }}</td><td>{{ $d($r['valuation_date']) }}</td><td>{{ $r['statusName'] }}</td><td>{{ $r['currency_code'] === 'USD' ? 'US$' : 'Bs.' }}</td>
      <td class="r">{{ $n($r['gross']) }}</td><td class="r">{{ $n($r['amortization']) }}</td><td class="r">{{ $n($r['deductions']) }}</td><td class="r">{{ $n($r['vat']) }}</td>
      <td class="r">{{ $n($r['payable']) }}</td><td class="r">{{ $r['rate'] ? $n($r['rate'], 4) : '' }}</td></tr>
  @empty
    <tr><td colspan="12" class="c muted">Sin valuaciones.</td></tr>
  @endforelse
  @foreach($totals as $cur => $t)
    <tr class="b"><td colspan="6">Total aprobado en {{ $cur === 'USD' ? 'US$' : 'Bs.' }} ({{ $t['n'] }} valuaciones)</td><td class="r">{{ $n($t['gross']) }}</td><td class="r">{{ $n($t['amortization']) }}</td>
      <td class="r">{{ $n($t['deductions']) }}</td><td class="r">{{ $n($t['vat']) }}</td><td class="r">{{ $n($t['payable']) }}</td><td></td></tr>
  @endforeach
  </tbody>
</table>
@include('exports.signatures')
@endsection
