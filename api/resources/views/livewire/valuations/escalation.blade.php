@php
  $V = \App\Livewire\Valuations\Valuations::class;
  $M = \App\Livewire\Valuations\Escalations::METHODS;
  $can = fn ($perm) => Ui::can('ESC_ESCALATIONS', $perm);
  $dirty = count($edits) > 0;
  $signed = fn ($v, $dec = 2) => ((float) $v > 0 ? '+' : '').Ui::num($v, $dec);
  $pct = fn ($a, $b) => $a !== null && $b !== null && (float) $a ? $signed(((float) $b / (float) $a - 1) * 100).' %' : '—';
  $names = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
  $month = fn ($d) => $d ? $names[(int) substr($d, 5, 2) - 1].' de '.substr($d, 0, 4) : '—';
  $btn = fn ($cls, $icon, $label, $attrs) => '<button type="button" class="btn '.$cls.'" '.$attrs.'>'.Ui::icon($icon, 16).' '.e($label).'</button>';
  $ops = '';
  if ($editable) $ops .= $btn('btn-default', 'pencil', 'Fecha y notas', 'wire:click="openData"');
  if ($editable) $ops .= $btn('btn-primary', 'send', 'Enviar a aprobación', 'wire:click="submit" '.($dirty || $paramsChanged ? 'disabled title="Guarde los cambios primero"' : ''));
  if ($e['status'] === 'SUBMITTED' && ($can('approve') || ($can('edit') && $me === $e['submitted_by']))) $ops .= $btn('btn-default', 'arrow-back-up', 'Devolver a borrador', 'wire:click="openReturn"');
  if ($e['status'] === 'SUBMITTED' && $can('approve')) $ops .= $btn('btn-primary', 'check', 'Aprobar', 'wire:click="approve" '.($mine ? 'disabled title="Quien elabora o envía la reconsideración no la aprueba"' : ''));
  if ($e['status'] === 'DRAFT' && $can('delete')) $ops .= '<button type="button" class="btn btn-default btn-icon" aria-label="Eliminar reconsideración" x-data @click="$store.confirm.ask(\'Se borra con su cálculo. La valuación no cambia.\', () => $wire.destroy(), { title: \'Eliminar la '.e($e['name']).'\', ok: \'Eliminar\', danger: true })">'.Ui::icon('trash', 16).'</button>';
  if ($can('download')) $ops .= view('partials.download-menu', ['links' => [
    'Reconsideración (PDF)' => route('val.export', ['what' => 'escalation', 'id' => $p['id'], 'vid' => $e['id'], 'format' => 'pdf']),
    'Reconsideración (Excel)' => route('val.export', ['what' => 'escalation', 'id' => $p['id'], 'vid' => $e['id'], 'format' => 'xlsx']),
  ]])->render();
  $seg = fn ($val, $cur) => 'rounded px-3 py-1 '.($cur === $val ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed');
  $miss = '<span class="text-xs text-red-600">falta</span>';
@endphp
<div>
  @include('partials.val-header', ['actions' => null, 'current' => 'ESC_ESCALATIONS', 'back' => ['Reconsideraciones de la obra', route('esc.escalations', $p['id'])]])

  <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
    <div>
      <div class="flex flex-wrap items-center gap-2">
        <h2 class="text-lg font-semibold">{{ $e['name'] }}</h2>{!! $V::statusBadge($e['status']) !!}
        <span class="text-sm dimmed">{{ $M[$e['method']][0] }} · {{ $e['valuation']['name'] ?? '' }} ({{ Ui::date($e['valuation']['period_start'] ?? null) }} al {{ Ui::date($e['valuation']['period_end'] ?? null) }}) · {{ Ui::date($e['escalation_date']) }}</span>
      </div>
      <p class="mt-1 text-xs dimmed">{{ \App\Livewire\Valuations\Escalation::people($e) }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">{!! $ops !!}</div>
  </div>
  @if ($e['notes'])<p class="mb-3 text-sm"><b>Notas:</b> {{ $e['notes'] }}</p>@endif
  @if ($e['return_reason'] && $e['status'] === 'DRAFT')
    @include('partials.doc-alert', ['color' => 'orange', 'slotHtml' => '<b>Devuelta a borrador.</b> '.e($e['return_reason'])])
  @endif
  @include('partials.doc-problem')
  @unless ($problem)
    @foreach ($d['checks'] as $c)
      @include('partials.doc-alert', ['color' => $c['level'] === 'error' ? 'red' : 'yellow', 'icon' => 'alert-triangle',
        'slotHtml' => '<b>'.e($c['message']).'</b>'.($c['items'] ? '<div>'.e(implode(' · ', array_slice($c['items'], 0, 15))).'</div>' : '')])
    @endforeach
  @endunless

  <div class="grid gap-4 xl:grid-cols-3">
    <div class="space-y-4 xl:col-span-2">
      @if ($e['method'] !== 'INPUTS')
        <div class="card">
          <div class="flex flex-wrap items-end gap-3">
            @if ($e['method'] === 'POLYNOMIAL')
              <x-field label="Mes base (presupuesto)" for="pm-base" error="params.base_month"><input id="pm-base" type="month" class="input" wire:model.live="params.base_month" @disabled(! $editable)></x-field>
              <x-field label="Mes de ejecución" for="pm-cur" error="params.current_month"><input id="pm-cur" type="month" class="input" wire:model.live="params.current_month" @disabled(! $editable)></x-field>
            @else
              <x-field label="Tasa del presupuesto (Bs. por US$)" for="pr-base" error="params.base_rate" class="w-56"><input id="pr-base" type="number" step="any" min="0" class="input num" wire:model.live.debounce.400ms="params.base_rate" @disabled(! $editable)></x-field>
              <x-field label="Tasa de la ejecución (Bs. por US$)" for="pr-cur" error="params.current_rate" class="w-56"><input id="pr-cur" type="number" step="any" min="0" class="input num" wire:model.live.debounce.400ms="params.current_rate" @disabled(! $editable)></x-field>
            @endif
            @if ($editable)<button type="button" class="btn btn-primary mb-px" wire:click="recalc" @disabled(! $paramsChanged)>Recalcular</button>@endif
          </div>
          <p class="mt-2 text-xs dimmed">
            @if ($e['method'] === 'POLYNOMIAL')
              Índices de {{ $month($e['base_month']) }} contra {{ $month($e['current_month']) }}. Se cargan en Base de precios → Familias e índices.
            @else
              Variación de la tasa: {{ $pct($e['base_rate'], $e['current_rate']) }}. Solo cambia el costo de los insumos con precio en divisas.
            @endif
          </p>
        </div>
      @endif

      @if ($e['method'] === 'POLYNOMIAL')
        <div class="card">
          <h3 class="mb-2 text-base font-semibold">Incidencia por familia</h3>
          <div class="overflow-x-auto"><table class="tbl min-w-[760px] text-xs">
            <thead><tr><th>Código</th><th>Familia</th><th class="num">Coeficiente</th><th class="num">Monto valuado</th><th class="num">I0</th><th class="num">I1</th><th class="num">Variación índice</th><th class="num">Variación</th></tr></thead>
            <tbody>
              @foreach ($d['families'] as $f)
                <tr wire:key="fa-{{ $loop->index }}" @class(['dimmed' => ! $f['family_id']])>
                  <td class="mono">{{ $f['code'] ?? '—' }}</td><td>{{ $f['description'] }}</td>
                  <td class="num">{{ Ui::num($f['coefficient'], 4) }}</td><td class="num">{{ Ui::num($f['amount'], 2) }}</td>
                  <td class="num">{!! $f['base_value'] ? e(Ui::num($f['base_value'], 2)) : ($f['family_id'] ? $miss : '') !!}</td>
                  <td class="num">{!! $f['current_value'] ? e(Ui::num($f['current_value'], 2)) : ($f['family_id'] ? $miss : '') !!}</td>
                  <td class="num">{{ $f['family_id'] ? $pct($f['base_value'], $f['current_value']) : '' }}</td>
                  <td class="num font-semibold">{{ $signed($f['variation']) }}</td>
                </tr>
              @endforeach
            </tbody>
            <tfoot><tr class="font-semibold"><td colspan="2">Total</td><td class="num">{{ Ui::num(array_sum(array_map(fn ($f) => (float) $f['coefficient'], $d['families'])), 4) }}</td>
              <td class="num">{{ Ui::num($s['valued'], 2) }}</td><td colspan="3"></td><td class="num">{{ $signed($s['gross']) }}</td></tr></tfoot>
          </table></div>
        </div>
      @endif

      @if ($e['method'] === 'INPUTS')
        <div class="card">
          <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-2">
              <h3 class="text-base font-semibold">Precios de los insumos</h3>
              <div class="flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700">
                @foreach (['changed' => 'Con cambio', 'all' => 'Todos'] as $val => $l)<button type="button" wire:click="$set('filter', '{{ $val }}')" class="{{ $seg($val, $filter) }}">{{ $l }}</button>@endforeach
              </div>
              <input type="search" class="input input-sm w-48" placeholder="Buscar insumo…" aria-label="Buscar insumo" wire:model.live.debounce.400ms="search">
            </div>
            @if ($dirty)
              <div class="flex items-center gap-2">
                <span class="text-xs dimmed">{{ count($edits) }} cambio(s) sin guardar</span>
                <button type="button" class="btn btn-default btn-sm" wire:click="discard">Descartar</button>
                <button type="button" class="btn btn-primary btn-sm" wire:click="savePrices">Guardar precios</button>
              </div>
            @endif
          </div>
          @if (empty($inputs))
            <p class="text-sm dimmed">{{ $filter === 'changed' ? 'Ningún precio cambió. Elija «Todos» para cargar los precios nuevos.' : 'Sin insumos.' }}</p>
          @else
            <div class="overflow-x-auto"><table class="tbl min-w-[780px] text-xs">
              <thead><tr><th>Código</th><th>Insumo</th><th>Und.</th><th class="num">Cantidad usada</th><th class="num">Precio base</th><th class="num w-36">Precio nuevo</th><th class="num">Variación</th></tr></thead>
              <tbody>
                @foreach ($inputs as $i)
                  @php $v = $edits[$i['project_input_id']] ?? (float) $i['current_value']; @endphp
                  <tr wire:key="in-{{ $i['project_input_id'] }}">
                    <td class="mono">{{ $i['code'] }}</td><td>{{ $i['description'] }}</td><td>{{ $i['unit_code'] }}</td>
                    <td class="num">{{ Ui::num($i['quantity'], 2) }}</td>
                    <td class="num whitespace-nowrap">{{ Ui::num($i['base_value'], 2) }} {{ Ui::SYMBOL[$i['currency_code']] ?? '' }}</td>
                    <td class="num">@if ($editable)<input type="number" step="any" min="0" class="input input-sm num" aria-label="Precio nuevo de {{ $i['code'] }}" wire:model.blur="prices.{{ $i['project_input_id'] }}">@else{{ Ui::num($i['current_value'], 2) }}@endif</td>
                    <td class="num">{{ $pct($i['base_value'], $v) }}</td>
                  </tr>
                @endforeach
              </tbody>
            </table></div>
          @endif
          <p class="mt-2 text-xs dimmed">Por omisión, el precio nuevo es el actual de la base de precios. Los precios van en la moneda de cada insumo.</p>
        </div>
      @endif

      @if ($e['method'] !== 'POLYNOMIAL')
        <div class="card">
          <h3 class="mb-2 text-base font-semibold">Partidas valuadas</h3>
          <div class="overflow-x-auto"><table class="tbl min-w-[760px] text-xs">
            <thead><tr><th>Nº</th><th>Partida</th><th class="num">Cantidad</th><th class="num">Precio contrato</th><th class="num">Precio reconsiderado</th><th class="num">Monto valuado</th><th class="num">Variación</th></tr></thead>
            <tbody>
              @foreach ($d['items'] as $r)
                <tr wire:key="it-{{ $loop->index }}">
                  <td>{{ $r['code'] }}</td><td>{{ $r['description'] }}<div class="dimmed">{{ $r['unit_code'] }}</div></td>
                  <td class="num">{{ Ui::num($r['quantity'], 2) }}</td><td class="num">{{ Ui::num($r['base_value'], 2) }}</td><td class="num">{{ Ui::num($r['current_value'], 2) }}</td>
                  <td class="num">{{ Ui::num($r['amount'], 2) }}</td><td class="num font-semibold">{{ $signed($r['variation']) }}</td>
                </tr>
              @endforeach
            </tbody>
            <tfoot><tr class="font-semibold"><td colspan="5">Total</td><td class="num">{{ Ui::num($s['valued'], 2) }}</td><td class="num">{{ $signed($s['gross']) }}</td></tr></tfoot>
          </table></div>
        </div>
      @endif
    </div>

    <div>
      <div class="card space-y-1">
        <h3 class="mb-1 text-base font-semibold">Resumen ({{ Ui::SYMBOL[$p['currency_code']] }}, sin IVA)</h3>
        @foreach ([['Monto valuado', Ui::num($s['valued'], 2), false], ['Variación sobre lo valuado', $signed($s['gross']), false],
          ['Parte del anticipo ('.Ui::num($s['advancePct'], 2).' % amortizado)', $signed(-(float) $s['advanceShare']), false]] as [$l, $v, $b])
          <div class="flex justify-between gap-2 text-sm"><span>{{ $l }}</span><span class="num">{{ $v }}</span></div>
        @endforeach
        <hr class="my-1 border-zinc-200 dark:border-zinc-700">
        <div class="flex justify-between gap-2 text-sm font-bold"><span>Reconsideración a reconocer</span><span class="num">{{ $signed($s['variation']) }}</span></div>
        <p class="pt-1 text-xs dimmed">{{ $signed($s['variationPct']) }} % de lo valuado. {{ $M[$e['method']][2] }}</p>
        <p class="rounded-md bg-sky-50 px-2 py-1.5 text-xs text-sky-900 dark:bg-sky-950/40 dark:text-sky-200">Lo cubierto por el anticipo se pagó por adelantado y no se reconsidera.</p>
      </div>
    </div>
  </div>

  <x-modal wire:model="dataOpen" :title="'Datos de la '.$e['name']">
    @if ($dataOpen)
      <div class="space-y-3">
        <x-field label="Fecha" for="ed-date" error="dataForm.escalation_date" required class="w-52"><input id="ed-date" type="date" class="input" wire:model="dataForm.escalation_date"></x-field>
        <x-field label="Notas" for="ed-notes" error="dataForm.notes"><textarea id="ed-notes" rows="3" class="input" maxlength="2000" wire:model="dataForm.notes"></textarea></x-field>
      </div>
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="button" class="btn btn-primary" wire:click="saveData">Guardar</button>
    </x-slot:footer>
  </x-modal>

  @include('partials.return-modal', ['needReason' => $me !== $e['submitted_by'], 'action' => 'returnToDraft'])
</div>
