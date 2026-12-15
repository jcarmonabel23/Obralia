@extends('exports.layout')
@php
  $c = $d['closing']; $s = $d['summary'];
  $n = fn ($x, $dec = 2) => $x === null ? '' : number_format((float) $x, $dec, ',', '.');
  $f = fn ($x) => $x ? \Illuminate\Support\Carbon::parse($x)->format('d/m/Y') : '—';
  $real = $p->start_date && $c ? (int) $p->start_date->diffInDays(\Illuminate\Support\Carbon::parse($c['completion_date'])) + 1 : null;
@endphp
@section('content')
@include('exports.header')
@if($c['status'] !== 'APPROVED')<p><b style="color:#b45309">{{ $c['status'] === 'SUBMITTED' ? 'Pendiente de aprobación' : 'Borrador' }}: montos no definitivos.</b></p>@endif
<p style="text-align:justify; line-height:1.5">
  Se hace constar la terminación de la obra <b>{{ $p->name }}</b> ({{ $p->code }})@if($p->contract_number), contrato {{ $p->contract_number }}@endif,
  ejecutada por <b>{{ $company->legal_name ?? $company->name }}</b>@if($p->client_name) para <b>{{ rtrim($p->client_name, '.') }}</b>@endif.
  La obra se inició el {{ $f($p->start_date?->toDateString()) }} con un plazo contractual de {{ $p->duration_days ?? '—' }} días
  y se terminó el {{ $f($c['completion_date']) }}@if($real) ({{ $real }} días de ejecución)@endif.
  @if($c['acceptance_date'])La recepción provisional se efectuó el {{ $f($c['acceptance_date']) }}.@endif
  Se ejecutó el {{ $n($s['executionPct']) }} % del contrato modificado, en {{ $s['valuations'] }} valuación(es).
</p>
@include('exports.closing-summary')
@if($c['observations'])<p><b>Observaciones:</b> {{ $c['observations'] }}</p>@endif
<p class="muted">Montos en {{ $symbol }}, sin IVA. El detalle por partida está en el cuadro de cierre.</p>
@include('exports.signatures')
@endsection
