@php
  $can = fn ($perm) => Ui::can('PRJ_MEASUREMENTS', $perm);
  $q = array_filter(['budget_item_id' => $item ?: null, 'status' => $status === 'all' ? null : $status]);
  $actions = ($can('add_new') ? '<button type="button" class="btn btn-primary" wire:click="create">'.Ui::icon('plus', 16).' Nueva medición</button>' : '')
    .($can('download') ? view('partials.download-menu', ['links' => [
      'PDF' => route('val.export', ['what' => 'measurements', 'id' => $p['id'], 'format' => 'pdf'] + $q),
      'Excel' => route('val.export', ['what' => 'measurements', 'id' => $p['id'], 'format' => 'xlsx'] + $q),
    ]])->render() : '');
  $seg = fn ($v, $cur) => 'rounded px-3 py-1 '.($cur === $v ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed');
  $dim = fn ($v) => $v === null ? '' : Ui::num($v, 2);
@endphp
<div>
  @include('partials.val-header', ['current' => 'PRJ_MEASUREMENTS'])
  <div class="mb-3 flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700 w-fit">
    <button type="button" wire:click="$set('tab', 'list')" class="{{ $seg('list', $tab) }}">Mediciones ({{ count($d['rows']) }})</button>
    <button type="button" wire:click="$set('tab', 'summary')" class="{{ $seg('summary', $tab) }}">Resumen por partida</button>
  </div>

  @if ($tab === 'list')
    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
      <div class="flex flex-wrap items-center gap-2">
        <select class="input input-sm w-[360px] max-w-full" wire:model.live="item" aria-label="Partida">
          <option value="">Todas las partidas</option>
          @foreach ($items as $r)<option value="{{ $r['id'] }}">{{ $r['number'] }} · {{ \Illuminate\Support\Str::limit($r['description'], 80) }}</option>@endforeach
        </select>
        <div class="flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700">
          @foreach (['all' => 'Todas', 'DRAFT' => 'Por aprobar', 'APPROVED' => 'Aprobadas'] as $v => $l)<button type="button" wire:click="$set('status', '{{ $v }}')" class="{{ $seg($v, $status) }}">{{ $l }}</button>@endforeach
        </div>
      </div>
      @if ($approver && count($sel))
        <div class="flex flex-wrap items-center gap-2">
          <span class="text-sm dimmed">{{ count($sel) }} seleccionada(s)</span>
          <span @if ($ownSelected) title="No puede aprobar mediciones que usted cargó" @endif>
            <button type="button" class="btn btn-primary btn-sm" wire:click="bulk('approve')" @disabled(! count($toApprove) || $ownSelected)>{!! Ui::icon('check', 14) !!} Aprobar ({{ count($toApprove) }})</button>
          </span>
          <button type="button" class="btn btn-default btn-sm" wire:click="bulk('unapprove')" @disabled(! count($toUnapprove))>{!! Ui::icon('x', 14) !!} Quitar aprobación ({{ count($toUnapprove) }})</button>
        </div>
      @endif
    </div>
    <div class="card overflow-hidden p-0"><div class="overflow-x-auto">
      <table class="tbl min-w-[980px]">
        <thead><tr>
          @if ($approver)<th class="w-9"><input type="checkbox" class="h-4 w-4 accent-ocre-700" aria-label="Seleccionar todas" @checked(count($rows) && count($sel) === count($rows)) wire:click="toggleAll($event.target.checked)"></th>@endif
          <th>Fecha</th><th>Partida</th><th>Descripción</th><th class="num">Largo</th><th class="num">Ancho</th><th class="num">Alto</th><th class="num">Veces</th><th class="num">Cantidad</th><th>Estado</th><th class="w-20"></th>
        </tr></thead>
        <tbody>
          @forelse ($rows as $m)
            <tr wire:key="m-{{ $m['id'] }}">
              @if ($approver)<td><input type="checkbox" class="h-4 w-4 accent-ocre-700" aria-label="Seleccionar" value="{{ $m['id'] }}" wire:model.live="selected"></td>@endif
              <td class="whitespace-nowrap">{{ Ui::date($m['measured_on']) }}</td>
              <td class="max-w-[280px]"><div class="line-clamp-2 text-xs" title="{{ $m['item_description'] }}"><b class="mono">{{ $number[$m['budget_item_id']] ?? '' }}</b> {{ $m['item_description'] }}</div></td>
              <td>{{ $m['description'] }}<div class="text-xs dimmed">{{ $m['created_by_name'] }}</div></td>
              <td class="num">{{ $dim($m['length']) }}</td><td class="num">{{ $dim($m['width']) }}</td><td class="num">{{ $dim($m['height']) }}</td>
              <td class="num">{{ (float) $m['times'] !== 1.0 ? Ui::num($m['times'], 2) : '' }}</td>
              <td @class(['num font-semibold whitespace-nowrap', 'text-red-600' => (float) $m['quantity'] < 0])>{{ Ui::num($m['quantity'], 2) }} <span class="text-xs font-normal dimmed">{{ $m['unit_code'] }}</span></td>
              <td>
                {!! $m['status'] === 'APPROVED' ? Ui::badge('Aprobada', 'teal') : Ui::badge('Por aprobar', 'yellow') !!}
                @if ($m['valuation_number'])<div class="text-xs dimmed">En {{ $m['valuation_label'] ?? 'Val. Nº '.$m['valuation_number'] }}</div>@endif
              </td>
              <td class="text-right whitespace-nowrap">
                @if ($m['status'] === 'DRAFT' && $can('edit'))<button type="button" class="btn btn-subtle btn-icon" wire:click="edit('{{ $m['id'] }}')" aria-label="Editar">{!! Ui::icon('pencil', 14) !!}</button>@endif
                @if ($m['status'] === 'DRAFT' && $can('delete'))<button type="button" class="btn btn-subtle btn-icon text-red-600" aria-label="Eliminar"
                  @click="$store.confirm.ask('Se eliminará esta medición.', () => $wire.remove('{{ $m['id'] }}'), { title: 'Eliminar medición', ok: 'Eliminar', danger: true })">{!! Ui::icon('trash', 14) !!}</button>@endif
              </td>
            </tr>
          @empty
            <x-empty :cols="$approver ? 11 : 10" text="Sin mediciones con ese filtro." />
          @endforelse
        </tbody>
      </table>
    </div></div>
    <p class="mt-2 text-xs dimmed">Cantidad = largo × ancho × alto (las dimensiones cargadas) × veces. Una cantidad negativa descuenta (vanos, por ejemplo). Solo las aprobadas pasan a una valuación, y las aprueba otra persona.</p>
  @else
    <div class="card overflow-hidden p-0"><div class="overflow-x-auto">
      <table class="tbl min-w-[860px]">
        <thead><tr><th class="w-12">Nº</th><th>Partida</th><th>Und.</th><th class="num">Contratado</th><th class="num">Medido (aprobado)</th><th class="num">% medido</th><th class="num">Por aprobar</th><th class="num">Valuado</th></tr></thead>
        <tbody>
          @foreach ($d['summary'] as $r)
            @if ($r['row_type'] === 'CHAPTER')
              <tr wire:key="s-{{ $r['id'] }}"><td class="mono font-semibold">{{ $r['number'] }}</td><td colspan="7" class="font-semibold">{{ $r['description'] }}</td></tr>
            @else
              <tr wire:key="s-{{ $r['id'] }}" @class(['clickable' => $r['count']]) @if ($r['count']) wire:click="pick('{{ $r['id'] }}')" @endif>
                <td class="mono">{{ $r['number'] }}</td><td><div class="line-clamp-1">{{ $r['description'] }}</div></td><td>{{ $r['unit_code'] }}</td>
                <td class="num">{{ Ui::num($r['budget'], 2) }}</td>
                <td class="num">{{ (float) $r['approved'] ? Ui::num($r['approved'], 2) : '' }}</td>
                <td @class(['num', 'text-red-600' => (float) $r['pct'] > 100])>{{ (float) $r['approved'] && $r['pct'] !== null ? Ui::num($r['pct'], 1).' %' : '' }}</td>
                <td class="num">{{ (float) $r['draft'] ? Ui::num($r['draft'], 2) : '' }}</td>
                <td class="num">{{ (float) $r['valued'] ? Ui::num($r['valued'], 2) : '' }}</td>
              </tr>
            @endif
          @endforeach
        </tbody>
      </table>
    </div></div>
    <p class="mt-2 text-xs dimmed">Haga clic en una partida con mediciones para verlas.</p>
  @endif

  <x-modal wire:model="editOpen" :title="$editingId ? 'Editar medición' : 'Nueva medición'" width="max-w-2xl">
    @if ($editOpen)
      <div class="space-y-3">
        <x-field label="Partida" for="m-item" error="form.budget_item_id" required>
          <select id="m-item" class="input" wire:model.live="form.budget_item_id">
            <option value="">Elija la partida…</option>
            @foreach ($items as $r)<option value="{{ $r['id'] }}">{{ $r['number'] }} · {{ \Illuminate\Support\Str::limit($r['description'], 90) }}</option>@endforeach
          </select>
        </x-field>
        @if ($it)<p class="text-xs dimmed">Contratado {{ Ui::num($it['budget'], 2) }} {{ $it['unit_code'] }} · medido y aprobado {{ Ui::num($it['approved'], 2) }} · por aprobar {{ Ui::num($it['draft'], 2) }}</p>@endif
        <div class="grid gap-3 sm:grid-cols-2">
          <x-field label="Fecha" for="m-date" error="form.measured_on" required><input id="m-date" type="date" class="input" wire:model="form.measured_on"></x-field>
          <x-field label="Descripción" for="m-desc" error="form.description"><input id="m-desc" class="input" maxlength="300" placeholder="Eje, nivel, ambiente…" wire:model="form.description"></x-field>
        </div>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
          @foreach (['length' => 'Largo', 'width' => 'Ancho', 'height' => 'Alto'] as $k => $l)
            <x-field :label="$l" :for="'m-'.$k" :error="'form.'.$k"><input id="m-{{ $k }}" type="number" step="any" class="input num" wire:model.live.debounce.300ms="form.{{ $k }}"></x-field>
          @endforeach
          <x-field label="Veces" for="m-times" error="form.times" hint="Negativo descuenta"><input id="m-times" type="number" step="any" class="input num" wire:model.live.debounce.300ms="form.times"></x-field>
        </div>
        @php $hasDims = collect(['length', 'width', 'height'])->contains(fn ($k) => ($form[$k] ?? '') !== '' && $form[$k] !== null); @endphp
        <x-field label="O la cantidad directa" for="m-qty" error="form.quantity" hint="Si no usa dimensiones" class="w-56">
          <input id="m-qty" type="number" step="any" class="input num" wire:model.live.debounce.300ms="form.quantity" @disabled($hasDims)>
        </x-field>
        <p class="text-sm">Cantidad: <b>{{ $total === null ? '—' : Ui::num($total, 4) }}</b> {{ $it['unit_code'] ?? '' }}</p>
      </div>
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      @unless ($editingId)<button type="button" class="btn btn-light" wire:click="save(true)" @disabled(! ($form['budget_item_id'] ?? null) || ! $total)>Guardar y otra</button>@endunless
      <button type="button" class="btn btn-primary" wire:click="save" @disabled(! ($form['budget_item_id'] ?? null) || ! $total)>Guardar</button>
    </x-slot:footer>
  </x-modal>
</div>
