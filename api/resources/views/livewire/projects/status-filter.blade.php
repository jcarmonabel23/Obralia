<select wire:model.live="status" class="input w-48" aria-label="Estado">
  <option value="">Todos los estados</option>
  @foreach (\App\Support\Web\Options::projectStatus() as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
</select>
