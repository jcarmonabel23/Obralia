<x-field label="Base de precios" for="book" class="w-full sm:w-[300px]">
  <select id="book" wire:model.live="book" class="input">
    @foreach ($books as $id => $label)<option value="{{ $id }}">{{ $label }}</option>@endforeach
  </select>
</x-field>
