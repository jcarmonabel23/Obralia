@php $logo = \App\Support\Export\Branding::logo($company); @endphp
@if($logo)<td style="width:130px; padding-right:8px"><img src="{{ $logo }}" style="max-width:120px; max-height:48px" alt=""></td>@endif
<td><b style="font-size:11px">{{ $company->legal_name ?? $company->name }}</b><br>RIF {{ $company->rif }}<br>{{ $company->address }}@if($company->civ_number)<br>CIV {{ $company->civ_number }}@endif</td>
