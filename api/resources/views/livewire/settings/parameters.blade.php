<div>
  <div class="mb-4 flex border-b border-zinc-200 dark:border-zinc-700">
    @foreach (['params' => 'Parámetros de cálculo', 'bonuses' => 'Bonos de mano de obra', 'signatures' => 'Firmas'] as $t => $l)
      <button type="button" wire:click="$set('tab', '{{ $t }}')" class="tab {{ $tab === $t ? 'active' : '' }}">{{ $l }}</button>
    @endforeach
  </div>

  @if ($tab === 'bonuses')
    <livewire:settings.bonuses key="bonuses" />
  @elseif ($tab === 'signatures')
    <livewire:settings.signatures key="signatures" />
  @else
    <form wire:submit="save" class="max-w-[980px] space-y-4">
      @foreach ($groups as $g => $ps)
        <div class="card">
          <h3 class="mb-3 text-base">{{ $g }}</h3>
          <div class="grid gap-3 sm:grid-cols-2 md:grid-cols-3">
            @foreach ($ps as $p)
              @php $key = 'vals.'.$k($p['key']); $id = 'p-'.$k($p['key']);
                   $help = $p['help'] ?? ($p['isDefault'] ? null : 'Predeterminado: '.($p['type'] === 'bool' ? ($p['default'] ? 'Sí' : 'No') : $p['default'])); @endphp
              <div wire:key="{{ $id }}">
                @if ($p['type'] === 'bool')
                  <label class="mt-6 inline-flex items-center gap-2 text-sm"><input type="checkbox" wire:model="{{ $key }}" class="h-4 w-4 accent-ocre-700" @disabled(! $editable)> {{ $p['label'] }}</label>
                @else
                  <label class="label" for="{{ $id }}">{{ $p['label'] }}</label>
                  @if ($p['type'] === 'select')
                    <select id="{{ $id }}" wire:model="{{ $key }}" class="input" @disabled(! $editable)>
                      @foreach ($p['options'] ?? [] as $o)<option value="{{ $o['value'] }}">{{ $o['label'] }}</option>@endforeach
                    </select>
                  @elseif ($p['type'] === 'string')
                    <input id="{{ $id }}" wire:model="{{ $key }}" class="input" @disabled(! $editable)>
                  @else
                    <div class="relative">
                      <input id="{{ $id }}" type="number" step="{{ $p['type'] === 'int' ? 1 : 'any' }}" @isset($p['min']) min="{{ $p['min'] }}" @endisset @isset($p['max']) max="{{ $p['max'] }}" @endisset
                             wire:model="{{ $key }}" class="input num {{ $p['type'] === 'percent' ? 'pr-8' : '' }} @error($key) is-invalid @enderror" @disabled(! $editable)>
                      @if ($p['type'] === 'percent')<span class="absolute right-2.5 top-1/2 -translate-y-1/2 text-sm dimmed">%</span>@endif
                    </div>
                  @endif
                @endif
                @error($key)<div class="field-error">{{ $message }}</div>@enderror
                @if ($help)<div class="field-hint">{{ $help }}</div>@endif
              </div>
            @endforeach
          </div>
        </div>
      @endforeach
      <p class="text-xs dimmed">Valores usados por defecto en los APU y presupuestos de esta empresa (FCAS {{ Ui::num($vals['budget__social_benefits_pct'] ?? null, 2) }} %, administración {{ Ui::num($vals['budget__admin_pct'] ?? null, 2) }} %, utilidad {{ Ui::num($vals['budget__utility_pct'] ?? null, 2) }} %).</p>
      @if ($editable)<div class="flex justify-end"><button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Guardar parámetros</button></div>@endif
    </form>
  @endif
</div>
