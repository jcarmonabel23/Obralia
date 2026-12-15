@php
  $can = fn ($perm) => Ui::can('VAL_ADVANCES', $perm);
  $stat = fn ($l, $v, $h = null) => '<div><div class="text-xs dimmed">'.e($l).'</div><div class="font-semibold">'.e($v).'</div>'.($h ? '<div class="text-xs dimmed">'.e($h).'</div>' : '').'</div>';
@endphp
<div>
  @include('partials.val-header', ['current' => 'VAL_ADVANCES', 'actions' => $can('add_new') ? '<button type="button" class="btn btn-primary" wire:click="create">'.Ui::icon('plus', 16).' Registrar anticipo</button>' : null])
  <div class="card mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
    {!! $stat('Anticipo pactado', Ui::money($s['agreed'], $cur), Ui::num($s['pct'], 2).' % del contrato sin IVA') !!}
    {!! $stat('Recibido', Ui::money($s['received'], $cur)) !!}
    {!! $stat('Amortizado (valuaciones aprobadas)', Ui::money($s['amortized'], $cur)) !!}
    {!! $stat('Saldo por amortizar', Ui::money($s['balance'], $cur)) !!}
  </div>
  <div class="card mb-4">
    <div class="flex flex-wrap items-end gap-3">
      <x-field label="Anticipo contractual %" for="a-pct" error="terms.advance_pct" class="w-56">
        <input id="a-pct" type="number" step="any" min="0" max="100" class="input num" wire:model.live.debounce.300ms="pct" @disabled(! $can('edit'))>
      </x-field>
      @if ((float) $pct !== (float) $s['pct'])
        <button type="button" class="btn btn-primary mb-px" wire:click="savePct">Guardar</button>
        <button type="button" class="btn btn-default mb-px" wire:click="$set('pct', null)">Descartar</button>
      @endif
    </div>
    <p class="mt-2 text-xs dimmed">Cada valuación amortiza este % de su monto, sin pasar del saldo; la final amortiza todo el saldo. El cambio se aplica a las valuaciones aún no aprobadas; las aprobadas no cambian.</p>
  </div>
  <div class="card overflow-hidden p-0"><div class="overflow-x-auto">
    <table class="tbl min-w-[600px]">
      <thead><tr><th>Fecha</th><th>Referencia</th><th>Notas</th><th class="num">Monto ({{ Ui::SYMBOL[$cur] }})</th><th class="w-20"></th></tr></thead>
      <tbody>
        @forelse ($rows as $r)
          <tr wire:key="a-{{ $r['id'] }}">
            <td>{{ Ui::date($r['received_on']) }}</td><td>{{ $r['reference'] ?? '—' }}</td><td>{{ $r['notes'] }}</td><td class="num">{{ Ui::num($r['amount'], 2) }}</td>
            <td class="text-right whitespace-nowrap">
              @if ($can('edit'))<button type="button" class="btn btn-subtle btn-icon" wire:click="edit('{{ $r['id'] }}')" aria-label="Editar">{!! Ui::icon('pencil', 14) !!}</button>@endif
              @if ($can('delete'))<button type="button" class="btn btn-subtle btn-icon text-red-600" aria-label="Eliminar"
                @click="$store.confirm.ask('Se eliminará este anticipo y se recalcularán las valuaciones abiertas.', () => $wire.remove('{{ $r['id'] }}'), { title: 'Eliminar anticipo', ok: 'Eliminar', danger: true })">{!! Ui::icon('trash', 14) !!}</button>@endif
            </td>
          </tr>
        @empty
          <x-empty :cols="5" text="No hay anticipos registrados." />
        @endforelse
      </tbody>
    </table>
  </div></div>
  <p class="mt-2 text-xs dimmed">Montos en la moneda del contrato y sin IVA. Un anticipo cuenta para las valuaciones con fecha igual o posterior a su recepción.</p>

  <x-modal wire:model="editOpen" :title="$editingId ? 'Editar anticipo' : 'Registrar anticipo'">
    @if ($editOpen)
      <div class="space-y-3">
        <div class="grid gap-3 sm:grid-cols-2">
          <x-field label="Recibido el" for="a-date" error="form.received_on" required><input id="a-date" type="date" class="input" wire:model="form.received_on"></x-field>
          <x-field :label="'Monto ('.Ui::SYMBOL[$cur].', sin IVA)'" for="a-amount" error="form.amount" required><input id="a-amount" type="number" step="0.01" min="0.01" class="input num" wire:model="form.amount"></x-field>
        </div>
        <x-field label="Referencia" for="a-ref" error="form.reference"><input id="a-ref" class="input" maxlength="60" placeholder="Nº de transferencia o cheque" wire:model="form.reference"></x-field>
        <x-field label="Notas" for="a-notes" error="form.notes"><input id="a-notes" class="input" maxlength="1000" wire:model="form.notes"></x-field>
      </div>
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="button" class="btn btn-primary" wire:click="save">Guardar</button>
    </x-slot:footer>
  </x-modal>
</div>
