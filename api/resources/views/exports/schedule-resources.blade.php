@extends('exports.layout')
@php
  $s = $d['summary'];
  $n = fn ($v, $dec = 2) => number_format((float) $v, $dec, ',', '.');
  $date = fn ($v) => $v ? implode('/', array_reverse(explode('-', $v))) : '—';
  $types = ['LABOR' => 'Mano de obra', 'EQUIPMENT' => 'Equipos'];
@endphp
@section('content')
@include('exports.header')
<p>Inicio {{ $date($s['start']) }} · fin {{ $date($s['finish']) }} · {{ $s['workDays'] }} días laborables.</p>
<table class="grid" style="margin-bottom:8px">
  <thead><tr><th>{{ $unitName }}</th><th class="r">Días laborables</th>
    @foreach($types as $name)<th class="r">{{ $name }}: máximo</th><th class="r">{{ $name }}: días</th>@endforeach</tr></thead>
  <tbody>
  @foreach($d['periods'] as $i => $x)
  <tr><td>{{ $labels[$x['key']] }}</td><td class="r">{{ $x['workDays'] }}</td>
    @foreach($types as $type => $name)<td class="r">{{ $n($d['totals'][$type]['values'][$i]['peak']) }}</td><td class="r">{{ $n($d['totals'][$type]['values'][$i]['days']) }}</td>@endforeach</tr>
  @endforeach
  </tbody>
</table>
@foreach($types as $type => $name)
@php $rows = collect($d['rows'])->where('input_type', $type); @endphp
@if($rows->count())
<table class="grid" style="margin-bottom:8px">
  <thead><tr><th style="width:80px">Código</th><th>{{ $name }}</th><th class="r" style="width:80px">Días totales</th><th class="r" style="width:80px">Máximo simultáneo</th></tr></thead>
  <tbody>
  @foreach($rows as $r)<tr><td>{{ $r['code'] }}</td><td>{{ $r['description'] }}</td><td class="r">{{ $n($r['days']) }}</td><td class="r">{{ $n($r['peak']) }}</td></tr>@endforeach
  <tr class="b"><td colspan="2" class="r">Total {{ mb_strtolower($name) }}</td><td class="r">{{ $n($d['totals'][$type]['days']) }}</td><td class="r">{{ $n($d['totals'][$type]['peak']) }}</td></tr>
  </tbody>
</table>
@endif
@endforeach
<p class="muted">Máximo: personas o equipos que coinciden en un mismo día. Días: los de la explosión de insumos, repartidos en la duración de cada partida.</p>
@include('exports.signatures')
@endsection
