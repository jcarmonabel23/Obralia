@php
  $V = \App\Livewire\Valuations\Valuations::class;
  $add = Ui::can('VAL_VALUATIONS', 'add_new');
  $stat = fn ($l, $v, $h = null) => '<div><div class="text-xs dimmed">'.e($l).'</div><div class="font-semibold">'.e($v).'</div>'.($h ? '<div class="text-xs dimmed">'.e($h).'</div>' : '').'</div>';
  $c = $d['contract'];
  $a = $d['advance'];
@endphp
<div>
  @include('partials.val-header', ['current' => 'VAL_VALUATIONS', 'actions' => $add
    ? '<button type="button" class="btn btn-primary" wire:click="create" '.($d['canCreate'] ? '' : 'disabled').'>'.Ui::icon('plus', 16).' Nueva valuación</button>' : null])
  @unless ($p['is_protected'])
    <div class="mb-3 flex items-center gap-2 rounded-md border border-orange-200 bg-orange-50 px-3 py-2 text-sm text-orange-900 dark:border-orange-900 dark:bg-orange-950/40 dark:text-orange-200">
      {!! Ui::icon('info-circle', 16) !!} El presupuesto no está protegido. Protéjalo (en el presupuesto, quien tenga «Configurar») para poder valuar: los precios de la valuación son los del presupuesto.
    </div>
  @endunless
  @if ($open && $add)<p class="mb-2 text-sm dimmed">La {{ $open['title'] }} {{ $open['status'] === 'DRAFT' ? 'está en borrador' : 'espera aprobación' }}: hasta aprobarla no se crea otra.</p>@endif
  @if ($final)<p class="mb-2 text-sm dimmed">La obra ya tiene su valuación final.</p>@endif

  <div class="card mb-4">
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
      {!! $stat('Contrato sin IVA', Ui::money($c['subtotal'], $cur), (float) $c['changes'] ? 'Original '.Ui::money($c['original'], $cur).' · modificaciones '.Ui::money($c['changes'], $cur) : 'Con IVA: '.Ui::money($c['total'], $cur)) !!}
      {!! $stat('Valuado (aprobado)', Ui::money($c['valued'], $cur), Ui::num($c['valuedPct'], 2).' % del contrato') !!}
      {!! $stat('Por valuar', Ui::money($c['remaining'], $cur)) !!}
      {!! $stat('Anticipo ('.Ui::num($a['pct'], 2).' %)', Ui::money($a['balance'], $cur).' por amortizar', 'Recibido '.Ui::money($a['received'], $cur).' · amortizado '.Ui::money($a['amortized'], $cur)) !!}
    </div>
    <div class="mt-3 h-1.5 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700" role="progressbar" aria-label="Avance financiero aprobado" aria-valuenow="{{ (float) $c['valuedPct'] }}">
      <div class="h-full rounded-full bg-ocre-600" style="width: {{ min(100, max(0, (float) $c['valuedPct'])) }}%"></div>
    </div>
  </div>

  <div class="card overflow-hidden p-0"><div class="overflow-x-auto">
    <table class="tbl min-w-[760px]">
      <thead><tr><th>Valuación</th><th>Período</th><th>Fecha</th><th>Estado</th><th class="num">Monto valuado</th><th class="num">Amortización</th><th class="num">A pagar</th></tr></thead>
      <tbody>
        @forelse ($d['valuations'] as $v)
          <tr wire:key="v-{{ $v['id'] }}" class="clickable" x-data @click="if (!$event.target.closest('a')) Livewire.navigate('{{ route('val.valuation', ['id' => $p['id'], 'vid' => $v['id']]) }}')">
            <td><a href="{{ route('val.valuation', ['id' => $p['id'], 'vid' => $v['id']]) }}" wire:navigate class="font-medium">{{ $v['title'] }}</a>@if ($v['is_final']) <x-badge>Final</x-badge>@endif</td>
            <td class="whitespace-nowrap">{{ Ui::date($v['period_start']) }} – {{ Ui::date($v['period_end']) }}</td>
            <td>{{ Ui::date($v['valuation_date']) }}</td>
            <td>{!! $V::statusBadge($v['status']) !!}</td>
            <td class="num">{{ Ui::num($v['gross'], 2) }}</td><td class="num">{{ Ui::num($v['amortization'], 2) }}</td><td class="num font-semibold">{{ Ui::num($v['payable'], 2) }}</td>
          </tr>
        @empty
          <x-empty :cols="7" text="Aún no hay valuaciones." />
        @endforelse
      </tbody>
    </table>
  </div></div>
  <p class="mt-2 text-xs dimmed">Montos en {{ Ui::SYMBOL[$cur] }}. «A pagar» = neto + IVA − retenciones.</p>

  <x-modal wire:model="createOpen" title="Nueva valuación">
    @if ($createOpen)
      <div class="space-y-3">
        <div class="grid gap-3 sm:grid-cols-2">
          <x-field label="Desde" for="v-start" error="form.period_start" hint="Vacío: el día siguiente a la anterior"><input id="v-start" type="date" class="input" wire:model="form.period_start"></x-field>
          <x-field label="Hasta" for="v-end" error="form.period_end" hint="Vacío: hoy"><input id="v-end" type="date" class="input" wire:model="form.period_end"></x-field>
        </div>
        <x-field label="Texto alterno (opcional)" for="v-label" error="form.label" hint="Se imprime en lugar del número, p. ej. «Val. Última»"><input id="v-label" class="input" maxlength="40" wire:model="form.label"></x-field>
        <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" class="h-4 w-4 accent-ocre-700" wire:model="form.is_final"> Valuación final: amortiza todo el saldo del anticipo</label>
        <p class="text-xs dimmed">Se copian las retenciones de la obra y el % de anticipo. Las cantidades se cargan después, a mano o desde las mediciones aprobadas.</p>
      </div>
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="button" class="btn btn-primary" wire:click="store">Crear</button>
    </x-slot:footer>
  </x-modal>
</div>
