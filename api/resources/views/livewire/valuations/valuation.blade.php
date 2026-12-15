@php
  $V = \App\Livewire\Valuations\Valuations::class;
  $B = \App\Livewire\Valuations\Deductions::BASES;
  $can = fn ($perm) => Ui::can('VAL_VALUATIONS', $perm);
  $draft = $v['status'] === 'DRAFT';
  $dirty = count($edits) > 0;
  $s = $d['summary'];
  $e = $d['equivalent'];
  $exp = fn ($doc, $fmt) => route('val.export', ['what' => 'valuation', 'id' => $p['id'], 'vid' => $v['id'], 'doc' => $doc, 'format' => $fmt]);
  $btn = fn ($cls, $icon, $label, $attrs) => '<button type="button" class="btn '.$cls.'" '.$attrs.'>'.Ui::icon($icon, 16).' '.e($label).'</button>';
  $ops = '';
  if ($editable && $s['pendingMeasurements'] > 0) $ops .= $btn('btn-default', 'file-import', 'Traer mediciones ('.$s['pendingMeasurements'].')', 'wire:click="fromMeasurements" '.($dirty ? 'disabled' : ''));
  if ($editable) $ops .= $btn('btn-default', 'pencil', 'Datos y retenciones', 'wire:click="openData"');
  if ($editable) $ops .= $btn('btn-primary', 'send', 'Enviar a aprobación', 'wire:click="submit" '.($dirty ? 'disabled title="Guarde las cantidades primero"' : ''));
  if ($v['status'] === 'SUBMITTED' && ($can('approve') || ($can('edit') && $me === $v['submitted_by']))) $ops .= $btn('btn-default', 'arrow-back-up', 'Devolver a borrador', 'wire:click="openReturn"');
  if ($v['status'] === 'SUBMITTED' && $can('approve')) $ops .= $btn('btn-primary', 'check', 'Aprobar', 'wire:click="approve" '.($mine ? 'disabled title="Quien elabora o envía la valuación no la aprueba"' : ''));
  if ($v['status'] === 'APPROVED' && $can('configure')) $ops .= $btn('btn-default', 'lock-open', 'Reabrir',
    'x-data @click="$store.confirm.ask(\'Vuelve a borrador y suelta la tasa congelada: al aprobarla de nuevo se toma la tasa de su fecha y se recalculan los montos. Solo se reabre la última valuación.\', () => $wire.reopen(), { title: \'Reabrir la '.e($v['title']).'\', ok: \'Reabrir\' })"');
  if ($draft && $can('delete')) $ops .= '<button type="button" class="btn btn-default btn-icon" aria-label="Eliminar valuación" x-data @click="$store.confirm.ask(\'Se borran sus cantidades y retenciones. Las mediciones que tomó quedan libres para la próxima valuación.\', () => $wire.destroy(), { title: \'Eliminar la '.e($v['title']).'\', ok: \'Eliminar\', danger: true })">'.Ui::icon('trash', 16).'</button>';
  if ($can('download')) $ops .= view('partials.download-menu', ['links' => ['Carátula (PDF)' => $exp('cover', 'pdf'), 'Detalle por partida (PDF)' => $exp('detail', 'pdf'), 'Detalle y carátula (Excel)' => $exp('detail', 'xlsx')]])->render();
  $people = array_filter([
    $v['people']['createdBy'] ? 'Elaborada por '.$v['people']['createdBy'] : null,
    $v['people']['submittedBy'] ? 'enviada por '.$v['people']['submittedBy'].' el '.Ui::dateTime($v['submitted_at']) : null,
    $v['people']['approvedBy'] ? 'aprobada por '.$v['people']['approvedBy'].' el '.Ui::dateTime($v['approved_at']) : null,
  ]);
  $seg = fn ($val, $cur) => 'rounded px-3 py-1 '.($cur === $val ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed');
  $neg = fn ($x) => ((float) $x ? '−' : '').Ui::num($x, 2);
@endphp
<div>
  @include('partials.val-header', ['actions' => null, 'current' => 'VAL_VALUATIONS', 'back' => ['Valuaciones de la obra', route('val.valuations', $p['id'])]])

  <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
    <div>
      <div class="flex flex-wrap items-center gap-2">
        <h2 class="text-lg font-semibold">{{ $v['title'] }}</h2>{!! $V::statusBadge($v['status']) !!}@if ($v['is_final'])<x-badge>Final</x-badge>@endif
        <span class="text-sm dimmed">Período {{ Ui::date($v['period_start']) }} – {{ Ui::date($v['period_end']) }} · fecha {{ Ui::date($v['valuation_date']) }}</span>
      </div>
      @if ($people)<p class="mt-1 text-xs dimmed">{{ implode(' · ', $people) }}</p>@endif
    </div>
    <div class="flex flex-wrap items-center gap-2">{!! $ops !!}</div>
  </div>

  @if ($v['return_reason'] && $draft)
    <div class="mb-3 rounded-md border border-orange-200 bg-orange-50 px-3 py-2 text-sm text-orange-900 dark:border-orange-900 dark:bg-orange-950/40 dark:text-orange-200"><b>Devuelta a borrador.</b> {{ $v['return_reason'] }}</div>
  @endif
  @if ($problem)
    <div class="mb-3 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200" role="alert">
      <div class="flex items-start justify-between gap-2"><b class="flex items-center gap-1.5">{!! Ui::icon('alert-triangle', 16) !!} {{ $problem['message'] }}</b>
        <button type="button" class="btn btn-subtle btn-icon" wire:click="$set('problem', null)" aria-label="Cerrar">{!! Ui::icon('x', 14) !!}</button></div>
      <ul class="mt-1 list-disc pl-6">@foreach ($problem['items'] as $x)<li>{{ $x }}</li>@endforeach</ul>
    </div>
  @elseif ($s['over'] > 0)
    <div class="mb-3 flex items-center gap-2 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">
      {!! Ui::icon('alert-triangle', 16) !!} {{ $s['over'] }} partida(s) pasan de lo contratado (en rojo). Así no se puede enviar: la diferencia requiere un aumento de obra.
    </div>
  @endif

  <div class="grid gap-4 xl:grid-cols-3">
    <div class="xl:col-span-2">
      <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
          <div class="flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700">
            @foreach (['all' => 'Todas', 'current' => 'Con cantidad', 'pending' => 'Por ejecutar'] as $val => $l)<button type="button" wire:click="$set('filter', '{{ $val }}')" class="{{ $seg($val, $filter) }}">{{ $l }}</button>@endforeach
          </div>
          <input type="search" class="input input-sm w-52" placeholder="Buscar partida…" aria-label="Buscar partida" wire:model.live.debounce.400ms="search">
        </div>
        @if ($dirty)
          <div class="flex items-center gap-2">
            <span class="text-sm dimmed">{{ count($edits) }} cambio(s) sin guardar</span>
            <button type="button" class="btn btn-default btn-sm" wire:click="discard">Descartar</button>
            <button type="button" class="btn btn-primary btn-sm" wire:click="saveQuantities">Guardar cantidades</button>
          </div>
        @endif
      </div>
      <div class="card overflow-hidden p-0"><div class="overflow-x-auto">
        <table class="tbl min-w-[920px] text-xs">
          <thead><tr><th class="w-11">Nº</th><th class="min-w-[220px]">Partida</th><th class="num">Precio</th><th class="num">Contrato</th><th class="num">Anterior</th><th class="num w-40">Esta valuación</th><th class="num">Acumulado</th><th class="num">%</th><th class="num">Monto</th></tr></thead>
          <tbody>
            @forelse ($rows as $r)
              @if ($r['row_type'] === 'CHAPTER')
                <tr wire:key="vr-{{ $r['id'] }}"><td class="mono font-semibold">{{ $r['number'] }}</td><td colspan="8" class="font-semibold">{{ $r['description'] }}</td></tr>
              @else
                @php
                  $q = $edits[$r['id']] ?? (float) $r['quantity'];
                  $acc = (float) $r['previous'] + $q;
                  $budget = (float) $r['budget'];
                  $over = $acc > $budget + 1e-9;
                  $pending = $budget - (float) $r['previous'];
                  $amount = isset($edits[$r['id']]) ? round($q * (float) $r['unit_price'], 2) : (float) $r['amount'];
                @endphp
                <tr wire:key="vr-{{ $r['id'] }}">
                  <td class="mono">{{ $r['number'] }}</td>
                  <td><div class="line-clamp-2" title="{{ $r['description'] }}">{{ $r['description'] }}</div>
                    <div class="dimmed">{{ $r['unit_code'] }}{{ $r['measured'] ? ' · '.Ui::num($r['measured'], 2).' de mediciones' : '' }}</div></td>
                  <td class="num">{{ Ui::num($r['unit_price'], 2) }}</td>
                  <td class="num">{{ Ui::num($r['budget'], 2) }}</td>
                  <td class="num">{{ (float) $r['previous'] ? Ui::num($r['previous'], 2) : '' }}</td>
                  <td class="num">
                    @if ($editable)
                      <div class="flex items-center justify-end gap-0.5">
                        <input type="number" step="any" placeholder="0" @class(['input input-sm num w-28', 'border-red-500 text-red-600' => $over]) aria-label="Cantidad de la partida {{ $r['number'] }}" wire:model.blur="qty.{{ $r['id'] }}">
                        <button type="button" class="btn btn-subtle btn-icon" title="Todo lo pendiente: {{ Ui::num($pending, 2) }}" aria-label="Completar lo pendiente" wire:click="fillPending('{{ $r['id'] }}')" @disabled($pending <= 0)>{!! Ui::icon('arrow-bar-to-right', 14) !!}</button>
                      </div>
                    @elseif ($q)
                      <b>{{ Ui::num($q, 2) }}</b>
                    @endif
                  </td>
                  <td @class(['num', 'font-semibold text-red-600' => $over])>{{ Ui::num($acc, 2) }}</td>
                  <td @class(['num', 'text-red-600' => $over])>{{ $budget ? Ui::num($acc / $budget * 100, 1) : '—' }}</td>
                  <td class="num">{{ $amount ? Ui::num($amount, 2) : '' }}</td>
                </tr>
              @endif
            @empty
              <x-empty :cols="9" text="Sin partidas con ese filtro." />
            @endforelse
          </tbody>
        </table>
      </div></div>
      <p class="mt-2 text-xs dimmed">Precios del contrato (presupuesto protegido y obras extras aprobadas), sin IVA. «Contrato» incluye aumentos y disminuciones aprobados. «Anterior» = lo aprobado en valuaciones anteriores.</p>
    </div>

    <div class="space-y-3">
      <div class="card">
        <h3 class="mb-2 text-base font-semibold">Carátula</h3>
        <table class="w-full text-sm">
          <thead><tr class="text-xs dimmed"><th></th><th class="num font-medium">{{ Ui::SYMBOL[$cur] }}</th>@if ($e)<th class="num font-medium">{{ Ui::SYMBOL[$e['currency']] }}</th>@endif</tr></thead>
          <tbody class="[&_td]:py-0.5">
            <tr><td>Monto valuado</td><td class="num">{{ Ui::num($v['gross'], 2) }}</td>@if ($e)<td class="num dimmed">{{ Ui::num($e['gross'], 2) }}</td>@endif</tr>
            <tr><td>Amortización del anticipo ({{ Ui::num($v['advance_pct'], 2) }} %)</td><td class="num">{{ $neg($v['amortization']) }}</td>@if ($e)<td></td>@endif</tr>
            <tr class="font-bold"><td>Neto</td><td class="num">{{ Ui::num($v['net'], 2) }}</td>@if ($e)<td class="num dimmed">{{ Ui::num($e['net'], 2) }}</td>@endif</tr>
            <tr><td>IVA ({{ Ui::num($v['vat_pct'], 2) }} %)</td><td class="num">{{ Ui::num($v['vat'], 2) }}</td>@if ($e)<td class="num dimmed">{{ Ui::num($e['vat'], 2) }}</td>@endif</tr>
            @foreach ($d['deductions'] as $x)
              <tr wire:key="dd-{{ $loop->index }}"><td>{{ $x['name'] }} <span class="text-xs dimmed">({{ Ui::num($x['pct'], 2) }} % s/ {{ mb_strtolower($B[$x['base']] ?? $x['base']) }})</span></td><td class="num">{{ $neg($x['amount']) }}</td>@if ($e)<td></td>@endif</tr>
            @endforeach
            <tr class="border-t border-zinc-200 font-bold dark:border-zinc-700"><td class="pt-1">Total a pagar</td><td class="num pt-1">{{ Ui::num($v['payable'], 2) }}</td>@if ($e)<td class="num dimmed pt-1">{{ Ui::num($e['payable'], 2) }}</td>@endif</tr>
          </tbody>
        </table>
        <p class="mt-2 text-xs dimmed">
          @if ($e)
            Tasa {{ Ui::RATE_LABEL[$e['rateType']] ?? $e['rateType'] }} {{ Ui::num($e['rate'], 4) }} del {{ Ui::date($e['rateDate']) }}{{ $e['estimated'] ? ' (estimada: se congela al aprobar)' : ', congelada al aprobar' }}.
          @else
            Sin tasa {{ Ui::RATE_LABEL[$v['rate_type']] ?? $v['rate_type'] }} para la fecha de la valuación: hay que cargarla antes de aprobar.
          @endif
        </p>
      </div>
      <div class="card">
        <h3 class="mb-2 text-base font-semibold">Contrato ({{ Ui::SYMBOL[$cur] }}, sin IVA)</h3>
        <table class="w-full text-sm [&_td]:py-0.5">
          <tr><td>Monto del contrato</td><td class="num">{{ Ui::num($s['contract'], 2) }}</td></tr>
          <tr><td>Valuado anterior</td><td class="num">{{ Ui::num($s['previous'], 2) }}</td></tr>
          <tr><td>Esta valuación</td><td class="num">{{ Ui::num($s['current'], 2) }}</td></tr>
          <tr class="font-bold"><td>Acumulado ({{ Ui::num($s['accumulatedPct'], 2) }} %)</td><td class="num">{{ Ui::num($s['accumulated'], 2) }}</td></tr>
          <tr><td>Por valuar</td><td class="num">{{ Ui::num($s['remaining'], 2) }}</td></tr>
        </table>
      </div>
      <div class="card">
        <h3 class="mb-2 text-base font-semibold">Anticipo ({{ Ui::num($s['advance']['pct'], 2) }} %)</h3>
        <table class="w-full text-sm [&_td]:py-0.5">
          <tr><td>Recibido a la fecha</td><td class="num">{{ Ui::num($s['advance']['received'], 2) }}</td></tr>
          <tr><td>Amortizado anterior</td><td class="num">{{ Ui::num($s['advance']['previous'], 2) }}</td></tr>
          <tr><td>En esta valuación</td><td class="num">{{ Ui::num($s['advance']['current'], 2) }}</td></tr>
          <tr class="font-bold"><td>Saldo por amortizar</td><td class="num">{{ Ui::num($s['advance']['balance'], 2) }}</td></tr>
        </table>
      </div>
      @if ($v['notes'])<div class="card text-sm"><b>Observaciones:</b> {{ $v['notes'] }}</div>@endif
    </div>
  </div>

  <x-modal wire:model="dataOpen" :title="'Datos de la '.$v['title']" width="max-w-4xl">
    @if ($dataOpen)
      <div class="space-y-3">
        <div class="grid gap-3 sm:grid-cols-3">
          <x-field label="Desde" for="d-start" error="dataForm.period_start"><input id="d-start" type="date" class="input" wire:model="dataForm.period_start"></x-field>
          <x-field label="Hasta" for="d-end" error="dataForm.period_end"><input id="d-end" type="date" class="input" wire:model="dataForm.period_end"></x-field>
          <x-field label="Fecha de la valuación" for="d-date" error="dataForm.valuation_date" hint="Fija la tasa al aprobar"><input id="d-date" type="date" class="input" wire:model="dataForm.valuation_date"></x-field>
        </div>
        <div class="grid items-end gap-3 sm:grid-cols-2">
          <x-field label="Texto alterno" for="d-label" error="dataForm.label"><input id="d-label" class="input" maxlength="40" placeholder="Valuación Nº {{ $v['number'] }}" wire:model="dataForm.label"></x-field>
          <label class="mb-2 inline-flex items-center gap-2 text-sm"><input type="checkbox" class="h-4 w-4 accent-ocre-700" wire:model="dataForm.is_final"> Valuación final (amortiza todo el saldo del anticipo)</label>
        </div>
        <x-field label="Observaciones" for="d-notes" error="dataForm.notes"><textarea id="d-notes" rows="2" class="input" maxlength="2000" wire:model="dataForm.notes"></textarea></x-field>
        @include('partials.deductions-editor', ['rows' => $ded, 'model' => 'ded', 'disabled' => false])
        @if ($errors->has('dataForm.deductions*'))<div class="field-error">{{ $errors->first('dataForm.deductions*') }}</div>@endif
      </div>
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="button" class="btn btn-primary" wire:click="saveData">Guardar</button>
    </x-slot:footer>
  </x-modal>

  <x-modal wire:model="returnOpen" title="Devolver a borrador">
    @if ($returnOpen)
      @php $needReason = $me !== $v['submitted_by']; @endphp
      <x-field :label="$needReason ? 'Motivo' : 'Motivo (opcional)'" for="r-reason" error="return.reason" hint="Lo verá quien elaboró la valuación" :required="$needReason">
        <textarea id="r-reason" rows="3" class="input" maxlength="1000" wire:model="reason"></textarea>
      </x-field>
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="button" class="btn btn-primary" wire:click="returnToDraft">Devolver</button>
    </x-slot:footer>
  </x-modal>
</div>
