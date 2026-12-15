@props(['title', 'subtitle' => null])
<div class="mb-4 flex flex-wrap items-end justify-between gap-3">
  <div class="min-w-0">
    <h1 class="text-xl sm:text-2xl">{{ $title }}</h1>
    @if ($subtitle)<p class="text-sm dimmed">{{ $subtitle }}</p>@endif
  </div>
  @if ($slot->isNotEmpty())<div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>@endif
</div>
