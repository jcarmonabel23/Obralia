{{-- Aviso de color. Variables: $color (orange|red|yellow|teal|blue), $slotHtml (HTML), $icon opcional. --}}
@php
  $tone = [
    'orange' => 'border-orange-200 bg-orange-50 text-orange-900 dark:border-orange-900 dark:bg-orange-950/40 dark:text-orange-200',
    'red' => 'border-red-200 bg-red-50 text-red-900 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200',
    'yellow' => 'border-yellow-200 bg-yellow-50 text-yellow-900 dark:border-yellow-900 dark:bg-yellow-950/40 dark:text-yellow-200',
    'teal' => 'border-teal-200 bg-teal-50 text-teal-900 dark:border-teal-900 dark:bg-teal-950/40 dark:text-teal-200',
    'blue' => 'border-sky-200 bg-sky-50 text-sky-900 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-200',
  ][$color ?? 'orange'];
@endphp
<div class="mb-3 flex items-start gap-2 rounded-md border px-3 py-2 text-sm {{ $tone }}">@if (! empty($icon)){!! Ui::icon($icon, 16, 1.6, 'mt-0.5 shrink-0') !!}@endif<div>{!! $slotHtml !!}</div></div>
