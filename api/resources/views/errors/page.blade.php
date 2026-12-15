@php
  $friendly = [
    403 => ['Sin acceso', 'No tiene permiso para esta acción en la empresa activa. Si lo necesita, pídalo al administrador de la empresa.'],
    404 => ['Página no encontrada', 'El registro o la página que busca no existe.'],
    419 => ['La página venció', 'Vuelva a cargar la página e intente de nuevo.'],
    429 => ['Demasiados intentos', 'Espere un momento e intente de nuevo.'],
    503 => ['No disponible', 'El módulo está en mantenimiento.'],
  ];
  [$title, $text] = $friendly[$status] ?? ['Ocurrió un error', 'Intente de nuevo en unos minutos.'];
  if (isset($message) && $message && ! str_starts_with($code ?? '', 'HTTP_')) { $text = $message; }
@endphp
<!DOCTYPE html>
<html lang="es">
<head>@include('partials.head', ['title' => $title])</head>
<body class="bg-[var(--surface)]">
  <main class="flex min-h-screen items-center justify-center p-6">
    <div class="card max-w-md p-8 text-center">
      <div class="mx-auto mb-3 grid h-14 w-14 place-items-center rounded-full bg-ocre-50 text-ocre-700 dark:bg-ocre-900/40">{!! Ui::icon($status === 404 ? 'map-off' : 'clock-hour-4', 30) !!}</div>
      <h1 class="mb-2 text-xl">{{ $title }}</h1>
      <p class="mb-5 text-sm dimmed">{{ $text }}</p>
      <a href="{{ url('/') }}" class="btn btn-light">Ir al inicio</a>
    </div>
  </main>
</body>
</html>
