@php
  $V = \App\Livewire\Valuations\Valuations::class;
  $add = Ui::can('VAL_CHANGES', 'add_new');
  $stat = fn ($l, $v, $h = null) => '<div><div class="text-xs dimmed">'.e($l).'</div><div class="font-semibold">'.e($v).'</div>'.($h ? '<div class="text-xs dimmed">'.e($h).'</div>' : '').'</div>';
  $signed = fn ($v) => ((float) $v > 0 ? '+' : '').Ui::num($v, 2);
  $c = $d['contract'];
@endphp
<div>
  @include('partials.val-header', ['current' => 'VAL_CHANGES', 'actions' => $add
    ? '<button type="button" class="btn btn-primary" wire:click="create" '.($d['canCreate'] ? '' : 'disabled').'>'.Ui::icon('plus', 16).' Nueva acta</button>' : null])
  @unless ($p['is_protected'])
    @include('partials.doc-alert', ['color' => 'orange', 'icon' => 'info-circle', 'slotHtml' => 'El presupuesto no está protegido. Protéjalo para tramitar modificaciones: el presupuesto protegido es el contrato original.'])
  @endunless
  @if ($open && $add)<p class="mb-2 text-sm dimmed">El {{ $open['name'] }} {{ $open['status'] === 'DRAFT' ? 'está en borrador' : 'espera aprobación' }}: hasta aprobarla no se crea otra.</p>@endif

  <div class="card mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
    {!! $stat('Contrato original', Ui::money($c['original'], $cur)) !!}
    {!! $stat('Aumentos', Ui::money($c['increases'], $cur)) !!}
    {!! $stat('Disminuciones', Ui::money($c['decreases'], $cur)) !!}
    {!! $stat('Obras extras', Ui::money($c['extras'], $cur)) !!}
    {!! $stat('Contrato modificado', Ui::money($c['subtotal'], $cur), 'Con IVA: '.Ui::money($c['total'], $cur)) !!}
    {!! $stat('Variación', $signed($c['variationPct']).' %', $signed($c['changes']).' en '.$c['orders'].' acta(s) aprobada(s)') !!}
  </div>

  <div class="card overflow-hidden p-0"><div class="overflow-x-auto">
    <table class="tbl min-w-[820px]">
      <thead><tr><th>Acta</th><th>Fecha</th><th>Estado</th><th class="num">Aumentos</th><th class="num">Disminuciones</th><th class="num">Obras extras</th><th class="num">Variación</th></tr></thead>
      <tbody>
        @forelse ($d['orders'] as $o)
          @php $url = route('val.change', ['id' => $p['id'], 'cid' => $o['id']]); @endphp
          <tr wire:key="co-{{ $o['id'] }}" class="clickable" x-data @click="if (!$event.target.closest('a')) Livewire.navigate('{{ $url }}')">
            <td><a href="{{ $url }}" wire:navigate class="font-medium">{{ $o['name'] }}</a><div class="line-clamp-1 text-xs dimmed">{{ $o['title'] }}</div></td>
            <td>{{ Ui::date($o['order_date']) }}</td>
            <td>{!! $V::statusBadge($o['status']) !!}</td>
            <td class="num">{{ Ui::num($o['increases'], 2) }}</td><td class="num">{{ Ui::num($o['decreases'], 2) }}</td><td class="num">{{ Ui::num($o['extras'], 2) }}</td>
            <td class="num font-semibold">{{ $signed($o['net']) }}</td>
          </tr>
        @empty
          <x-empty :cols="7" text="Aún no hay actas de modificación." />
        @endforelse
      </tbody>
    </table>
  </div></div>
  <p class="mt-2 text-xs dimmed">Montos en {{ Ui::SYMBOL[$cur] }}, sin IVA. El presupuesto protegido no cambia: valuaciones y mediciones usan el contrato modificado por las actas aprobadas.</p>

  <x-modal wire:model="createOpen" title="Nueva acta de modificación" width="max-w-2xl">
    @if ($createOpen)
      <div class="space-y-3">
        <div class="grid gap-3 sm:grid-cols-[1fr_180px]">
          <x-field label="Título" for="co-title" error="form.title" required><input id="co-title" class="input" maxlength="200" placeholder="Ej.: Ajustes de fundaciones" wire:model="form.title"></x-field>
          <x-field label="Fecha" for="co-date" error="form.order_date" required><input id="co-date" type="date" class="input" wire:model="form.order_date"></x-field>
        </div>
        <x-field label="Justificación" for="co-reason" error="form.reason" hint="Por qué se modifica la obra (instrucción, cambio de proyecto…)"><textarea id="co-reason" rows="3" class="input" maxlength="4000" wire:model="form.reason"></textarea></x-field>
        <p class="text-xs dimmed">Después se cargan los aumentos y disminuciones de las partidas y las obras extras.</p>
      </div>
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="button" class="btn btn-primary" wire:click="store">Crear</button>
    </x-slot:footer>
  </x-modal>
</div>
