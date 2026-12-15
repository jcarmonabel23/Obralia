{{-- Aviso con la lista de lo que impidió la acción. Variable: $problem ([message, items]). --}}
@if ($problem)
  <div class="mb-3 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-900 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200" role="alert">
    <div class="flex items-start justify-between gap-2"><b class="flex items-center gap-1.5">{!! Ui::icon('alert-triangle', 16) !!} {{ $problem['message'] }}</b>
      <button type="button" class="btn btn-subtle btn-icon" wire:click="$set('problem', null)" aria-label="Cerrar">{!! Ui::icon('x', 14) !!}</button></div>
    @if ($problem['items'])<ul class="mt-1 list-disc pl-6">@foreach ($problem['items'] as $x)<li>{{ $x }}</li>@endforeach</ul>@endif
  </div>
@endif
