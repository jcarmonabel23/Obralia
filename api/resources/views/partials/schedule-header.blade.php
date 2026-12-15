{{-- Encabezado común del cronograma. Variables: $p (obra), $s (resumen), $current (módulo), $actions (HTML opcional). --}}
@php
  $views = collect(\App\Livewire\Schedule\Projects::VIEWS)->filter(fn ($v, $m) => Ui::can($m, 'view'));
  [$route, $label, $listUri] = \App\Livewire\Schedule\Projects::VIEWS[$current];
  $stat = fn ($l, $v, $h = null) => '<div><div class="text-xs dimmed">'.e($l).'</div><div class="font-semibold">'.e($v).'</div>'.($h ? '<div class="text-xs dimmed">'.e($h).'</div>' : '').'</div>';
  $b = $s['baseline'] ?? null;
@endphp
<div class="mb-3 space-y-3">
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div class="max-w-[760px] space-y-1">
      <a href="{{ url($listUri) }}" wire:navigate class="inline-flex items-center gap-1 text-sm text-ocre-700 hover:underline dark:text-ocre-400">{!! Ui::icon('arrow-left', 14) !!} {{ $label }}</a>
      <h1 class="text-xl font-semibold">{{ $p['name'] }}</h1>
      <div class="flex items-center gap-2"><x-badge class="mono">{{ $p['code'] }}</x-badge>{!! \App\Support\Web\Options::statusBadge($p['status']) !!}</div>
    </div>
    @isset($actions)<div class="flex flex-wrap items-center gap-2">{!! $actions !!}</div>@endisset
  </div>
  @if ($views->count() > 1)
    <div class="inline-flex rounded-md bg-zinc-100 p-0.5 text-sm dark:bg-zinc-700">
      @foreach ($views as $m => [$r, $l, $u])
        <a href="{{ route($r, $p['id']) }}" wire:navigate class="rounded px-3 py-1.5 {{ $m === $current ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed' }}">{{ $l }}</a>
      @endforeach
    </div>
  @endif
  <div class="card grid grid-cols-2 gap-3 sm:grid-cols-5">
    {!! $stat('Inicio', Ui::date($s['start']), $s['startAssumed'] ? 'Fecha del presupuesto: la obra no tiene fecha de inicio' : null) !!}
    {!! $stat('Fin programado', Ui::date($s['finish'])) !!}
    {!! $stat('Duración', Ui::num($s['workDays'], 0).' días laborables', Ui::num($s['calendarDays'], 0).' días continuos') !!}
    {!! $stat('Plazo del contrato', $s['contractDays'] ? Ui::num($s['contractDays'], 0).' días' : '—', $s['deadline'] ? 'Vence el '.Ui::date($s['deadline']) : 'Sin plazo cargado') !!}
    {!! $stat('Línea base', $b ? $b['name'] : 'Ninguna', $b ? ($b['delay'] > 0 ? 'Termina '.$b['delay'].' día(s) después' : ($b['delay'] < 0 ? 'Termina '.(-$b['delay']).' día(s) antes' : 'Termina el mismo día')) : null) !!}
  </div>
  @if ($s['overrun'] > 0)
    <div class="flex items-center gap-2 rounded-md border border-orange-200 bg-orange-50 px-3 py-2 text-sm text-orange-900 dark:border-orange-900 dark:bg-orange-950/40 dark:text-orange-200">{!! Ui::icon('alert-triangle', 16) !!} El programa termina {{ $s['overrun'] }} día(s) después del plazo del contrato. Aumente cuadrillas en la ruta crítica o solape partidas.</div>
  @endif
  @if ($s['capped'] > 0)
    <div class="rounded-md border border-yellow-200 bg-yellow-50 px-3 py-2 text-sm text-yellow-900 dark:border-yellow-900 dark:bg-yellow-950/40 dark:text-yellow-200" title="Una partida calculada en más de 10 años suele indicar un rendimiento mal cargado en su análisis.">{{ $s['capped'] }} partida(s) se limitaron a 3.650 días laborables. Revise su rendimiento o fije la duración.</div>
  @endif
</div>
