<div>
  @include('livewire.crud')

  @if ($dupProject)
    <x-modal wire:model="dupOpen" :title="'Duplicar '.$dupProject['code']">
      <form wire:submit="duplicate" id="dup-form" class="space-y-3">
        <x-field label="Código" for="dup-code" error="dup.code" required><input id="dup-code" class="input uppercase" wire:model="dup.code" maxlength="30"></x-field>
        <x-field label="Nombre" for="dup-name" error="dup.name" required><input id="dup-name" class="input" wire:model="dup.name" maxlength="300"></x-field>
        <p class="text-xs dimmed">Se copian partidas, análisis, insumos y precios. La copia queda sin proteger.</p>
      </form>
      <x-slot:footer>
        <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
        <button type="submit" form="dup-form" class="btn btn-primary" wire:loading.attr="disabled">Duplicar</button>
      </x-slot:footer>
    </x-modal>
  @endif

  @if ($teamProject)
    <x-modal wire:model="teamOpen" :title="'Usuarios de '.$teamProject['code']">
      <p class="mb-3 text-sm dimmed">Quien tiene el permiso «Ver todo» ve esta obra aunque no esté marcado. Quien solo tiene «Ver lo propio» necesita estar asignado.</p>
      <div class="space-y-2">
        @foreach ($members as $u)
          <label class="flex items-start gap-2 text-sm" wire:key="m-{{ $u['id'] }}">
            <input type="checkbox" class="mt-0.5" value="{{ $u['id'] }}" wire:model="team">
            <span>{{ $u['name'] }}@if ($u['position'])<span class="block text-xs dimmed">{{ $u['position'] }}</span>@endif</span>
          </label>
        @endforeach
      </div>
      <x-slot:footer>
        <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
        <button type="button" class="btn btn-primary" wire:click="saveTeam">Guardar</button>
      </x-slot:footer>
    </x-modal>
  @endif
</div>
