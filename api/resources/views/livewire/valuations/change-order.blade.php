@php
  $V = \App\Livewire\Valuations\Valuations::class;
  $can = fn ($perm) => Ui::can('VAL_CHANGES', $perm);
  $dirty = count($edits) > 0;
  $s = $d['summary'];
  $signed = fn ($v) => ((float) $v > 0 ? '+' : '').Ui::num($v, 2);
  $btn = fn ($cls, $icon, $label, $attrs) => '<button type="button" class="btn '.$cls.'" '.$attrs.'>'.Ui::icon($icon, 16).' '.e($label).'</button>';
  $ops = '';
  if ($editable) $ops .= $btn('btn-default', 'pencil', 'Datos del acta', 'wire:click="openData"');
  if ($editable) $ops .= $btn('btn-primary', 'send', 'Enviar a aprobación', 'wire:click="submit" '.($dirty ? 'disabled title="Guarde las variaciones primero"' : ''));
  if ($o['status'] === 'SUBMITTED' && ($can('approve') || ($can('edit') && $me === $o['submitted_by']))) $ops .= $btn('btn-default', 'arrow-back-up', 'Devolver a borrador', 'wire:click="openReturn"');
  if ($o['status'] === 'SUBMITTED' && $can('approve')) $ops .= $btn('btn-primary', 'check', 'Aprobar', 'wire:click="approve" '.($mine ? 'disabled title="Quien elabora o envía el acta no la aprueba"' : ''));
  if ($o['status'] === 'DRAFT' && $can('delete')) $ops .= '<button type="button" class="btn btn-default btn-icon" aria-label="Eliminar acta" x-data @click="$store.confirm.ask(\'Se borran sus variaciones y sus obras extras con su análisis de precio.\', () => $wire.destroy(), { title: \'Eliminar el '.e($o['name']).'\', ok: \'Eliminar\', danger: true })">'.Ui::icon('trash', 16).'</button>';
  if ($can('download')) $ops .= view('partials.download-menu', ['links' => [
    'Acta (PDF)' => route('val.export', ['what' => 'change', 'id' => $p['id'], 'vid' => $o['id'], 'format' => 'pdf']),
    'Acta (Excel)' => route('val.export', ['what' => 'change', 'id' => $p['id'], 'vid' => $o['id'], 'format' => 'xlsx']),
  ]])->render();
  $seg = fn ($val, $cur) => 'rounded px-3 py-1 '.($cur === $val ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed');
  $line = fn ($label, $v, $bold = false, $sign = false) => '<tr class="'.($bold ? 'font-bold' : '').'"><td class="py-0.5">'.e($label).'</td><td class="num py-0.5">'.e($sign ? $signed($v) : Ui::num($v, 2)).'</td></tr>';
@endphp
<div>
  @include('partials.val-header', ['actions' => null, 'current' => 'VAL_CHANGES', 'back' => ['Modificaciones de la obra', route('val.changes', $p['id'])]])

  <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
    <div>
      <div class="flex flex-wrap items-center gap-2">
        <h2 class="text-lg font-semibold">{{ $o['name'] }}</h2>{!! $V::statusBadge($o['status']) !!}
        <span class="text-sm dimmed">{{ $o['title'] }} · {{ Ui::date($o['order_date']) }}</span>
      </div>
      <p class="mt-1 text-xs dimmed">{{ \App\Livewire\Valuations\ChangeOrder::people($o) }}</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">{!! $ops !!}</div>
  </div>
  @if ($o['reason'])<p class="mb-3 text-sm"><b>Justificación:</b> {{ $o['reason'] }}</p>@endif
  @if ($o['return_reason'] && $o['status'] === 'DRAFT')
    @include('partials.doc-alert', ['color' => 'orange', 'slotHtml' => '<b>Devuelta a borrador.</b> '.e($o['return_reason'])])
  @endif
  @include('partials.doc-problem')
  @if ($belowValued > 0 && ! $problem && $o['status'] !== 'APPROVED')
    @include('partials.doc-alert', ['color' => 'red', 'icon' => 'alert-triangle', 'slotHtml' => $belowValued.' partida(s) quedarían por debajo de lo ya valuado (en rojo). Así no se puede enviar.'])
  @endif

  <div class="grid gap-4 xl:grid-cols-3">
    <div class="space-y-4 xl:col-span-2">
      <div class="card">
        <div class="mb-2 flex items-center justify-between gap-2">
          <h3 class="text-base font-semibold">Obras extras de esta acta</h3>
          @if ($editable)<button type="button" class="btn btn-light btn-sm" wire:click="openExtra">{!! Ui::icon('plus', 14) !!} Agregar obra extra</button>@endif
        </div>
        @if (empty($extras))
          <p class="text-sm dimmed">Sin obras extras. Son partidas que no están en el contrato, con su propio precio.</p>
        @else
          <div class="overflow-x-auto"><table class="tbl min-w-[700px] text-xs">
            <thead><tr><th class="w-11">Nº</th><th>Descripción</th><th>Und.</th><th class="num">Precio</th><th class="num">Cantidad</th><th class="num">Monto</th><th class="w-24"></th></tr></thead>
            <tbody>
              @foreach ($extras as $r)
                <tr wire:key="ex-{{ $r['id'] }}">
                  <td class="mono">{{ $r['number'] }}</td>
                  <td><div class="line-clamp-2">{{ $r['description'] }}</div>@if ($r['code'])<div class="dimmed">{{ $r['code'] }} · con análisis de precio</div>@endif</td>
                  <td>{{ $r['unit_code'] }}</td><td class="num">{{ Ui::num($r['unit_price'], 2) }}</td><td class="num">{{ Ui::num($r['change'], 2) }}</td><td class="num">{{ Ui::num($r['amount'], 2) }}</td>
                  <td class="whitespace-nowrap text-right">
                    <button type="button" class="btn btn-subtle btn-icon" aria-label="Ver análisis de precio" wire:click="showApu('{{ $r['id'] }}')">{!! Ui::icon('eye', 14) !!}</button>
                    @if ($editable)
                      <button type="button" class="btn btn-subtle btn-icon" aria-label="Editar obra extra" wire:click="openExtra('{{ $r['id'] }}')">{!! Ui::icon('pencil', 14) !!}</button>
                      <button type="button" class="btn btn-subtle btn-icon text-red-600" aria-label="Quitar obra extra"
                        @click="$store.confirm.ask('Se quita la obra extra con su análisis de precio.', () => $wire.removeExtra('{{ $r['id'] }}'), { title: 'Quitar obra extra', ok: 'Quitar', danger: true })">{!! Ui::icon('trash', 14) !!}</button>
                    @endif
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table></div>
        @endif
      </div>

      <div>
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
          <div class="flex flex-wrap items-center gap-2">
            <h3 class="mr-1 text-base font-semibold">Aumentos y disminuciones</h3>
            <div class="flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700">
              @foreach (['changed' => 'Con variación', 'all' => 'Todas'] as $val => $l)<button type="button" wire:click="$set('filter', '{{ $val }}')" class="{{ $seg($val, $filter) }}">{{ $l }}</button>@endforeach
            </div>
            <input type="search" class="input input-sm w-48" placeholder="Buscar partida…" aria-label="Buscar partida" wire:model.live.debounce.400ms="search">
          </div>
          @if ($dirty)
            <div class="flex items-center gap-2">
              <span class="text-sm dimmed">{{ count($edits) }} cambio(s) sin guardar</span>
              <button type="button" class="btn btn-default btn-sm" wire:click="discard">Descartar</button>
              <button type="button" class="btn btn-primary btn-sm" wire:click="saveChanges">Guardar variaciones</button>
            </div>
          @endif
        </div>
        <div class="card overflow-hidden p-0"><div class="overflow-x-auto">
          <table class="tbl min-w-[900px] text-xs">
            <thead><tr><th class="w-11">Nº</th><th class="min-w-[220px]">Partida</th><th class="num">Precio</th><th class="num">Contratado</th><th class="num">Valuado</th><th class="num w-36">Variación</th><th class="num">Nueva cantidad</th><th class="num">Monto</th></tr></thead>
            <tbody>
              @forelse ($rows as $r)
                @if ($r['row_type'] === 'CHAPTER')
                  <tr wire:key="cr-{{ $r['id'] }}"><td class="mono font-semibold">{{ $r['number'] }}</td><td colspan="7" class="font-semibold">{{ $r['description'] }}</td></tr>
                @else
                  @php
                    $ch = $edits[$r['id']] ?? (float) $r['change'];
                    $after = (float) $r['contracted'] + $ch;
                    $below = $after < (float) $r['valued'] - 1e-9 || $after < 0;
                    $amount = isset($edits[$r['id']]) ? round($ch * (float) $r['unit_price'], 2) : (float) $r['amount'];
                  @endphp
                  <tr wire:key="cr-{{ $r['id'] }}">
                    <td class="mono">{{ $r['number'] }}</td>
                    <td><div class="line-clamp-2" title="{{ $r['description'] }}">{{ $r['description'] }}</div>
                      <div class="dimmed">{{ $r['unit_code'] }}{{ ($r['origin'] ?? null) === 'EXTRA' ? ' · obra extra del acta Nº '.$r['change_order_number'] : '' }}</div></td>
                    <td class="num">{{ Ui::num($r['unit_price'], 2) }}</td>
                    <td class="num">{{ Ui::num($r['contracted'], 2) }}</td>
                    <td class="num">{{ (float) $r['valued'] ? Ui::num($r['valued'], 2) : '' }}</td>
                    <td class="num">
                      @if ($editable)
                        <input type="number" step="any" placeholder="0" @class(['input input-sm num w-28 ml-auto', 'border-red-500 text-red-600' => $below]) aria-label="Variación de la partida {{ $r['number'] }}" wire:model.blur="qty.{{ $r['id'] }}">
                      @elseif ($ch)
                        <b>{{ $signed($ch) }}</b>
                      @endif
                    </td>
                    <td @class(['num', 'font-semibold text-red-600' => $below])>{{ Ui::num($after, 2) }}</td>
                    <td class="num">{{ $amount ? $signed($amount) : '' }}</td>
                  </tr>
                @endif
              @empty
                <x-empty :cols="8" :text="$filter === 'changed' ? 'Sin aumentos ni disminuciones. Elija «Todas» para cargarlos.' : 'Sin partidas con ese filtro.'" />
              @endforelse
            </tbody>
          </table>
        </div></div>
        <p class="mt-2 text-xs dimmed">Variación positiva = aumento; negativa = disminución. Precios del contrato, sin IVA. «Valuado» incluye la valuación abierta.</p>
      </div>
    </div>

    <div>
      <div class="card">
        <h3 class="mb-2 text-base font-semibold">Contrato ({{ Ui::SYMBOL[$cur] }}, sin IVA)</h3>
        <table class="w-full text-sm">
          {!! $line('Contrato original', $s['original']) !!}
          {!! $line('Actas aprobadas anteriores', $s['previousChanges'], false, true) !!}
          {!! $line('Contrato antes de esta acta', $s['before'], true) !!}
          <tr><td colspan="2"><hr class="my-1 border-zinc-200 dark:border-zinc-700"></td></tr>
          {!! $line('Aumentos', $s['increases'], false, true) !!}
          {!! $line('Disminuciones', $s['decreases'], false, true) !!}
          {!! $line('Obras extras', $s['extras'], false, true) !!}
          {!! $line('Variación de esta acta', $s['net'], true, true) !!}
          <tr><td colspan="2"><hr class="my-1 border-zinc-200 dark:border-zinc-700"></td></tr>
          {!! $line('Contrato modificado', $s['after'], true) !!}
        </table>
        <p class="mt-2 text-xs dimmed">{{ $signed($s['variationPct']) }} % sobre el contrato original. Al aprobar el acta, valuaciones y mediciones toman las nuevas cantidades.</p>
      </div>
    </div>
  </div>

  <x-modal wire:model="dataOpen" :title="'Datos del '.$o['name']" width="max-w-2xl">
    @if ($dataOpen)
      <div class="space-y-3">
        <div class="grid gap-3 sm:grid-cols-[1fr_180px]">
          <x-field label="Título" for="cd-title" error="dataForm.title" required><input id="cd-title" class="input" maxlength="200" wire:model="dataForm.title"></x-field>
          <x-field label="Fecha" for="cd-date" error="dataForm.order_date" required><input id="cd-date" type="date" class="input" wire:model="dataForm.order_date"></x-field>
        </div>
        <x-field label="Justificación" for="cd-reason" error="dataForm.reason"><textarea id="cd-reason" rows="3" class="input" maxlength="4000" wire:model="dataForm.reason"></textarea></x-field>
        <x-field label="Observaciones" for="cd-notes" error="dataForm.notes"><textarea id="cd-notes" rows="2" class="input" maxlength="2000" wire:model="dataForm.notes"></textarea></x-field>
      </div>
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="button" class="btn btn-primary" wire:click="saveData">Guardar</button>
    </x-slot:footer>
  </x-modal>

  <x-modal wire:model="extraOpen" :title="$extraId ? 'Editar obra extra' : 'Agregar obra extra'" width="max-w-4xl">
    @if ($extraOpen)
      <div class="space-y-3">
        @unless ($extraId)
          <div class="flex w-fit rounded-md bg-zinc-100 p-0.5 text-sm dark:bg-zinc-700">
            @foreach (['book' => 'De la base de precios (con análisis)', 'manual' => 'Precio convenido'] as $val => $l)<button type="button" wire:click="$set('extraMode', '{{ $val }}')" class="{{ $seg($val, $extraMode) }}">{{ $l }}</button>@endforeach
          </div>
        @endunless
        @if (! $extraId && $extraMode === 'book')
          <x-field label="Buscar en la base de precios de la obra" for="ex-q" error="extra.template">
            <input id="ex-q" type="search" class="input" placeholder="Código o descripción…" wire:model.live.debounce.300ms="tplQ">
          </x-field>
          <div class="max-h-64 overflow-y-auto rounded-md border border-zinc-200 dark:border-zinc-700">
            <table class="tbl text-xs">
              <tbody>
                @forelse ($templates as $t)
                  <tr wire:key="tp-{{ $t['id'] }}" @class(['clickable', 'bg-ocre-50 dark:bg-zinc-700/60' => $tplId === $t['id']]) wire:click="$set('tplId', '{{ $t['id'] }}')">
                    <td class="mono w-28">{{ $t['code'] }}</td><td>{{ $t['description'] }}</td><td class="w-16">{{ $t['unit_code'] }}</td>
                  </tr>
                @empty
                  <x-empty :cols="3" text="Sin resultados. La obra necesita una base de precios." />
                @endforelse
              </tbody>
            </table>
          </div>
          <p class="text-xs dimmed">Se copia su análisis y se calcula con los porcentajes, la tasa y los precios de insumos de la obra.</p>
        @else
          <div class="grid gap-3 sm:grid-cols-[1fr_120px]">
            <x-field label="Descripción" for="ex-desc" error="extra.description" required><textarea id="ex-desc" rows="2" class="input" maxlength="2000" wire:model="extra.description"></textarea></x-field>
            <x-field label="Unidad" for="ex-unit" error="extra.unit_code"><input id="ex-unit" class="input uppercase" maxlength="20" wire:model="extra.unit_code"></x-field>
          </div>
        @endif
        <div class="grid gap-3 sm:grid-cols-2">
          <x-field label="Cantidad" for="ex-qty" error="extra.quantity" required><input id="ex-qty" type="number" step="any" min="0" class="input num" wire:model="extra.quantity"></x-field>
          <x-field :label="'Precio unitario ('.Ui::SYMBOL[$cur].', sin IVA)'" for="ex-price" error="extra.unit_price" :required="$extraMode === 'manual'"
            :hint="$extraMode === 'book' ? 'Vacío: el del análisis' : 'Precio convenido con el contratante'"><input id="ex-price" type="number" step="0.01" min="0" class="input num" wire:model="extra.unit_price"></x-field>
        </div>
      </div>
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="button" class="btn btn-primary" wire:click="saveExtra">Guardar</button>
    </x-slot:footer>
  </x-modal>

  <x-modal wire:model="apuOpen" title="Análisis de precio" width="max-w-6xl">
    @if ($apu)
      @php $a = $apu['apu']; @endphp
      <div class="grid gap-4 lg:grid-cols-3">
        <div class="lg:col-span-2">
          <p class="mb-3 text-sm">{{ $apu['item']['description'] }}</p>
          @if (count($a['materials']) + count($a['equipment']) + count($a['labor']) === 0)
            <p class="text-sm dimmed">Sin análisis: la obra extra tiene precio convenido.</p>
          @else
            @include('partials.apu-tables', ['a' => $a, 'cur' => $cur])
          @endif
        </div>
        <div>@include('partials.apu-summary', ['a' => $a, 'cur' => $cur, 'unit' => $apu['item']['unit_code'], 'extra' => null])</div>
      </div>
    @endif
  </x-modal>

  @include('partials.return-modal', ['needReason' => $me !== $o['submitted_by'], 'action' => 'returnToDraft'])
</div>
