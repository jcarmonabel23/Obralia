@props(['label' => null, 'for' => null, 'error' => null, 'hint' => null, 'required' => false])
<div {{ $attributes }}>
  @if ($label)<label class="label" @if ($for) for="{{ $for }}" @endif>{{ $label }}@if ($required)<span class="text-red-600"> *</span>@endif</label>@endif
  {{ $slot }}
  @if ($error)
    @error($error)<div class="field-error">{{ $message }}</div>@enderror
  @endif
  @if ($hint)<div class="field-hint">{{ $hint }}</div>@endif
</div>
