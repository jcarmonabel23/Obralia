@php $STATUS = ['PENDING' => ['Pendiente', 'yellow'], 'APPROVED' => ['Aprobada', 'teal'], 'REJECTED' => ['Rechazada', 'gray']]; @endphp
<div>
  <x-page-header title="Monedas y tasas de cambio" subtitle="Bolívares por 1 US$. Las tasas son comunes a todas las empresas; las automáticas vienen del BCV y DolarApi (paralela), las manuales requieren aprobación de otro usuario.">
    @if (Ui::can('SET_CURRENCIES', 'configure'))
      <button type="button" class="btn btn-light" wire:click="fetchNow" wire:loading.attr="disabled" wire:target="fetchNow">{!! Ui::icon('cloud-download', 16) !!} <span wire:loading.remove wire:target="fetchNow">Consultar ahora</span><span wire:loading wire:target="fetchNow">Consultando…</span></button>
    @endif
    @if (Ui::can('SET_CURRENCIES', 'add_new'))
      <button type="button" class="btn btn-primary" wire:click="openManual">{!! Ui::icon('plus', 16) !!} Tasa manual</button>
    @endif
  </x-page-header>

  <div class="mb-4 grid gap-3 sm:grid-cols-2">
    @foreach (['BCV', 'PARALLEL'] as $t)
      @php $r = $latest[$t] ?? null; @endphp
      <div class="card">
        <div class="font-semibold">Vigente {{ Ui::RATE_LABEL[$t] }}</div>
        <div class="text-[28px] font-bold">{{ $r ? 'Bs. '.Ui::num($r['rate'], 4) : '—' }}</div>
        <div class="text-sm dimmed">{{ $r ? 'Fecha valor '.Ui::date($r['date']).' · '.$r['source'] : 'Sin tasa' }}</div>
      </div>
    @endforeach
  </div>

  <div class="mb-3 flex border-b border-zinc-200 dark:border-zinc-700">
    <button type="button" wire:click="$set('tab', 'rates')" class="tab {{ $tab === 'rates' ? 'active' : '' }}">Histórico</button>
    <button type="button" wire:click="$set('tab', 'runs')" class="tab {{ $tab === 'runs' ? 'active' : '' }}">Consultas automáticas</button>
  </div>

  @if ($tab === 'rates')
    <div class="mb-3 flex flex-wrap gap-3">
      <div class="flex rounded-md bg-zinc-100 p-0.5 text-sm dark:bg-zinc-700">
        @foreach (['' => 'Todas', 'BCV' => 'BCV', 'PARALLEL' => 'Paralela'] as $v => $l)
          <button type="button" wire:click="$set('type', '{{ $v }}')" class="rounded px-3 py-1 {{ $type === $v ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed' }}">{{ $l }}</button>
        @endforeach
      </div>
      <select wire:model.live="status" class="input w-40" aria-label="Estado">
        <option value="">Estado</option><option value="PENDING">Pendientes</option><option value="APPROVED">Aprobadas</option><option value="REJECTED">Rechazadas</option>
      </select>
    </div>
    <div class="card overflow-x-auto p-0">
      <table class="tbl min-w-[720px]">
        <thead><tr><th>Fecha valor</th><th>Tipo</th><th class="num">Bs. por US$</th><th>Fuente</th><th>Estado</th><th class="hidden md:table-cell">Registrada por</th><th class="hidden lg:table-cell">Aprobada</th><th></th></tr></thead>
        <tbody>
          @forelse ($list['data'] ?? [] as $r)
            <tr wire:key="rt-{{ $r['id'] }}">
              <td>{{ Ui::date($r['date']) }}</td>
              <td><x-badge :color="$r['type'] === 'BCV' ? 'ocre' : 'gray'">{{ Ui::RATE_LABEL[$r['type']] }}</x-badge></td>
              <td class="num">{{ Ui::num($r['rate'], 4) }}</td>
              <td>{{ $r['source'] }}</td>
              <td><x-badge :color="$STATUS[$r['status']][1]">{{ $STATUS[$r['status']][0] }}</x-badge></td>
              <td class="hidden text-xs md:table-cell">{{ $r['createdBy'] ?? 'Automática' }}{{ $r['notes'] ? ' · '.$r['notes'] : '' }}</td>
              <td class="hidden text-xs lg:table-cell">{{ $r['approvedBy'] }} {{ $r['approvedAt'] ? Ui::dateTime($r['approvedAt']) : '' }}</td>
              <td class="whitespace-nowrap text-right">
                @if ($r['status'] === 'PENDING' && Ui::can('SET_CURRENCIES', 'approve'))
                  <button type="button" class="btn btn-subtle btn-icon text-teal-700" wire:click="act('{{ $r['id'] }}', 'approve')" @disabled($r['createdById'] === $me) title="{{ $r['createdById'] === $me ? 'Debe aprobarla otro usuario' : 'Aprobar' }}" aria-label="Aprobar">{!! Ui::icon('check', 16) !!}</button>
                  <button type="button" class="btn btn-subtle btn-icon text-red-600" wire:click="act('{{ $r['id'] }}', 'reject')" title="Rechazar" aria-label="Rechazar">{!! Ui::icon('x', 16) !!}</button>
                @endif
              </td>
            </tr>
          @empty
            <x-empty :cols="8" />
          @endforelse
        </tbody>
      </table>
      @include('partials.pager', ['meta' => $list['meta'] ?? null])
    </div>
  @else
    <div class="card overflow-x-auto p-0">
      <table class="tbl">
        <thead><tr><th class="w-40">Fecha</th><th class="w-28">Fuente</th><th class="w-24">Resultado</th><th>Detalle</th></tr></thead>
        <tbody>
          @forelse ($runs as $r)
            <tr><td>{{ Ui::dateTime($r['created_at']) }}</td><td>{{ $r['provider'] }}</td><td><x-badge :color="$r['ok'] ? 'teal' : 'red'">{{ $r['ok'] ? 'OK' : 'Error' }}</x-badge></td><td class="text-xs">{{ $r['message'] }}</td></tr>
          @empty
            <x-empty :cols="4" />
          @endforelse
        </tbody>
      </table>
    </div>
  @endif

  <x-modal wire:model="manual" title="Registrar tasa manual" width="max-w-md">
    <form wire:submit="saveManual" id="manual-rate" class="space-y-3">
      <x-field label="Fecha valor" for="mr-date" error="new.date"><input id="mr-date" type="date" wire:model="new.date" class="input"></x-field>
      <div class="flex rounded-md bg-zinc-100 p-0.5 text-sm dark:bg-zinc-700">
        @foreach (['BCV' => 'BCV', 'PARALLEL' => 'Paralela'] as $v => $l)
          <label class="flex-1 cursor-pointer rounded px-3 py-1 text-center has-[:checked]:bg-white has-[:checked]:shadow-sm dark:has-[:checked]:bg-zinc-900"><input type="radio" class="sr-only" value="{{ $v }}" wire:model="new.type">{{ $l }}</label>
        @endforeach
      </div>
      <x-field label="Bolívares por 1 US$" for="mr-rate" error="new.rate"><input id="mr-rate" type="number" step="any" min="0" wire:model="new.rate" class="input num"></x-field>
      <x-field label="Observación / fuente" for="mr-notes" error="new.notes"><input id="mr-notes" wire:model="new.notes" class="input"></x-field>
    </form>
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="submit" form="manual-rate" class="btn btn-primary">Registrar</button>
    </x-slot:footer>
  </x-modal>
</div>
