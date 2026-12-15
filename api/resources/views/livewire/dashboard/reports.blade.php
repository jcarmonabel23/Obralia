@php $F = ['pdf' => ['PDF', 'file-type-pdf'], 'xlsx' => ['Excel', 'file-spreadsheet']]; @endphp
<div class="space-y-4">
  <div>
    <h1 class="text-xl font-semibold">Reportes</h1>
    <p class="text-sm dimmed">Los reportes de cada documento (carátula de una valuación, acta de modificación, reconsideración) se descargan desde el documento.</p>
  </div>
  <div class="card">
    <div class="label">Obra para los reportes por obra</div>
    @if ($project)
      <div class="flex max-w-xl items-center gap-2"><span class="input flex-1 truncate">{{ $projectLabel }}</span><button type="button" class="btn btn-default" wire:click="clear">Cambiar</button></div>
    @else
      <div class="relative max-w-xl" x-data="{ open: false }" @click.outside="open = false">
        <input type="search" class="input" placeholder="Buscar por código, nombre o propietario" aria-label="Buscar obra" wire:model.live.debounce.300ms="search" @focus="open = true" @input="open = true">
        <div x-show="open" x-cloak class="absolute z-20 mt-1 w-full overflow-hidden rounded-md border border-zinc-200 bg-white shadow-lg dark:border-zinc-700 dark:bg-zinc-800">
          @forelse ($options as $o)
            <button type="button" class="menu-item w-full text-left" wire:key="po-{{ $o['id'] }}" wire:click="pick('{{ $o['id'] }}', @js($o['code'].' · '.$o['name']))" @click="open = false">{{ $o['code'] }} · {{ $o['name'] }}</button>
          @empty
            <div class="px-3 py-2 text-sm dimmed">Sin obras</div>
          @endforelse
        </div>
      </div>
    @endif
  </div>
  @foreach ($groups as $g)
    <div>
      <b class="mb-2 block">{{ $g }}</b>
      <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        @foreach (array_filter($catalog, fn ($r) => $r['group'] === $g) as $r)
          @php $blocked = $r['scope'] === 'project' && ! $project; @endphp
          <div class="card flex flex-col" wire:key="rp-{{ $r['code'] }}">
            <div class="mb-1 flex items-start justify-between gap-2"><b>{{ $r['name'] }}</b>{!! Ui::badge($r['scope'] === 'company' ? 'Empresa' : 'Por obra', $r['scope'] === 'company' ? 'ocre' : 'gray') !!}</div>
            <p class="mb-3 flex-1 text-sm dimmed">{{ $r['description'] }}</p>
            <div class="flex flex-wrap items-center gap-2">
              @foreach ($r['formats'] as $f)
                @if ($blocked)
                  <button type="button" class="btn btn-default btn-sm" disabled>{!! Ui::icon($F[$f][1], 14) !!} {{ $F[$f][0] }}</button>
                @else
                  <a class="btn btn-default btn-sm" href="{{ route('report.export', ['code' => $r['code'], 'format' => $f] + ($r['scope'] === 'project' ? ['project' => $project] : [])) }}">{!! Ui::icon($F[$f][1], 14) !!} {{ $F[$f][0] }}</a>
                @endif
              @endforeach
              @if ($blocked)<span class="text-xs dimmed">Elija una obra</span>@endif
            </div>
          </div>
        @endforeach
      </div>
    </div>
  @endforeach
  @if (empty($catalog))<p class="dimmed">No tiene reportes disponibles.</p>@endif
</div>
