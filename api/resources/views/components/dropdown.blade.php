{{-- Menú desplegable: <x-dropdown><x-slot:trigger>…</x-slot:trigger> <button class="menu-item">…</button> </x-dropdown> --}}
@props(['width' => 'w-60', 'align' => 'right'])
<div class="relative inline-block" x-data="{ open: false }" @keydown.escape.window="open = false" @click.outside="open = false">
  <div @click="open = !open">{{ $trigger }}</div>
  <div x-show="open" x-cloak x-transition.opacity.duration.100ms @click="if ($event.target.closest('[data-close]')) open = false"
       class="absolute z-40 mt-1 {{ $width }} {{ $align === 'right' ? 'right-0' : 'left-0' }} rounded-md border border-zinc-200 bg-white py-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-800" role="menu">
    {{ $slot }}
  </div>
</div>
