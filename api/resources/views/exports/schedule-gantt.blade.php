@extends('exports.layout')
@php
  $s = $d['summary'];
  $date = fn ($v) => $v ? implode('/', array_reverse(explode('-', $v))) : '—';
  $cells = $timeline['cells'];
@endphp
@section('content')
<style>
  .gantt td.t, .gantt th.t { width: {{ round(430 / max(1, count($cells)), 2) }}px; padding: 0; border-left: .3px solid #e2ddd6; border-right: 0; }
  .gantt td.t { height: 9px; }
  .gantt .bar { background: #8f8679; }
  .gantt .crit { background: #c2410c; }
  .gantt .sum { background: #3a342d; height: 3px; }
  .gantt th.m { font-size: 6.5px; text-align: center; padding: 1px 0; }
  .legend span { display: inline-block; width: 14px; height: 6px; margin: 0 3px 0 10px; }
</style>
@include('exports.header')
<p>Inicio {{ $date($s['start']) }} · fin {{ $date($s['finish']) }} · {{ $s['workDays'] }} días laborables ({{ $s['calendarDays'] }} continuos)@if($s['contractDays']) · plazo del contrato {{ $s['contractDays'] }} días @endif @if($s['baseline']) · línea base «{{ $s['baseline']['name'] }}»: fin {{ $date($s['baseline']['finish']) }}@endif</p>
<table class="grid gantt">
  <thead>
    <tr><th rowspan="2" style="width:22px">Nº</th><th rowspan="2">Partida</th><th rowspan="2" class="r" style="width:24px">Días</th><th rowspan="2" style="width:40px">Inicio</th><th rowspan="2" style="width:40px">Fin</th><th rowspan="2" class="r" style="width:22px">Holg.</th>
      @foreach($timeline['months'] as $m)<th class="m" colspan="{{ $m['span'] }}">{{ $m['label'] }}</th>@endforeach</tr>
    <tr>@foreach($cells as $c)<th class="t"></th>@endforeach</tr>
  </thead>
  <tbody>
  @foreach($d['rows'] as $r)
  @php $isChapter = $r['row_type'] === 'CHAPTER'; @endphp
  <tr class="{{ $isChapter ? 'chapter' : '' }}">
    <td>{{ $r['number'] }}</td><td>{{ \Illuminate\Support\Str::limit($r['description'], 70) }}</td>
    <td class="r">{{ $isChapter ? '' : $r['days'] }}</td><td>{{ $date($r['start']) }}</td><td>{{ $date($r['finish']) }}</td><td class="r">{{ $isChapter ? '' : $r['float'] }}</td>
    @foreach($cells as $c)
      @php $on = $r['start'] && $r['start'] <= $c['to'] && $r['finish'] >= $c['from']; @endphp
      <td class="t">@if($on)<div class="{{ $isChapter ? 'sum' : ($r['critical'] ? 'bar crit' : 'bar') }}" style="height:{{ $isChapter ? 3 : 7 }}px"></div>@endif</td>
    @endforeach
  </tr>
  @endforeach
  </tbody>
</table>
<p class="legend muted"><span style="background:#c2410c"></span>Ruta crítica (holgura 0) <span style="background:#8f8679"></span>Con holgura <span style="background:#3a342d;height:3px"></span>Capítulo
  · Cada columna: {{ $timeline['cellName'] }} · Holgura y días en días laborables.</p>
@include('exports.signatures')
@endsection
