@if($signatures->count())
<table class="sign">
  @foreach($signatures->chunk(3) as $row)
  <tr>@foreach($row as $s)<td><div class="line"><b>{{ $s->title }}</b><br>{{ $s->name }}@if($s->id_number)<br>C.I. {{ $s->id_number }}@endif @if($s->civ_number)<br>CIV {{ $s->civ_number }}@endif</div></td>@endforeach
  @for($i = $row->count(); $i < 3; $i++)<td></td>@endfor</tr>
  @endforeach
</table>
@endif
