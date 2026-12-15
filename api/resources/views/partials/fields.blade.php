{{-- Formulario a partir de una definición de campos. Variables: $fields, $model ('form'), $values, $editing. --}}
@php $model ??= 'form'; $editing ??= false; $values ??= []; @endphp
<div class="grid gap-3 sm:grid-cols-2">
  @foreach ($fields as $f)
    @continue(isset($f['hidden']) && ($f['hidden'])($values))
    @php
      $name = $f['name']; $type = $f['type'] ?? 'text'; $key = $model.'.'.$name; $id = 'f-'.str_replace('.', '-', $key);
      $wire = ! empty($f['live']) ? 'wire:model.live' : 'wire:model';
      $disabled = (! empty($f['disabledOnEdit']) && $editing) || ! empty($f['disabled']);
      $wide = ($f['span'] ?? 1) === 2 || in_array($type, ['textarea', 'multiselect'], true);
    @endphp
    <div @class(['sm:col-span-2' => $wide]) wire:key="{{ $id }}">
      @if (in_array($type, ['switch', 'checkbox'], true))
        <label class="mt-6 inline-flex cursor-pointer items-center gap-2 text-sm">
          <input type="checkbox" id="{{ $id }}" {{ $wire }}="{{ $key }}" @disabled($disabled) class="h-4 w-4 accent-ocre-700">
          {{ $f['label'] }}
        </label>
      @else
        <label class="label" for="{{ $id }}">{{ $f['label'] }}@if (! empty($f['required']))<span class="text-red-600"> *</span>@endif</label>
        @switch($type)
          @case('select')
            <select id="{{ $id }}" {{ $wire }}="{{ $key }}" @disabled($disabled) class="input @error($key) is-invalid @enderror">
              @if (empty($f['required']) || ! isset($values[$name]) || $values[$name] === null || $values[$name] === '')<option value="">{{ $f['placeholder'] ?? '—' }}</option>@endif
              @foreach ($f['options'] ?? [] as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
            </select>
            @break
          @case('multiselect')
            <div class="flex flex-wrap gap-x-4 gap-y-1.5 rounded-md border border-zinc-200 p-2.5 dark:border-zinc-700">
              @foreach ($f['options'] ?? [] as $v => $l)
                <label class="inline-flex items-center gap-1.5 text-sm"><input type="checkbox" value="{{ $v }}" {{ $wire }}="{{ $key }}" @disabled($disabled) class="h-4 w-4 accent-ocre-700"> {{ $l }}</label>
              @endforeach
            </div>
            @break
          @case('textarea')
            <textarea id="{{ $id }}" {{ $wire }}="{{ $key }}" rows="{{ $f['rows'] ?? 3 }}" @disabled($disabled) placeholder="{{ $f['placeholder'] ?? '' }}" class="input @error($key) is-invalid @enderror"></textarea>
            @break
          @case('color')
            <div class="flex items-center gap-2">
              <input type="color" {{ $wire }}="{{ $key }}" @disabled($disabled) class="h-9 w-12 cursor-pointer rounded border border-zinc-300 dark:border-zinc-600">
              <input id="{{ $id }}" type="text" {{ $wire }}="{{ $key }}" @disabled($disabled) class="input mono" placeholder="#c2410c">
            </div>
            @break
          @case('number')
            <input id="{{ $id }}" type="number" step="{{ $f['step'] ?? 'any' }}" @isset($f['min']) min="{{ $f['min'] }}" @endisset @isset($f['max']) max="{{ $f['max'] }}" @endisset
                   {{ $wire }}="{{ $key }}" @disabled($disabled) placeholder="{{ $f['placeholder'] ?? '' }}" class="input num @error($key) is-invalid @enderror">
            @break
          @default
            <input id="{{ $id }}" type="{{ in_array($type, ['email', 'date', 'password'], true) ? $type : 'text' }}" {{ $wire }}="{{ $key }}" @disabled($disabled)
                   placeholder="{{ $f['placeholder'] ?? '' }}" @class(['input', 'uppercase' => ! empty($f['upper']), 'is-invalid' => $errors->has($key)])>
        @endswitch
      @endif
      @error($key)<div class="field-error">{{ $message }}</div>@enderror
      @if (! empty($f['hint']))<div class="field-hint">{{ $f['hint'] }}</div>@endif
    </div>
  @endforeach
</div>
