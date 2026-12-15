@php
  $L = \App\Livewire\Home::LEVEL;
  $icon = ['critical' => 'alert-octagon', 'warning' => 'alert-triangle', 'info' => 'info-circle'];
  $tone = ['red' => 'bg-red-50 text-red-700 dark:bg-red-900/40 dark:text-red-200', 'yellow' => 'bg-amber-50 text-amber-700 dark:bg-amber-900/40 dark:text-amber-200', 'blue' => 'bg-sky-50 text-sky-700 dark:bg-sky-900/40 dark:text-sky-200'];
  $seg = fn ($val, $cur) => 'rounded px-3 py-1.5 '.($cur === $val ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed');
@endphp
<div class="space-y-3" wire:poll.300s>
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div>
      <h1 class="text-xl font-semibold">Alertas</h1>
      <p class="text-sm dimmed">Lo que requiere su atención en las obras a su alcance. Se actualizan cada cinco minutos.</p>
    </div>
    <div class="flex flex-wrap rounded-md bg-zinc-100 p-0.5 text-sm dark:bg-zinc-700">
      <button type="button" wire:click="$set('level', 'all')" class="{{ $seg('all', $level) }}">Todas ({{ count($all) }})</button>
      @foreach ($L as $lv => [, $many])<button type="button" wire:click="$set('level', '{{ $lv }}')" class="{{ $seg($lv, $level) }}">{{ $many }} ({{ $counts[$lv] }})</button>@endforeach
    </div>
  </div>
  @forelse ($list as $a)
    @php [$one, , $color] = $L[$a['level']]; @endphp
    <div class="card flex items-start justify-between gap-3" wire:key="al-{{ $loop->index }}">
      <div class="flex items-start gap-3">
        <span class="grid h-9 w-9 shrink-0 place-items-center rounded-md {{ $tone[$color] }}">{!! Ui::icon($icon[$a['level']], 18) !!}</span>
        <div>
          <div class="flex flex-wrap items-center gap-1.5"><b>{{ $a['title'] }}</b>{!! Ui::badge($one, $color) !!}@if ($a['project'])<x-badge class="mono">{{ $a['project']['code'] }}</x-badge>@endif</div>
          @if ($a['project'])<div class="text-xs dimmed">{{ $a['project']['name'] }}</div>@endif
          @if ($a['message'])<p class="mt-0.5 text-sm">{{ $a['message'] }}</p>@endif
          <div class="mt-0.5 text-xs dimmed">{{ Ui::date($a['date']) }}</div>
        </div>
      </div>
      <a href="{{ url($a['link']) }}" wire:navigate class="btn btn-light btn-sm shrink-0">Abrir {!! Ui::icon('arrow-right', 14) !!}</a>
    </div>
  @empty
    <div class="card flex items-center gap-3"><span class="grid h-8 w-8 place-items-center rounded-md bg-teal-50 text-teal-700 dark:bg-teal-900/40">{!! Ui::icon('circle-check', 18) !!}</span>Sin alertas{{ $level !== 'all' ? ' de este nivel' : '' }}.</div>
  @endforelse
</div>
