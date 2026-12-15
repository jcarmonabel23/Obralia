{{-- Modal controlado por una propiedad de Livewire: <x-modal wire:model="editing" title="..."> --}}
@props(['title' => null, 'width' => 'max-w-lg'])
<div x-data="{ open: @entangle($attributes->wire('model')) }" x-show="open" x-cloak
     class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4 backdrop-blur-[2px] sm:items-center"
     @keydown.escape.window="open = false">
  <div class="w-full {{ $width }} rounded-lg bg-white shadow-xl dark:bg-zinc-800" @click.outside="open = false" role="dialog" aria-modal="true">
    <div class="flex items-center justify-between border-b border-zinc-200 px-5 py-3 dark:border-zinc-700">
      <h3 class="text-base">{{ $title }}</h3>
      <button type="button" class="btn btn-subtle btn-icon" @click="open = false" aria-label="Cerrar">{!! Ui::icon('x', 16) !!}</button>
    </div>
    <div class="p-5">{{ $slot }}</div>
    @isset($footer)
      <div class="flex justify-end gap-2 border-t border-zinc-200 px-5 py-3 dark:border-zinc-700">{{ $footer }}</div>
    @endisset
  </div>
</div>
