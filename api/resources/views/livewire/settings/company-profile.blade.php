<div class="space-y-4">
  <x-page-header title="Datos de la empresa" subtitle="Aparecen en presupuestos, valuaciones y reportes." />
  <form wire:submit="save" class="card max-w-[900px]">
    <fieldset @disabled(! $editable)>
      @include('partials.fields', ['fields' => $fields, 'values' => $form])
    </fieldset>
    @if ($editable)
      <div class="mt-4 flex justify-end"><button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Guardar</button></div>
    @endif
  </form>

  <form wire:submit="saveReports" class="card max-w-[900px]">
    <h3 class="mb-1 text-base">Logo y firmas de los reportes</h3>
    <p class="mb-4 text-sm dimmed">Se imprimen en los PDF: el logo en el encabezado y las firmas al pie.</p>
    <fieldset @disabled(! $editable) class="space-y-5">
      <div class="flex flex-wrap items-start gap-4">
        <div class="grid h-24 w-60 place-items-center overflow-hidden rounded-md border border-dashed border-zinc-300 bg-white p-2 dark:border-zinc-600">
          @if ($logoPreview)<img src="{{ $logoPreview }}" alt="Logo de la empresa" class="max-h-full max-w-full object-contain">@else<span class="text-sm dimmed">Sin logo</span>@endif
        </div>
        <div class="space-y-2 text-sm">
          @if ($editable)
            <div class="flex flex-wrap gap-2">
              <label class="btn btn-default cursor-pointer">{!! Ui::icon('upload', 16) !!} {{ $logoPreview ? 'Cambiar logo' : 'Cargar logo' }}
                <input type="file" class="sr-only" accept="image/png,image/jpeg" wire:model="logo"></label>
              @if ($logoPreview)<button type="button" class="btn btn-subtle text-red-600" x-data @click="$store.confirm.ask('Se quitará el logo de la empresa y dejará de salir en los reportes.', () => $wire.removeLogo(), { title: 'Quitar logo', ok: 'Quitar', danger: true })">Quitar</button>@endif
            </div>
            <div wire:loading wire:target="logo" class="dimmed">Cargando…</div>
          @endif
          <p class="text-xs dimmed">PNG o JPG de hasta {{ $maxKb / 1024 }} MB. Se reduce a 600 × 240 px como máximo.</p>
          @error('logo')<div class="field-error">{{ $message }}</div>@enderror
          <label class="inline-flex items-center gap-2"><input type="checkbox" wire:model="showLogo" class="h-4 w-4 accent-ocre-700" @disabled(! $logoPreview)> Mostrar el logo en los reportes</label>
        </div>
      </div>

      <div>
        <div class="mb-2 text-sm font-semibold">Firmas</div>
        <div class="grid gap-3 md:grid-cols-3">
          @foreach ($signatures as $i => $s)
            <div class="rounded-md border border-zinc-200 p-3 dark:border-zinc-700" wire:key="sig-{{ $s['position'] }}">
              <div class="mb-2 flex items-center justify-between"><b class="text-sm">{{ $s['title'] }}</b>
                <label class="inline-flex items-center gap-1.5 text-xs"><input type="checkbox" wire:model="signatures.{{ $i }}.is_active" class="h-3.5 w-3.5 accent-ocre-700"> Imprimir</label></div>
              <label class="label" for="sig-name-{{ $i }}">Nombre</label>
              <input id="sig-name-{{ $i }}" class="input @error('signatures.'.$i.'.name') is-invalid @enderror" wire:model="signatures.{{ $i }}.name" maxlength="150" placeholder="Ing. Nombre Apellido">
              @error('signatures.'.$i.'.name')<div class="field-error">{{ $message }}</div>@enderror
              <label class="label mt-2" for="sig-civ-{{ $i }}">CIV</label>
              <input id="sig-civ-{{ $i }}" class="input @error('signatures.'.$i.'.civ_number') is-invalid @enderror" wire:model="signatures.{{ $i }}.civ_number" maxlength="30" placeholder="123.456">
              @error('signatures.'.$i.'.civ_number')<div class="field-error">{{ $message }}</div>@enderror
            </div>
          @endforeach
        </div>
        <p class="mt-2 text-xs dimmed">Si deja el nombre vacío, el reporte imprime la línea de firma con el cargo para firmar a mano.</p>
      </div>
    </fieldset>
    @if ($editable)
      <div class="mt-4 flex justify-end"><button type="submit" class="btn btn-primary" wire:loading.attr="disabled">Guardar logo y firmas</button></div>
    @endif
  </form>
</div>
