@include('livewire.prices.book-select')
<x-field label="Familia" for="family" class="w-full sm:w-[280px]">
  <select id="family" wire:model.live="family" class="input">
    <option value="">Todas</option>
    @foreach ($families as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach
  </select>
</x-field>
