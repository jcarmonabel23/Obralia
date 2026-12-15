<div>
  <x-page-header :title="$c['title']" :subtitle="$c['subtitle'] ?? null">
    @if ($headerView) @include($headerView) @endif
    @if ($canAdd && empty($c['noAdd']))
      <button type="button" class="btn btn-primary" wire:click="create">{!! Ui::icon('plus', 16) !!} Nuevo</button>
    @endif
  </x-page-header>

  <div class="mb-3 flex flex-wrap items-end gap-3">
    @if (empty($c['noSearch']))
      <div class="relative w-full sm:w-[360px]">
        <span class="pointer-events-none absolute left-2.5 top-1/2 -translate-y-1/2 dimmed">{!! Ui::icon('search', 16) !!}</span>
        <input type="search" wire:model.live.debounce.300ms="q" class="input pl-8" placeholder="{{ $c['searchPlaceholder'] ?? 'Buscar… (use * para buscar en cualquier parte)' }}" aria-label="Buscar">
      </div>
    @endif
    @if ($filtersView) @include($filtersView) @endif
    <span wire:loading class="text-xs dimmed">Cargando…</span>
  </div>

  <div class="card overflow-hidden p-0">
    <div class="overflow-x-auto">
      <table class="tbl min-w-[640px]">
        <thead>
          <tr>
            @foreach ($columns as $col)
              <th @class([$col['class'] ?? '', 'num' => in_array($col['type'] ?? '', ['num', 'money'], true), 'hidden '.($col['hide'] ?? '').':table-cell' => isset($col['hide'])])>{{ $col['label'] }}</th>
            @endforeach
            <th class="w-24"></th>
          </tr>
        </thead>
        <tbody>
          @forelse ($rows as $row)
            @php $url = $urlFor($row); @endphp
            <tr wire:key="r-{{ $row['id'] ?? $loop->index }}" @if ($url) class="clickable" x-data @click="if (!$event.target.closest('button,a,input,select')) Livewire.navigate('{{ $url }}')" @endif>
              @foreach ($columns as $col)
                <td @class([$col['class'] ?? '', 'num' => in_array($col['type'] ?? '', ['num', 'money'], true), 'hidden '.($col['hide'] ?? '').':table-cell' => isset($col['hide'])])>{!! $cell($col, $row) !!}</td>
              @endforeach
              <td class="text-right whitespace-nowrap">
                {!! $actionsFor($row) !!}
                @if ($canEdit && empty($c['noEdit']))
                  <button type="button" class="btn btn-subtle btn-icon" wire:click="edit('{{ $row['id'] }}')" title="Editar" aria-label="Editar">{!! Ui::icon('pencil', 16) !!}</button>
                @endif
                @if ($canDel && $deletable($row))
                  <button type="button" class="btn btn-subtle btn-icon text-red-600" title="Eliminar" aria-label="Eliminar" x-data
                          @click="$store.confirm.ask(@js('¿Eliminar «'.($row['code'] ?? $row['name'] ?? $row['title'] ?? '').'»? Esta acción queda registrada en la auditoría.'), () => $wire.delete('{{ $row['id'] }}'), { title: @js('Eliminar '.mb_strtolower($c['entity'] ?? 'registro')), ok: 'Eliminar', danger: true })">{!! Ui::icon('trash', 16) !!}</button>
                @endif
              </td>
            </tr>
          @empty
            <x-empty :cols="count($columns) + 1" :text="$c['empty'] ?? 'Sin registros.'" />
          @endforelse
        </tbody>
      </table>
    </div>
    @include('partials.pager', ['meta' => $meta])
  </div>

  @if (! empty($fields))
    <x-modal wire:model="modal" :title="($editId ? 'Editar ' : 'Nuevo ').mb_strtolower($c['entity'] ?? 'registro')" :width="$c['modalWidth'] ?? 'max-w-2xl'">
      <form wire:submit="save" id="crud-form">
        @include('partials.fields', ['fields' => $fields, 'values' => $form, 'editing' => (bool) $editId])
      </form>
      <x-slot:footer>
        <button type="button" class="btn btn-default" @click="open = false">Cancelar</button>
        <button type="submit" form="crud-form" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">Guardar</button>
      </x-slot:footer>
    </x-modal>
  @endif
</div>
