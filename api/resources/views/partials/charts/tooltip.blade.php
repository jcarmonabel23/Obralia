{{-- Tooltip compartido de los gráficos: $tips = [['title' => ..., 'lines' => [[nombre, valor, color?], ...]], ...]; Alpine: i (índice), px (posición en %). --}}
<template x-if="i !== null && tips[i]">
  <div class="pointer-events-none absolute top-1 z-10 min-w-[180px] rounded-md border border-zinc-200 bg-white px-2.5 py-2 text-xs shadow-md dark:border-zinc-700 dark:bg-zinc-800"
       :style="px > 60 ? `right: ${100 - px + 2}%` : `left: ${px + 2}%`">
    <div class="mb-1 font-semibold" x-text="tips[i].title"></div>
    <template x-for="l in tips[i].lines">
      <div class="flex items-center justify-between gap-3">
        <span class="flex items-center gap-1.5 dimmed"><span x-show="l[2]" class="inline-block h-[3px] w-2.5 rounded-sm" :style="`background: ${l[2]}`"></span><span x-text="l[0]"></span></span>
        <span class="num" x-text="l[1]"></span>
      </div>
    </template>
  </div>
</template>
