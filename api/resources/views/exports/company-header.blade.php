<table class="head">
  <tr>
    <td style="width:60%"><b style="font-size:11px">{{ $company->legal_name ?? $company->name }}</b><br>RIF {{ $company->rif }}<br>{{ $company->address }}</td>
    <td class="r">Fecha: {{ $docDate->format('d/m/Y') }}</td>
  </tr>
</table>
<h1>{{ $title }}</h1>
