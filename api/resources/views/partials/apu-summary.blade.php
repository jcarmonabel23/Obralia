{{-- Formación del precio unitario. Variables: $a, $cur, $unit; $slot opcional vía $extra (HTML). --}}
@php $row = fn ($label, $v, $bold = false) => '<div class="flex justify-between gap-2 text-sm '.($bold ? 'font-bold' : '').'"><span>'.e($label).'</span><span class="num">'.e(Ui::money($v, $cur)).'</span></div>'; @endphp
<div class="card sticky top-20 space-y-1">
  <div class="mb-2 font-semibold">Resumen por {{ $unit ?? 'unidad' }}</div>
  {!! $row('Materiales', $a['materialsUnit']) !!}
  {!! $row('Equipos', $a['equipmentUnit']) !!}
  {!! $row('Mano de obra', $a['laborUnit']) !!}
  <hr class="my-1.5 border-zinc-200 dark:border-zinc-700">
  {!! $row('Costo directo', $a['directCost'], true) !!}
  {!! $row('Administración '.Ui::num($a['adminPct'], 2).' %', $a['admin']) !!}
  {!! $row('Utilidad '.Ui::num($a['utilityPct'], 2).' %', $a['utility']) !!}
  @if ((float) $a['financing'] > 0){!! $row('Financiamiento '.Ui::num($a['financingPct'], 2).' %', $a['financing']) !!}@endif
  <hr class="my-1.5 border-zinc-200 dark:border-zinc-700">
  <div class="flex items-center justify-between"><b>Precio unitario</b><span class="num text-[22px] font-extrabold text-ocre-700 dark:text-ocre-400">{{ Ui::money($a['unitPrice'], $cur) }}</span></div>
  <p class="pt-1 text-xs dimmed">{{ Ui::num($a['manHoursPerUnit'], 4) }} horas-hombre por unidad · cálculo con redondeo a 2 decimales por línea y subtotal.</p>
  {!! $extra ?? '' !!}
</div>
