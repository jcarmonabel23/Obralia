{{-- Devolver a borrador. Variables: $needReason, $action (método Livewire). Propiedades: returnOpen, reason. --}}
<x-modal wire:model="returnOpen" title="Devolver a borrador">
  @if ($returnOpen)
    <x-field :label="$needReason ? 'Motivo' : 'Motivo (opcional)'" for="r-reason" error="return.reason" hint="Lo verá quien lo elaboró" :required="$needReason">
      <textarea id="r-reason" rows="3" class="input" maxlength="1000" wire:model="reason"></textarea>
    </x-field>
  @endif
  <x-slot:footer>
    <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
    <button type="button" class="btn btn-primary" wire:click="{{ $action }}">Devolver</button>
  </x-slot:footer>
</x-modal>
