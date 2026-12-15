<div>
  <x-page-header title="Datos de la empresa" subtitle="Aparecen en presupuestos, valuaciones y reportes." />
  <form wire:submit="save" class="card max-w-[900px]">
    <fieldset @disabled(! $editable)>
      @include('partials.fields', ['fields' => $fields, 'values' => $form])
    </fieldset>
    @if ($editable)
      <div class="mt-4 flex justify-end"><button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Guardar</button></div>
    @endif
  </form>
</div>
