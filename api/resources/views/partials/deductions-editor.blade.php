{{-- Tabla editable de retenciones. Variables: $rows, $model (propiedad Livewire), $disabled. Acciones: addRow(?preset), removeRow(i). --}}
@php
  $B = \App\Livewire\Valuations\Deductions::BASES;
  $missing = array_filter(\App\Livewire\Valuations\Deductions::PRESETS, fn ($x) => ! collect($rows)->contains('name', $x['name']));
@endphp
<div>
  <div class="mb-1 flex items-center justify-between gap-2">
    <b class="text-sm">Retenciones</b>
    @unless ($disabled)
      <div class="flex items-center gap-2">
        @if ($missing)
          <x-dropdown width="w-80">
            <x-slot:trigger><button type="button" class="btn btn-subtle btn-sm">Frecuentes {!! Ui::icon('chevron-down', 14) !!}</button></x-slot:trigger>
            @foreach ($missing as $i => $x)<button type="button" class="menu-item" data-close wire:click="addRow({{ $i }})">{{ $x['name'] }} · {{ $x['pct'] }} % s/ {{ mb_strtolower($B[$x['base']]) }}</button>@endforeach
          </x-dropdown>
        @endif
        <button type="button" class="btn btn-light btn-sm" wire:click="addRow">{!! Ui::icon('plus', 14) !!} Agregar</button>
      </div>
    @endunless
  </div>
  @if (empty($rows))
    <p class="text-sm dimmed">Sin retenciones.</p>
  @else
    <table class="w-full text-sm">
      <thead><tr class="text-left text-xs dimmed"><th class="py-1 font-medium">Concepto</th><th class="w-56 py-1 font-medium">Sobre</th><th class="w-28 py-1 font-medium">%</th><th class="w-9"></th></tr></thead>
      <tbody>
        @foreach ($rows as $i => $x)
          <tr wire:key="{{ $model }}-{{ $i }}">
            <td class="py-1 pr-2"><input class="input input-sm" maxlength="120" aria-label="Concepto" wire:model.blur="{{ $model }}.{{ $i }}.name" @disabled($disabled)>
              @error($model.'.'.$i.'.name')<div class="field-error">{{ $message }}</div>@enderror</td>
            <td class="py-1 pr-2"><select class="input input-sm" aria-label="Base" wire:model.live="{{ $model }}.{{ $i }}.base" @disabled($disabled)>@foreach ($B as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach</select></td>
            <td class="py-1 pr-2"><input type="number" step="any" min="0" max="100" class="input input-sm num" aria-label="Porcentaje" wire:model.blur="{{ $model }}.{{ $i }}.pct" @disabled($disabled)>
              @error($model.'.'.$i.'.pct')<div class="field-error">{{ $message }}</div>@enderror</td>
            <td class="py-1">@unless ($disabled)<button type="button" class="btn btn-subtle btn-icon text-red-600" aria-label="Quitar" wire:click="removeRow({{ $i }})">{!! Ui::icon('trash', 14) !!}</button>@endunless</td>
          </tr>
        @endforeach
      </tbody>
    </table>
  @endif
</div>
