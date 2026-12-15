@php
  $V = \App\Livewire\Valuations\Valuations::class;
  $M = \App\Livewire\Valuations\Escalations::METHODS;
  $add = Ui::can('ESC_ESCALATIONS', 'add_new');
  $stat = fn ($l, $v, $h = null) => '<div><div class="text-xs dimmed">'.e($l).'</div><div class="font-semibold">'.e($v).'</div>'.($h ? '<div class="text-xs dimmed">'.e($h).'</div>' : '').'</div>';
  $signed = fn ($v) => ((float) $v > 0 ? '+' : '').Ui::num($v, 2);
@endphp
<div>
  @include('partials.val-header', ['current' => 'ESC_ESCALATIONS', 'actions' => $add
    ? '<button type="button" class="btn btn-primary" wire:click="create" '.($free ? '' : 'disabled').'>'.Ui::icon('plus', 16).' Nueva reconsideración</button>' : null])
  @if (empty($d['valuations']))
    @include('partials.doc-alert', ['color' => 'blue', 'icon' => 'info-circle', 'slotHtml' => 'La obra aún no tiene valuaciones aprobadas. Solo se reconsidera el precio de lo ya valuado.'])
  @endif

  <div class="card mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
    {!! $stat('Reconsiderado (aprobado)', Ui::money($d['totals']['approved'], $cur)) !!}
    {!! $stat('En trámite', Ui::money($d['totals']['pending'], $cur)) !!}
    {!! $stat('Valuaciones aprobadas', (string) count($d['valuations'])) !!}
    {!! $stat('Métodos disponibles', implode(' · ', array_map(fn ($m) => $M[$m][1], $d['methods'])), $cur === 'USD' ? 'El diferencial cambiario aplica a contratos en Bs.' : null) !!}
  </div>

  <div class="card overflow-hidden p-0"><div class="overflow-x-auto">
    <table class="tbl min-w-[860px]">
      <thead><tr><th>Reconsideración</th><th>Método</th><th>Valuación</th><th>Fecha</th><th>Estado</th><th class="num">Valuado</th><th class="num">A reconocer</th></tr></thead>
      <tbody>
        @forelse ($d['escalations'] as $e)
          @php $url = route('esc.escalation', ['id' => $p['id'], 'eid' => $e['id']]); @endphp
          <tr wire:key="es-{{ $e['id'] }}" class="clickable" x-data @click="if (!$event.target.closest('a')) Livewire.navigate('{{ $url }}')">
            <td><a href="{{ $url }}" wire:navigate class="font-medium">{{ $e['name'] }}</a></td>
            <td>{{ $M[$e['method']][0] }}</td>
            <td>{{ $e['valuation']['name'] ?? '' }}<div class="text-xs dimmed">{{ Ui::date($e['valuation']['period_start'] ?? null) }} al {{ Ui::date($e['valuation']['period_end'] ?? null) }}</div></td>
            <td>{{ Ui::date($e['escalation_date']) }}</td>
            <td>{!! $V::statusBadge($e['status']) !!}</td>
            <td class="num">{{ Ui::num($e['valued'], 2) }}</td><td class="num font-semibold">{{ $signed($e['variation']) }}</td>
          </tr>
        @empty
          <x-empty :cols="7" text="Aún no hay reconsideraciones." />
        @endforelse
      </tbody>
    </table>
  </div></div>
  <p class="mt-2 text-xs dimmed">Montos en {{ Ui::SYMBOL[$cur] }}, sin IVA. A lo reconocido se le descuenta la parte cubierta por el anticipo amortizado en cada valuación.</p>

  <x-modal wire:model="createOpen" title="Nueva reconsideración de precios" width="max-w-2xl">
    @if ($createOpen)
      <div class="space-y-3">
        <div class="grid gap-3 sm:grid-cols-[1fr_180px]">
          <x-field label="Valuación aprobada" for="es-val" error="form.valuation_id" required>
            <select id="es-val" class="input" wire:model.live="form.valuation_id">
              <option value="">Elija la valuación</option>
              @foreach ($free as $v)<option value="{{ $v['id'] }}">{{ $v['name'] }} · {{ Ui::date($v['period_start']) }} al {{ Ui::date($v['period_end']) }} · {{ Ui::num($v['gross'], 2) }}</option>@endforeach
            </select>
          </x-field>
          <x-field label="Fecha" for="es-date" error="form.escalation_date" required><input id="es-date" type="date" class="input" wire:model="form.escalation_date"></x-field>
        </div>
        <div>
          <div class="label">Método <span class="text-red-600">*</span></div>
          <div class="space-y-2">
            @foreach ($d['methods'] as $m)
              @php $taken = $val && ! empty($val['escalations'][$m]); @endphp
              <label @class(['flex items-start gap-2 text-sm', 'opacity-50' => ! $val || $taken])>
                <input type="radio" class="mt-1 h-4 w-4 accent-ocre-700" value="{{ $m }}" wire:model="form.method" @disabled(! $val || $taken)>
                <span><span class="font-medium">{{ $M[$m][0] }}</span><span class="block text-xs dimmed">{{ $taken ? 'Esta valuación ya tiene una reconsideración por este método.' : $M[$m][2] }}</span></span>
              </label>
            @endforeach
          </div>
          @error('form.method')<div class="field-error">{{ $message }}</div>@enderror
        </div>
        <x-field label="Notas" for="es-notes" error="form.notes"><textarea id="es-notes" rows="2" class="input" maxlength="2000" wire:model="form.notes"></textarea></x-field>
        <p class="text-xs dimmed">Se calcula al crearla con los datos de la obra; después puede ajustar meses, tasas o precios.</p>
      </div>
    @endif
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="button" class="btn btn-primary" wire:click="store">Crear</button>
    </x-slot:footer>
  </x-modal>
</div>
