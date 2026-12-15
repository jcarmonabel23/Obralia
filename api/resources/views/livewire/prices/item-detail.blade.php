<div class="space-y-4">
  <div class="flex flex-wrap items-start justify-between gap-3">
    <div class="max-w-[900px] space-y-1">
      <a href="{{ route('prices.items') }}" wire:navigate class="inline-flex items-center gap-1 text-sm text-ocre-700 hover:underline dark:text-ocre-400">{!! Ui::icon('arrow-left', 14) !!} Partidas</a>
      <div class="flex flex-wrap items-center gap-2">
        <h1 class="mono text-xl font-semibold">{{ $t['code'] }}</h1>
        @if ($t['covenin_code'])<x-badge color="gray">{{ $t['covenin_code'] }}</x-badge>@endif
        <x-badge color="gray">{{ $book['code'] ?? '' }}</x-badge>
        @unless ($t['is_active'])<x-badge color="orange">Inactiva</x-badge>@endunless
      </div>
      <p>{{ $t['description'] }}</p>
      <p class="text-sm dimmed">Unidad <b>{{ $t['unit_code'] ?? '—' }}</b> · rendimiento <b>{{ Ui::num($t['yield'], 4) }}</b> {{ $t['unit_code'] ?? 'und' }}/día{{ $t['reference_price'] ? ' · P.U. de referencia '.Ui::money($t['reference_price'], $book['currency_code'] ?? 'USD') : '' }}</p>
    </div>
    <div class="flex gap-2">
      @if (Ui::can('PRC_ITEMS', 'edit'))<button type="button" class="btn btn-default" wire:click="openHeader">{!! Ui::icon('pencil', 16) !!} Datos</button>@endif
      @if (Ui::can('PRC_ITEMS', 'add_new'))<button type="button" class="btn btn-default" wire:click="openDuplicate">{!! Ui::icon('copy', 16) !!} Duplicar</button>@endif
    </div>
  </div>

  <div class="card flex flex-wrap items-end gap-4">
    <div><div class="label">Moneda del cálculo</div>
      <div class="flex rounded-md bg-zinc-100 p-0.5 text-sm dark:bg-zinc-700">
        @foreach (['USD' => 'US$', 'VES' => 'Bs.'] as $v => $l)<button type="button" wire:click="$set('currency', '{{ $v }}')" class="rounded px-3 py-1 {{ $currency === $v ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed' }}">{{ $l }}</button>@endforeach
      </div></div>
    <div><div class="label">Tasa</div>
      <div class="flex rounded-md bg-zinc-100 p-0.5 text-sm dark:bg-zinc-700">
        @foreach (['BCV' => 'BCV', 'PARALLEL' => 'Paralela'] as $v => $l)<button type="button" wire:click="$set('rateType', '{{ $v }}')" class="rounded px-3 py-1 {{ $rateType === $v ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed' }}">{{ $l }}</button>@endforeach
      </div></div>
    @foreach (['social_benefits_pct' => ['Prestaciones (FCAS) %', 'socialBenefitsPct', 'w-36'], 'admin_pct' => ['Administración %', 'adminPct', 'w-32'], 'utility_pct' => ['Utilidad %', 'utilityPct', 'w-28']] as $k => [$label, $key, $w])
      <x-field :label="$label" for="ov-{{ $k }}" class="{{ $w }}" error="over.{{ $k }}">
        <input id="ov-{{ $k }}" type="number" step="any" min="0" class="input num" wire:model.live.debounce.400ms="over.{{ $k }}" placeholder="{{ $a ? Ui::num($a[$key], 2) : '' }}">
      </x-field>
    @endforeach
    @if (collect($over)->filter(fn ($v) => $v !== '' && $v !== null)->isNotEmpty())
      <button type="button" class="btn btn-subtle btn-sm" wire:click="resetOver">Usar parámetros de la empresa</button>
    @endif
    @if ($a && ! empty($a['rate']))<span class="text-xs dimmed">Tasa {{ $rateType === 'BCV' ? 'BCV' : 'paralela' }} Bs. {{ Ui::num($a['rate'], 4) }} ({{ Ui::date($a['rateDate']) }})</span>@endif
    <span wire:loading class="text-xs dimmed">Calculando…</span>
  </div>

  @if ($apuError)<div class="rounded-md border border-orange-200 bg-orange-50 px-3 py-2 text-sm text-orange-900 dark:border-orange-900 dark:bg-orange-950/40 dark:text-orange-200">{{ $apuError }}</div>@endif
  @foreach ($a['warnings'] ?? [] as $w)
    <div class="rounded-md border border-yellow-200 bg-yellow-50 px-3 py-2 text-sm text-yellow-900 dark:border-yellow-900 dark:bg-yellow-950/40 dark:text-yellow-200">{{ $w }}</div>
  @endforeach

  <div class="grid gap-4 lg:grid-cols-3">
    <div class="lg:col-span-2">
      @if ($editing)
        @include('partials.apu-lines-editor', ['found' => $found])
      @elseif ($a)
        @if (Ui::can('PRC_ITEMS', 'edit'))
          <div class="mb-2 flex justify-end"><button type="button" class="btn btn-light btn-sm" wire:click="startEditing">{!! Ui::icon('pencil', 14) !!} Editar insumos</button></div>
        @endif
        @include('partials.apu-tables', ['a' => $a, 'cur' => $currency])
      @endif
    </div>
    <div>
      @if ($a) @include('partials.apu-summary', ['a' => $a, 'cur' => $currency, 'unit' => $t['unit_code']]) @endif
    </div>
  </div>

  <x-modal wire:model="headerOpen" title="Datos de la partida" width="max-w-2xl">
    <form wire:submit="saveHeader" id="hdr-form">
      @include('partials.fields', ['fields' => $itemFields, 'model' => 'form', 'values' => $form, 'editing' => true])
    </form>
    <x-slot:footer>
      <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
      <button type="submit" form="hdr-form" class="btn btn-primary">Guardar</button>
    </x-slot:footer>
  </x-modal>

  <x-modal wire:model="dupOpen" title="Duplicar partida">
    <form wire:submit="duplicate" id="dup-form">
      <x-field label="Código de la copia" for="dup-code" error="dup.code">
        <input id="dup-code" class="input uppercase" wire:model="dupCode" maxlength="30">
      </x-field>
    </form>
    <x-slot:footer>
      <button type="submit" form="dup-form" class="btn btn-primary">Duplicar</button>
    </x-slot:footer>
  </x-modal>
</div>
