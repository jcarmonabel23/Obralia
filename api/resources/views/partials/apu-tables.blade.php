{{-- Tablas del análisis de precio. Variables: $a (APU calculado), $cur (moneda). --}}
@php
  $sections = [
    ['1. Materiales', $a['materials'], ['Desp. %', fn ($l) => Ui::num($l['waste_pct'], 2)], 'Cantidad', 'Costo', [['Total materiales por unidad', $a['materialsUnit']]]],
    ['2. Equipos', $a['equipment'], ['Deprec.', fn ($l) => Ui::num($l['depreciation'], 6)], 'Cantidad', 'Costo', [['Total equipos por día', $a['equipmentDay']], ['Por unidad (÷ '.Ui::num($a['yield'], 2).')', $a['equipmentUnit']]]],
    ['3. Mano de obra', $a['labor'], null, 'Cant.', 'Salario/día', array_merge(
      [['Salarios por día', $a['laborBase']], ['Prestaciones sociales '.Ui::num($a['socialBenefitsPct'], 2).' %', $a['socialBenefits']]],
      array_map(fn ($b) => [$b['name'].' ('.Ui::num($b['workers'], 2).' trab. × '.Ui::num($b['amount'], 2).')', $b['total']], $a['bonuses'] ?? []),
      [['Total mano de obra por día', $a['laborDay']], ['Por unidad (÷ '.Ui::num($a['yield'], 2).')', $a['laborUnit']]],
    )],
  ];
@endphp
<div class="space-y-3">
  @foreach ($sections as [$title, $rows, $extra, $qtyLabel, $priceLabel, $foot])
    @php $cols = 5 + ($extra ? 1 : 0); @endphp
    <div class="card p-0">
      <div class="px-3 pt-2 font-semibold">{{ $title }}</div>
      <div class="overflow-x-auto">
        <table class="tbl min-w-[620px]">
          <thead><tr><th>Código</th><th>Descripción</th><th>Und</th><th class="num">{{ $qtyLabel }}</th><th class="num">{{ $priceLabel }}</th>@if ($extra)<th class="num">{{ $extra[0] }}</th>@endif<th class="num">Total</th></tr></thead>
          <tbody>
            @forelse ($rows as $l)
              <tr>
                <td class="mono">{{ $l['code'] }}</td><td>{{ $l['description'] }}</td><td>{{ $l['unit'] ?? '' }}</td>
                <td class="num">{{ Ui::num($l['quantity'], 4) }}</td>
                <td class="num" @if ($l['originalCurrency'] !== $cur) title="Original {{ Ui::money($l['originalPrice'], $l['originalCurrency'], 4) }}" @endif>{{ Ui::num($l['price'], 2) }}</td>
                @if ($extra)<td class="num">{{ $extra[1]($l) }}</td>@endif
                <td class="num">{{ Ui::num($l['total'], 2) }}</td>
              </tr>
            @empty
              <tr><td colspan="{{ $cols + 1 }}" class="dimmed">Sin insumos.</td></tr>
            @endforelse
          </tbody>
          <tfoot>
            @foreach ($foot as [$label, $v])
              <tr><td colspan="{{ $cols }}" class="text-right font-medium">{{ $label }}</td><td class="num font-semibold">{{ Ui::money($v, $cur) }}</td></tr>
            @endforeach
          </tfoot>
        </table>
      </div>
    </div>
  @endforeach
</div>
