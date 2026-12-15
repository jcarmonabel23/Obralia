{{-- Botón «Descargar» con enlaces. Variables: $links = [etiqueta => url]. --}}
<x-dropdown width="w-52">
  <x-slot:trigger><button type="button" class="btn btn-default">{!! Ui::icon('download', 16) !!} Descargar {!! Ui::icon('chevron-down', 14) !!}</button></x-slot:trigger>
  @foreach ($links as $label => $href)<a class="menu-item" data-close href="{{ $href }}">{{ $label }}</a>@endforeach
</x-dropdown>
