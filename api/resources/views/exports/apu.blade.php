@extends('exports.layout')
@php $n = fn ($v, $d = 2) => number_format((float) $v, $d, ',', '.'); @endphp
@section('content')
@foreach($apus as $row)
@php [$it, $a] = [$row['item'], $row['apu']]; @endphp
<div class="{{ $loop->last ? '' : 'break' }}">
@include('exports.header')
<table class="grid" style="margin-bottom:6px">
  <tr><td style="width:15%"><b>Partida Nº</b> {{ $it->alt_number ?: $row['number'] }}</td><td style="width:30%"><b>Código</b> {{ $it->covenin_code ?: $it->code }}</td><td><b>Unidad</b> {{ $it->unit_code }}</td><td><b>Cantidad</b> {{ $n($it->quantity) }}</td><td><b>Rendimiento</b> {{ $n($a['yield'], 4) }}/día</td></tr>
  <tr><td colspan="5">{!! nl2br(e($it->description)) !!}</td></tr>
</table>
@foreach([['Materiales', $a['materials'], 'Costo', 'Desp. %', 'waste_pct', 2], ['Equipos', $a['equipment'], 'Costo', 'Deprec.', 'depreciation', 6], ['Mano de obra', $a['labor'], 'Salario', null, null, 0]] as [$name, $lines, $price, $extra, $key, $dec])
<table class="grid" style="margin-bottom:5px">
  <thead><tr><th style="width:70px">Código</th><th>{{ $name }}</th><th class="c" style="width:30px">Und.</th><th class="r" style="width:54px">Cantidad</th><th class="r" style="width:64px">{{ $price }}</th><th class="r" style="width:52px">{{ $extra }}</th><th class="r" style="width:68px">Total</th></tr></thead>
  <tbody>
  @forelse($lines as $l)
  <tr><td>{{ $l['code'] }}</td><td>{{ $l['description'] }}</td><td class="c">{{ $l['unit'] }}</td><td class="r">{{ $n($l['quantity'], 4) }}</td><td class="r">{{ $n($l['price']) }}</td><td class="r">{{ $key ? $n($l[$key], $dec) : '' }}</td><td class="r">{{ $n($l['total']) }}</td></tr>
  @empty
  <tr><td colspan="7" class="muted">Sin insumos.</td></tr>
  @endforelse
  @if($name === 'Materiales')
  <tr class="b"><td colspan="6" class="r">Total materiales por unidad</td><td class="r">{{ $n($a['materialsUnit']) }}</td></tr>
  @elseif($name === 'Equipos')
  <tr><td colspan="6" class="r">Total equipos por día</td><td class="r">{{ $n($a['equipmentDay']) }}</td></tr>
  <tr class="b"><td colspan="6" class="r">Total equipos por unidad</td><td class="r">{{ $n($a['equipmentUnit']) }}</td></tr>
  @else
  <tr><td colspan="6" class="r">Prestaciones sociales {{ $n($a['socialBenefitsPct']) }} %</td><td class="r">{{ $n($a['socialBenefits']) }}</td></tr>
  @foreach($a['bonuses'] as $bo)<tr><td colspan="6" class="r">{{ $bo['name'] }}</td><td class="r">{{ $n($bo['total']) }}</td></tr>@endforeach
  <tr><td colspan="6" class="r">Total mano de obra por día</td><td class="r">{{ $n($a['laborDay']) }}</td></tr>
  <tr class="b"><td colspan="6" class="r">Total mano de obra por unidad</td><td class="r">{{ $n($a['laborUnit']) }}</td></tr>
  @endif
  </tbody>
</table>
@endforeach
<table class="grid" style="width:50%; margin-left:50%; page-break-inside:avoid">
  <tr class="b"><td>Costo directo por unidad</td><td class="r">{{ $n($a['directCost']) }}</td></tr>
  <tr><td>Administración y gastos generales {{ $n($a['adminPct']) }} %</td><td class="r">{{ $n($a['admin']) }}</td></tr>
  <tr><td>Utilidad e imprevistos {{ $n($a['utilityPct']) }} %</td><td class="r">{{ $n($a['utility']) }}</td></tr>
  @if((float) $a['financing'] > 0)<tr><td>Financiamiento {{ $n($a['financingPct']) }} %</td><td class="r">{{ $n($a['financing']) }}</td></tr>@endif
  <tr class="b"><td>Precio unitario {{ $a['assumedPrice'] !== null ? 'calculado' : '' }}</td><td class="r">{{ $symbol }} {{ $n($a['unitPrice'], max(2, $p->unit_price_decimals)) }}</td></tr>
  @if($a['assumedPrice'] !== null)<tr class="b"><td>Precio unitario asumido</td><td class="r">{{ $symbol }} {{ $n($a['assumedPrice'], max(2, $p->unit_price_decimals)) }}</td></tr>@endif
</table>
@include('exports.signatures')
</div>
@endforeach
@endsection
