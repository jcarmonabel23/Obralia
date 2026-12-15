{{-- Encabezado de las pantallas por obra de valuaciones. Variables: $p (obra), $current (módulo), $actions (HTML opcional), $back ([rótulo, url] opcional). --}}
@php
  $views = \App\Livewire\Valuations\Projects::available();
  [, $label, $listUri] = \App\Livewire\Valuations\Projects::VIEWS[$current];
  [$backLabel, $backUrl] = $back ?? [$label, url($listUri)];
@endphp
<div class="mb-3 space-y-3">
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div class="max-w-[760px] space-y-1">
      <a href="{{ $backUrl }}" wire:navigate class="inline-flex items-center gap-1 text-sm text-ocre-700 hover:underline dark:text-ocre-400">{!! Ui::icon('arrow-left', 14) !!} {{ $backLabel }}</a>
      <h1 class="text-xl font-semibold">{{ $p['name'] }}</h1>
      <div class="flex flex-wrap items-center gap-2">
        <x-badge class="mono">{{ $p['code'] }}</x-badge>{!! \App\Support\Web\Options::statusBadge($p['status']) !!}
        {!! ($p['is_protected'] ?? false) ? Ui::badge('Presupuesto protegido', 'teal') : Ui::badge('Presupuesto abierto', 'gray') !!}
      </div>
    </div>
    @if (! empty($actions))<div class="flex flex-wrap items-center gap-2">{!! $actions !!}</div>@endif
  </div>
  @if (count($views) > 1 && empty($back))
    <div class="inline-flex flex-wrap rounded-md bg-zinc-100 p-0.5 text-sm dark:bg-zinc-700">
      @foreach ($views as $m => [$r, $l])
        <a href="{{ route($r, $p['id']) }}" wire:navigate class="rounded px-3 py-1.5 {{ $m === $current ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed' }}">{{ $l }}</a>
      @endforeach
    </div>
  @endif
</div>
