<div>
  @include('partials.val-header', ['current' => 'VAL_DEDUCTIONS'])
  <div class="card max-w-[860px]">
    <h3 class="mb-1 text-base font-semibold">Retenciones de la carátula</h3>
    <p class="mb-3 text-sm dimmed">Se copian a cada valuación nueva, donde se pueden ajustar mientras está en borrador. Cambiar esta lista no toca las valuaciones ya creadas.</p>
    @include('partials.deductions-editor', ['rows' => $rows, 'model' => 'rows', 'disabled' => ! $edit])
    @if ($edit && $dirty)
      <div class="mt-4 flex justify-end gap-2">
        <button type="button" class="btn btn-default" wire:click="discard">Descartar</button>
        <button type="button" class="btn btn-primary" wire:click="save">Guardar</button>
      </div>
    @endif
  </div>
</div>
