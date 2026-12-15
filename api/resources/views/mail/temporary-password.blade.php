@extends('mail.layout')
@section('body')
<p>Hola {{ $name }},</p>
<p>{{ $reason }}@if($companyName) ({{ $companyName }})@endif. Su contraseña temporal es:</p>
<p style="font-size:20px;font-family:monospace;font-weight:bold;text-align:center;margin:24px 0">{{ $password }}</p>
<p>Al ingresar deberá cambiarla. Esta contraseña no se volverá a mostrar.</p>
@endsection
