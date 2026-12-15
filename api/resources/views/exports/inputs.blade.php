@extends('exports.layout')
@php $n = fn ($v, $d = 2) => number_format((float) $v, $d, ',', '.'); $rows = collect($x['data'])->where('uses', '>', 0)->groupBy('input_type'); @endphp
@section('content')
@include('exports.header')
@foreach($types as $type => $name)
@if($rows->has($type))
<table class="grid" style="margin-bottom:8px">
  <thead>
    <tr><th style="width:76px">Código</th><th>{{ $name }}</th><th class="c" style="width:34px">Und.</th><th class="r" style="width:66px">{{ $type === 'MATERIAL' ? 'Cantidad' : 'Días' }}</th><th class="r" style="width:76px">Precio</th><th class="r" style="width:76px">Total {{ $symbol }}</th><th class="r" style="width:38px">Incid.</th></tr>
  </thead>
  <tbody>
  @foreach($rows[$type] as $r)
  <tr><td>{{ $r['code'] }}</td><td>{{ $r['description'] }}</td><td class="c">{{ $type === 'MATERIAL' ? $r['unit_code'] : 'DÍA' }}</td><td class="r">{{ $n($r['quantity']) }}</td><td class="r">{{ $r['currency_code'] === 'USD' ? 'US$' : 'Bs.' }} {{ $n($r['price']) }}</td><td class="r">{{ $n($r['total']) }}</td><td class="r">{{ $n($r['incidence']) }} %</td></tr>
  @endforeach
  <tr class="b"><td colspan="5" class="r">Total {{ mb_strtolower($name) }}</td><td class="r">{{ $n($x['totals'][$type]) }}</td><td></td></tr>
  </tbody>
</table>
@endif
@endforeach
<p class="muted">Cantidades para ejecutar toda la obra. Los materiales incluyen desperdicio. La mano de obra va a salario base, sin prestaciones ni bonos.</p>
@include('exports.signatures')
@endsection
