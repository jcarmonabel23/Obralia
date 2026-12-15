@extends('mail.layout')
@section('body')
<p>Hola {{ $name }},</p>
<p>Use este código para completar su ingreso:</p>
<p style="font-size:32px;letter-spacing:8px;font-weight:bold;text-align:center;margin:24px 0">{{ $code }}</p>
<p>Vence en {{ $minutes }} minutos y admite 3 intentos. No lo comparta con nadie.</p>
@endsection
