@props(['color' => 'gray'])
@php
  $map = [
    'gray' => 'bg-zinc-100 text-zinc-700 dark:bg-zinc-700 dark:text-zinc-200',
    'ocre' => 'bg-ocre-50 text-ocre-800 dark:bg-ocre-900/40 dark:text-ocre-200',
    'blue' => 'bg-sky-50 text-sky-800 dark:bg-sky-900/40 dark:text-sky-200',
    'green' => 'bg-emerald-50 text-emerald-800 dark:bg-emerald-900/40 dark:text-emerald-200',
    'teal' => 'bg-teal-50 text-teal-800 dark:bg-teal-900/40 dark:text-teal-200',
    'yellow' => 'bg-amber-50 text-amber-800 dark:bg-amber-900/40 dark:text-amber-200',
    'orange' => 'bg-orange-50 text-orange-800 dark:bg-orange-900/40 dark:text-orange-200',
    'red' => 'bg-red-50 text-red-700 dark:bg-red-900/40 dark:text-red-200',
    'violet' => 'bg-violet-50 text-violet-800 dark:bg-violet-900/40 dark:text-violet-200',
  ];
@endphp
<span {{ $attributes->merge(['class' => 'badge '.($map[$color] ?? $map['gray'])]) }}>{{ $slot }}</span>
