<div class="flex justify-center py-14">
  <div class="card max-w-md p-8 text-center">
    <div class="mx-auto mb-3 grid h-14 w-14 place-items-center rounded-full bg-ocre-50 text-ocre-700 dark:bg-ocre-900/40">{!! Ui::icon($icon, 30) !!}</div>
    <h2 class="mb-2 text-xl">{{ $heading }}</h2>
    <p class="mb-5 text-sm dimmed">{{ $text }}</p>
    <a href="{{ url('/') }}" wire:navigate class="btn btn-light">Ir al inicio</a>
  </div>
</div>
