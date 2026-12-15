@php
  $M = \App\Livewire\Valuations\Escalations::METHODS;
  $can = fn ($perm) => Ui::can('CLS_CLOSING', $perm);
  $signed = fn ($v) => ((float) $v > 0 ? '+' : '').Ui::num($v, 2);
  $btn = fn ($cls, $icon, $label, $attrs) => '<button type="button" class="btn '.$cls.'" '.$attrs.'>'.Ui::icon($icon, 16).' '.e($label).'</button>';
  $st = $c['status'] ?? null;
  $ops = '';
  if (! $c && $can('add_new')) $ops .= $btn('btn-primary', 'flag', 'Iniciar cierre', 'wire:click="openData" '.($d['canCreate'] ? '' : 'disabled').($d['createHint'] ? ' title="'.e($d['createHint']).'"' : ''));
  if ($editable) $ops .= $btn('btn-default', 'pencil', 'Datos del cierre', 'wire:click="openData"');
  if ($editable) $ops .= $btn('btn-primary', 'send', 'Enviar a aprobación', 'wire:click="submit"');
  if ($st === 'SUBMITTED' && ($can('approve') || ($can('edit') && $me === $c['submitted_by']))) $ops .= $btn('btn-default', 'arrow-back-up', 'Devolver a borrador', 'wire:click="openReturn"');
  if ($st === 'SUBMITTED' && $can('approve')) $ops .= $btn('btn-primary', 'check', 'Aprobar cierre', 'wire:click="approve" '.($mine ? 'disabled title="Quien elabora o envía el cierre no lo aprueba"' : ''));
  if ($st === 'DRAFT' && $can('delete')) $ops .= '<button type="button" class="btn btn-default btn-icon" aria-label="Eliminar cierre" x-data @click="$store.confirm.ask(\'Se borran las fechas y observaciones del cierre. Las valuaciones y demás documentos no cambian.\', () => $wire.destroy(), { title: \'Eliminar el cierre\', ok: \'Eliminar\', danger: true })">'.Ui::icon('trash', 16).'</button>';
  if ($can('download')) $ops .= view('partials.download-menu', ['links' => array_filter([
    'Cuadro de cierre (PDF)' => route('val.export', ['what' => 'closing', 'id' => $p['id'], 'doc' => 'table', 'format' => 'pdf']),
    'Cuadro de cierre (Excel)' => route('val.export', ['what' => 'closing', 'id' => $p['id'], 'doc' => 'table', 'format' => 'xlsx']),
    'Acta de terminación (PDF)' => $c ? route('val.export', ['what' => 'closing', 'id' => $p['id'], 'doc' => 'act', 'format' => 'pdf']) : null,
  ])])->render();
  $seg = fn ($val, $cur) => 'rounded px-3 py-1 '.($cur === $val ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed');
  $row = fn ($l, $v, $b = false) => '<div class="flex justify-between gap-2 text-sm '.($b ? 'font-bold' : '').'"><span>'.e($l).'</span><span class="num whitespace-nowrap">'.e($v).'</span></div>';
  $hr = '<hr class="my-1 border-zinc-200 dark:border-zinc-700">';
  $balance = (float) $s['balance'];
  $eq = $d['equivalent'] ?? null;
@endphp
<div>
  @include('partials.val-header', ['actions' => $ops, 'current' => 'CLS_CLOSING'])

  @if ($c)
    <div class="mb-3">
      <div class="flex flex-wrap items-center gap-2">
        <h2 class="text-lg font-semibold">Cierre de obra</h2>
        {!! Ui::badge(['APPROVED' => 'Aprobado', 'SUBMITTED' => 'Por aprobar', 'DRAFT' => 'Borrador'][$st], \App\Livewire\Valuations\Valuations::STATUS[$st][1]) !!}
        <span class="text-sm dimmed">Terminación {{ Ui::date($c['completion_date']) }}{{ $c['acceptance_date'] ? ' · recepción provisional '.Ui::date($c['acceptance_date']) : '' }} · acta del {{ Ui::date($c['closing_date']) }}</span>
      </div>
      <p class="mt-1 text-xs dimmed">{{ \App\Livewire\Valuations\Closing::people($c, 'o') }}</p>
    </div>
    @if ($c['observations'])<p class="mb-3 text-sm"><b>Observaciones:</b> {{ $c['observations'] }}</p>@endif
    @if ($c['return_reason'] && $st === 'DRAFT')
      @include('partials.doc-alert', ['color' => 'orange', 'slotHtml' => '<b>Devuelto a borrador.</b> '.e($c['return_reason'])])
    @endif
    @if ($st === 'APPROVED')
      @include('partials.doc-alert', ['color' => 'teal', 'icon' => 'lock', 'slotHtml' => 'Obra cerrada: el cuadro y la liquidación quedaron congelados al aprobar y la obra ya no admite valuaciones, mediciones, actas ni reconsideraciones.'])
    @endif
  @else
    @include('partials.doc-alert', ['color' => 'blue', 'icon' => 'info-circle', 'slotHtml' => 'Vista previa con lo aprobado hasta hoy. Al iniciar el cierre se registran las fechas de terminación y recepción; al aprobarlo, la obra queda cerrada.'])
  @endif
  @include('partials.doc-problem')
  @if (! $problem && $st !== 'APPROVED')
    @foreach ($d['checks'] as $x)
      @include('partials.doc-alert', ['color' => $x['level'] === 'error' ? 'red' : 'yellow', 'icon' => 'alert-triangle',
        'slotHtml' => '<b>'.e($x['message']).'</b>'.($x['items'] ? '<div>'.e(implode(' · ', array_slice($x['items'], 0, 10))).(count($x['items']) > 10 ? ' y '.(count($x['items']) - 10).' más' : '').'</div>' : '')])
    @endforeach
  @endif

  <div class="grid gap-4 xl:grid-cols-3">
    <div class="xl:col-span-2">
      <div class="card">
        <div class="mb-2 flex items-center justify-between gap-2">
          <h3 class="text-base font-semibold">Cuadro de cierre</h3>
          <div class="flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700">
            @foreach (['all' => 'Todas', 'pending' => 'Con pendiente'] as $val => $l)<button type="button" wire:click="$set('show', '{{ $val }}')" class="{{ $seg($val, $show) }}">{{ $l }}</button>@endforeach
          </div>
        </div>
        <div class="overflow-x-auto"><table class="tbl min-w-[900px] text-xs">
          <thead><tr><th class="w-11">Nº</th><th>Partida</th><th class="num">Precio</th><th class="num">Contratado</th><th class="num">Valuado</th><th class="num">Pendiente</th><th class="num">Monto contratado</th><th class="num">Monto valuado</th><th class="num">No ejecutado</th></tr></thead>
          <tbody>
            @foreach ($rows as $r)
              @if ($r['row_type'] === 'CHAPTER')
                <tr wire:key="cl-{{ $r['id'] }}" class="bg-zinc-50 dark:bg-zinc-800/60"><td class="font-semibold">{{ $r['number'] }}</td><td colspan="8" class="font-semibold">{{ $r['description'] }}</td></tr>
              @else
                <tr wire:key="cl-{{ $r['id'] }}">
                  <td>{{ $r['number'] }}</td>
                  <td>{{ $r['description'] }}<div class="dimmed">{{ $r['unit_code'] }}{{ (float) $r['changes'] ? ' · original '.Ui::num($r['original'], 2).', modificación '.$signed($r['changes']) : '' }}{{ ($r['origin'] ?? null) === 'EXTRA' ? ' · obra extra' : '' }}</div></td>
                  <td class="num">{{ Ui::num($r['unit_price'], 2) }}</td><td class="num">{{ Ui::num($r['contracted'], 2) }}</td><td class="num">{{ Ui::num($r['valued'], 2) }}</td>
                  <td @class(['num', 'text-orange-600' => (float) $r['pending'] > 0])>{{ (float) $r['pending'] ? Ui::num($r['pending'], 2) : '' }}</td>
                  <td class="num">{{ Ui::num($r['contracted_amount'], 2) }}</td><td class="num">{{ Ui::num($r['valued_amount'], 2) }}</td>
                  <td @class(['num', 'text-orange-600' => (float) $r['pending_amount'] > 0])>{{ (float) $r['pending_amount'] ? Ui::num($r['pending_amount'], 2) : '' }}</td>
                </tr>
              @endif
            @endforeach
          </tbody>
          <tfoot><tr class="font-semibold"><td colspan="6">Total</td><td class="num">{{ Ui::num($s['contract'], 2) }}</td><td class="num">{{ Ui::num($s['valued'], 2) }}</td><td class="num">{{ Ui::num($s['unexecuted'], 2) }}</td></tr></tfoot>
        </table></div>
        <p class="mt-2 text-xs dimmed">Contratado = original ± actas aprobadas. Valuado = valuaciones aprobadas. Montos en {{ $cur }}, sin IVA.</p>
      </div>
    </div>

    <div class="space-y-4">
      <div class="card space-y-1">
        <h3 class="mb-1 text-base font-semibold">Liquidación ({{ $cur }}, sin IVA)</h3>
        {!! $row('Contrato original', Ui::num($s['original'], 2)) !!}
        {!! $row('Aumentos', Ui::num($s['increases'], 2)) !!}
        {!! $row('Disminuciones', Ui::num($s['decreases'], 2)) !!}
        {!! $row('Obras extras', Ui::num($s['extras'], 2)) !!}
        {!! $row('Contrato modificado', Ui::num($s['contract'], 2), true) !!}
        {!! $hr !!}
        {!! $row('Valuado ('.Ui::num($s['executionPct'], 2).' %)', Ui::num($s['valued'], 2)) !!}
        {!! $row('Obra no ejecutada', Ui::num($s['unexecuted'], 2)) !!}
        {!! $row('Reconsideraciones aprobadas', Ui::num($s['escalations'], 2)) !!}
        {!! $row('Total reconocido', Ui::num($s['recognized'], 2), true) !!}
        {!! $hr !!}
        {!! $row('Anticipo recibido', Ui::num($s['advanceReceived'], 2)) !!}
        {!! $row('Anticipo amortizado', Ui::num($s['advanceAmortized'], 2)) !!}
        {!! $row('Anticipo por amortizar', Ui::num($s['advancePending'], 2)) !!}
        @foreach ($s['retentions'] as $r){!! $row($r['name'].' (acumulada)', Ui::num($r['amount'], 2)) !!}@endforeach
        {!! $hr !!}
        {!! $row('Saldo de la liquidación', $signed($s['balance']), true) !!}
        <p class="pt-1 text-xs dimmed">
          {{ $balance > 0 ? 'A favor del contratista.' : ($balance < 0 ? 'A favor del propietario.' : 'Sin saldo.') }} Saldo = reconsideraciones aprobadas − anticipo por amortizar.
          @if ($eq) Equivale a {{ Ui::num($eq['balance'], 2) }} {{ Ui::SYMBOL[$eq['currency']] ?? '' }} con la tasa de {{ Ui::num($eq['rate'], 4) }} del {{ Ui::date($eq['date']) }}{{ $eq['estimated'] ? ' (estimado)' : '' }}.@endif
        </p>
      </div>
      <div class="card space-y-1">
        <h3 class="mb-1 text-base font-semibold">Documentos aprobados</h3>
        @foreach ($d['valuationsList'] as $v){!! $row($v['name'].($v['is_final'] ? ' (final)' : '').' · '.Ui::date($v['period_end']), Ui::num($v['gross'], 2)) !!}@endforeach
        @foreach ($d['escalationsList'] as $e){!! $row($e['name'].' · '.$M[$e['method']][1], $signed($e['variation'])) !!}@endforeach
        @if (empty($d['valuationsList']))<p class="text-sm dimmed">Sin valuaciones aprobadas.</p>@endif
      </div>
    </div>
  </div>

  <x-modal wire:model="dataOpen" :title="$c ? 'Datos del cierre' : 'Iniciar el cierre de la obra'" width="max-w-2xl">
    @if ($dataOpen)
      <div class="space-y-3">
        <div class="grid gap-3 sm:grid-cols-3">
          <x-field label="Terminación de la obra" for="cl-done" error="dataForm.completion_date" required><input id="cl-done" type="date" class="input" wire:model="dataForm.completion_date"></x-field>
          <x-field label="Recepción provisional" for="cl-acc" error="dataForm.acceptance_date"><input id="cl-acc" type="date" class="input" wire:model="dataForm.acceptance_date"></x-field>
          <x-field label="Fecha del acta" for="cl-date" error="dataForm.closing_date" required><input id="cl-date" type="date" class="input" wire:model="dataForm.closing_date"></x-field>
        </div>
        <x-field label="Observaciones del acta" for="cl-obs" error="dataForm.observations" hint="Pendientes, garantías, condiciones de la recepción…"><textarea id="cl-obs" rows="3" class="input" maxlength="4000" wire:model="dataForm.observations"></textarea></x-field>
        <x-field label="Notas internas" for="cl-notes" error="dataForm.notes"><textarea id="cl-notes" rows="2" class="input" maxlength="2000" wire:model="dataForm.notes"></textarea></x-field>
        @unless ($c)<p class="text-xs dimmed">Para enviarlo a aprobación no puede haber valuaciones, actas ni reconsideraciones abiertas.</p>@endunless
      </div>
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="button" class="btn btn-primary" wire:click="saveData">{{ $c ? 'Guardar' : 'Iniciar cierre' }}</button>
    </x-slot:footer>
  </x-modal>

  @include('partials.return-modal', ['needReason' => $c && $me !== $c['submitted_by'], 'action' => 'returnToDraft'])
</div>
