{{-- Pie de tabla con total y paginación. Variables: $meta, $method ('goto'). --}}
@if ($meta)
  @php $method ??= 'goto'; $cur = (int) $meta['page']; $last = (int) $meta['lastPage']; @endphp
  <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-xs">
    <span class="dimmed">{{ Ui::num($meta['total'], 0) }} registro(s)</span>
    @if ($last > 1)
      <div class="flex items-center gap-1">
        <button type="button" class="btn btn-subtle btn-sm" wire:click="{{ $method }}({{ $cur - 1 }})" @disabled($cur <= 1) aria-label="Anterior">{!! Ui::icon('chevron-left', 14) !!}</button>
        @foreach (collect([1, $cur - 1, $cur, $cur + 1, $last])->filter(fn ($p) => $p >= 1 && $p <= $last)->unique()->sort()->values() as $i => $p)
          @if ($i > 0 && $p - ($prev ?? $p) > 1)<span class="dimmed">…</span>@endif
          <button type="button" wire:click="{{ $method }}({{ $p }})" class="btn btn-sm {{ $p === $cur ? 'btn-primary' : 'btn-subtle' }}">{{ $p }}</button>
          @php $prev = $p; @endphp
        @endforeach
        <button type="button" class="btn btn-subtle btn-sm" wire:click="{{ $method }}({{ $cur + 1 }})" @disabled($cur >= $last) aria-label="Siguiente">{!! Ui::icon('chevron-right', 14) !!}</button>
      </div>
    @endif
  </div>
@endif
