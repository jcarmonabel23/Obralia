@extends('exports.layout')
@php
  $n = fn ($x, $dec = 2) => $x === null ? '' : number_format((float) $x, $dec, ',', '.');
  $d = fn ($x) => $x ? \Illuminate\Support\Carbon::parse($x)->format('d/m/Y') : '';
@endphp
@section('content')
@include('exports.company-header')
<p>Montos sin IVA, cada obra en su moneda. Contrato modificado = presupuesto + actas aprobadas. Avance real y programado sobre el presupuesto original (curva S del cronograma).</p>
<table class="grid">
  <thead><tr>
    <th>Código</th><th>Obra</th><th>Estado</th><th>Mon.</th><th>Inicio</th><th>Fin del plazo</th><th class="r">Contrato modificado</th><th class="r">Valuado</th>
    <th class="r">Reconsid.</th><th class="r">% financ.</th><th class="r">% real</th><th class="r">% program.</th><th class="r">Desvío</th><th>Últ. valuación</th><th class="r">En trámite</th>
  </tr></thead>
  <tbody>
  @foreach($rows as $r)
    <tr><td>{{ $r['code'] }}</td><td>{{ \Illuminate\Support\Str::limit($r['name'], 60) }}</td><td>{{ $statuses[$r['status']] ?? $r['status'] }}@if($r['overdue']) <b style="color:#b91c1c">· vencida</b>@endif</td>
      <td>{{ $r['currency_code'] === 'USD' ? 'US$' : 'Bs.' }}</td><td>{{ $d($r['start_date']) }}</td><td>{{ $d($r['end_date']) }}</td><td class="r">{{ $n($r['contract']) }}</td><td class="r">{{ $n($r['valued']) }}</td>
      <td class="r">{{ (float) $r['escalations'] ? $n($r['escalations']) : '' }}</td><td class="r">{{ $n($r['financialPct']) }}</td><td class="r">{{ $n($r['actualPct']) }}</td><td class="r">{{ $n($r['programmedPct']) }}</td>
      <td class="r" @if($r['behind']) style="color:#b91c1c;font-weight:bold" @endif>{{ $r['deviation'] === null ? '' : ((float) $r['deviation'] > 0 ? '+' : '').$n($r['deviation']) }}</td>
      <td>{{ $d($r['lastValuation']) }}</td><td class="r">{{ $r['pending'] ?: '' }}</td></tr>
  @endforeach
  @foreach($summary['currencies'] as $cur => $m)
    <tr class="b"><td colspan="6">Total en {{ $cur === 'USD' ? 'US$' : 'Bs.' }} ({{ $m['projects'] }} obras, sin canceladas)</td><td class="r">{{ $n($m['contract']) }}</td><td class="r">{{ $n($m['valued']) }}</td>
      <td class="r">{{ $n($m['escalations']) }}</td><td class="r">{{ $n($m['financialPct']) }}</td><td colspan="5"></td></tr>
  @endforeach
  </tbody>
</table>
<p class="muted">{{ $summary['projects'] }} obras · {{ $summary['behind'] }} atrasadas (más de {{ \App\Services\Dashboard\PortfolioService::BEHIND_POINTS }} puntos bajo lo programado) · {{ $summary['overdue'] }} con plazo vencido · {{ $summary['pending'] }} documentos por aprobar.</p>
@include('exports.signatures')
@endsection
