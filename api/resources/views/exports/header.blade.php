<table class="head">
  <tr>
    <td style="width:60%"><b style="font-size:11px">{{ $company->legal_name ?? $company->name }}</b><br>RIF {{ $company->rif }}<br>{{ $company->address }}</td>
    <td class="r">Fecha: {{ ($docDate ?? $p->budget_date)->format('d/m/Y') }}@if($p->contract_number)<br>Contrato: {{ $p->contract_number }}@endif<br>Moneda: {{ $symbol }}</td>
  </tr>
</table>
<h1>{{ $title }}</h1>
<table class="head" style="margin-bottom:6px">
  <tr><td style="width:60px"><b>Obra:</b></td><td>{{ $p->code }} · {{ $p->name }}</td></tr>
  @if($p->client_name)<tr><td><b>Propietario:</b></td><td>{{ $p->client_name }}</td></tr>@endif
  @if($p->location || $p->city)<tr><td><b>Ubicación:</b></td><td>{{ collect([$p->location, $p->city, $p->state])->filter()->implode(', ') }}</td></tr>@endif
</table>
