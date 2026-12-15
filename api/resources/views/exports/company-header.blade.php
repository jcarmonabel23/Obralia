<table class="head">
  <tr>
    @include('exports.brand')
    <td class="r" style="width:38%">Fecha: {{ $docDate->format('d/m/Y') }}</td>
  </tr>
</table>
<h1>{{ $title }}</h1>
