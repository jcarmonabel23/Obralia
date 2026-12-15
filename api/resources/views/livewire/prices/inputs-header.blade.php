@if (Ui::can('PRC_INPUTS', 'edit'))
  <button type="button" class="btn btn-light" wire:click="$set('adjustOpen', true)">{!! Ui::icon('percentage', 16) !!} Ajustar precios</button>
@endif
