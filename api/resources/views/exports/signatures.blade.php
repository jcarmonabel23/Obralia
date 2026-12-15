@php $signatures = \App\Support\Export\Branding::signatures(); @endphp
@if($signatures->count())
<table class="sign">
  <tr>@foreach($signatures as $s)<td><div class="line"><b>{{ $s->title }}</b>@if($s->name)<br>{{ $s->name }}@endif @if($s->civ_number)<br>CIV {{ $s->civ_number }}@endif</div></td>@endforeach</tr>
</table>
@endif
