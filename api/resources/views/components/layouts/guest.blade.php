@props(['title' => null])
<!DOCTYPE html>
<html lang="es">
<head>
  @include('partials.head')
</head>
<body class="min-h-screen bg-gradient-to-br from-ocre-50 via-piedra-50 to-piedra-100 dark:from-zinc-900 dark:via-zinc-900 dark:to-zinc-800">
  <main class="flex min-h-screen items-center justify-center p-4">
    <div class="w-full max-w-[420px] space-y-6">
      <div class="flex items-center justify-center gap-2.5">
        <div class="grid h-10 w-10 place-items-center rounded-[10px] bg-ocre-700 text-white">{!! Ui::icon('building-factory-2', 24) !!}</div>
        <div>
          <div class="text-2xl font-bold leading-tight text-zinc-800 dark:text-zinc-100">Obralia</div>
          <div class="text-xs dimmed">Control de obras · presupuestos · APU</div>
        </div>
      </div>
      <div class="rounded-xl border border-zinc-200 bg-white p-7 shadow-sm dark:border-zinc-700 dark:bg-zinc-800">
        {{ $slot }}
      </div>
    </div>
  </main>
  @include('partials.overlays')
  @livewireScriptConfig
</body>
</html>
