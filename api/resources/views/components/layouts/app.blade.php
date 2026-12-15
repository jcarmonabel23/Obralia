@props(['title' => null])
@php
  $ctx = app(\App\Support\Context\RequestContext::class);
  $user = $ctx->user;
  $company = $ctx->company;
  $companies = app(\App\Services\Auth\PermissionResolver::class)->companiesFor($user);
  $prefs = Ui::prefs();
  $rates = Ui::rates();
  $nav = Ui::nav();
  $bell = Ui::can('DASHBOARD') ? Ui::alertCount() : null;
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
  @include('partials.head')
  <meta name="company-id" content="{{ $company?->id }}">
  <meta name="idle-timeout" content="{{ config('obralia.security.idle_timeout_minutes') * 60 }}">
</head>
<body x-data="{ nav: false }" class="bg-[var(--surface)]">
  <form id="idle-logout" method="POST" action="{{ route('logout') }}" class="hidden">@csrf<input type="hidden" name="idle" value="1"></form>

  {{-- Encabezado --}}
  <header class="fixed inset-x-0 top-0 z-40 h-[60px] border-b border-zinc-200 bg-white px-3 dark:border-zinc-700 dark:bg-zinc-800 sm:px-4">
    <div class="flex h-full items-center justify-between gap-3">
      <div class="flex min-w-0 items-center gap-2 sm:gap-3">
        <button type="button" class="btn btn-subtle btn-icon sm:hidden" @click="nav = !nav" aria-label="Menú">{!! Ui::icon('menu-2', 20) !!}</button>
        <a href="{{ url('/') }}" wire:navigate class="hidden items-center gap-1.5 sm:flex">
          <span class="grid h-[30px] w-[30px] place-items-center rounded-lg bg-ocre-700 text-white">{!! Ui::icon('building-factory-2', 18) !!}</span>
          <span class="text-lg font-bold">Obralia</span>
        </a>
        <form method="POST" action="{{ route('company.switch') }}" class="relative">
          @csrf
          <span class="pointer-events-none absolute left-2.5 top-1/2 h-2.5 w-2.5 -translate-y-1/2 rounded-full" style="background: {{ $company?->brand_color ?: '#c2410c' }}"></span>
          <select name="companyId" aria-label="Empresa activa" class="input w-[170px] pl-7 sm:w-[280px]" x-data @change="$el.form.submit()">
            @foreach ($companies as $c)
              <option value="{{ $c['company']->id }}" @selected($c['company']->id === $company?->id)>{{ $c['company']->name }}</option>
            @endforeach
          </select>
        </form>
      </div>

      <div class="flex items-center gap-2">
        <div class="hidden items-center gap-1.5 md:flex">
          @foreach (['BCV', 'PARALLEL'] as $t)
            @php $r = $rates[$t] ?? null; @endphp
            <form method="POST" action="{{ route('prefs') }}">
              @csrf <input type="hidden" name="rateType" value="{{ $t }}">
              <button type="submit" title="{{ $r ? 'Fecha valor '.Ui::date($r['date']).' · fuente '.$r['source'] : 'Sin tasa registrada' }}"
                class="rounded-sm px-2 py-1 text-xs font-semibold {{ $prefs['rateType'] === $t ? ($t === 'BCV' ? 'bg-ocre-700 text-white' : 'bg-piedra-600 text-white') : ($t === 'BCV' ? 'bg-ocre-50 text-ocre-800 dark:bg-ocre-900/40 dark:text-ocre-200' : 'bg-piedra-100 text-piedra-900 dark:bg-zinc-700 dark:text-zinc-200') }}">
                {{ Ui::RATE_LABEL[$t] }}: {{ $r ? 'Bs. '.Ui::num($r['rate'], 2) : '—' }}
              </button>
            </form>
          @endforeach
        </div>
        <form method="POST" action="{{ route('prefs') }}" class="flex rounded-md bg-zinc-100 p-0.5 text-xs dark:bg-zinc-700" aria-label="Moneda de visualización">
          @csrf
          @foreach (['USD' => 'US$', 'VES' => 'Bs.'] as $cur => $lbl)
            <button type="submit" name="currency" value="{{ $cur }}" class="rounded px-2 py-1 font-medium {{ $prefs['currency'] === $cur ? 'bg-white shadow-sm dark:bg-zinc-900' : 'dimmed' }}">{{ $lbl }}</button>
          @endforeach
        </form>
        @if ($bell !== null)
          <a href="{{ Ui::can('DSH_ALERTS') ? url('/tablero/alertas') : url('/') }}" wire:navigate class="btn btn-subtle btn-icon relative" title="{{ $bell['total'] ? $bell['total'].' alerta'.($bell['total'] === 1 ? '' : 's') : 'Sin alertas' }}" aria-label="Alertas: {{ $bell['total'] }}">
            {!! Ui::icon('bell', 18) !!}
            @if ($bell['total'])
              <span class="absolute -right-0.5 -top-0.5 min-w-4 rounded-full px-1 text-center text-[10px] font-bold leading-4 text-white {{ $bell['critical'] ? 'bg-red-600' : 'bg-orange-500' }}">{{ $bell['total'] > 99 ? '99+' : $bell['total'] }}</span>
            @endif
          </a>
        @endif
        <button type="button" x-data class="btn btn-subtle btn-icon hidden sm:inline-flex" @click="$store.theme.toggle()" aria-label="Cambiar tema">
          <span x-show="!$store.theme.dark">{!! Ui::icon('moon', 18) !!}</span><span x-show="$store.theme.dark" x-cloak>{!! Ui::icon('sun', 18) !!}</span>
        </button>
        <div x-data="{ open: false }" class="relative">
          <button type="button" class="flex items-center gap-1.5 rounded-md p-1 hover:bg-zinc-100 dark:hover:bg-zinc-700" @click="open = !open">
            <span class="grid h-7 w-7 place-items-center rounded-full bg-ocre-100 text-sm font-semibold text-ocre-800">{{ mb_substr($user->name, 0, 1) }}</span>
            <span class="hidden text-left lg:block"><span class="block text-sm font-medium leading-tight">{{ $user->name }}</span><span class="block text-xs dimmed">{{ $user->position ?? $user->email }}</span></span>
            {!! Ui::icon('chevron-down', 14) !!}
          </button>
          <div x-show="open" x-cloak @click.outside="open = false" class="absolute right-0 mt-1 w-60 rounded-lg border border-zinc-200 bg-white py-1 text-sm shadow-lg dark:border-zinc-700 dark:bg-zinc-800">
            <div class="px-3 py-1.5 text-xs dimmed">{{ $user->email }}</div>
            @if ($ctx->isCompanyAdmin)
              <div class="px-3 py-1.5 text-xs dimmed">Administrador de {{ $company?->name }}</div>
            @endif
            <a href="{{ url('/mi-cuenta') }}" wire:navigate class="flex items-center gap-2 px-3 py-2 hover:bg-zinc-100 dark:hover:bg-zinc-700">{!! Ui::icon('user-circle', 16) !!} Mi cuenta y sesiones</a>
            <div class="my-1 border-t border-zinc-200 dark:border-zinc-700"></div>
            <form method="POST" action="{{ route('logout') }}">@csrf
              <button type="submit" class="flex w-full items-center gap-2 px-3 py-2 text-red-600 hover:bg-zinc-100 dark:hover:bg-zinc-700">{!! Ui::icon('logout', 16) !!} Cerrar sesión</button>
            </form>
          </div>
        </div>
      </div>
    </div>
  </header>

  {{-- Menú lateral --}}
  <div x-show="nav" x-cloak class="fixed inset-0 z-30 bg-black/30 sm:hidden" @click="nav = false"></div>
  <nav class="fixed bottom-0 left-0 top-[60px] z-30 flex w-[260px] flex-col border-r border-zinc-200 bg-white transition-transform dark:border-zinc-700 dark:bg-zinc-800 sm:translate-x-0"
       :class="nav ? 'translate-x-0' : '-translate-x-full'" aria-label="Módulos">
    <div class="flex-1 space-y-0.5 overflow-y-auto p-2">
      @foreach ($nav as $node)
        @php $p = $node['module']; @endphp
        @if (! $node['children'])
          <a href="{{ Ui::moduleUrl($p) }}" wire:navigate class="nav-link {{ ! $p->is_offline && Ui::isActive($p->route) ? 'active' : '' }} {{ $p->is_offline ? 'opacity-60' : '' }}">
            {!! Ui::icon($p->icon) !!} <span class="flex-1">{{ $p->name }}</span>
            @if ($p->is_offline)<span class="badge bg-zinc-100 text-zinc-500 dark:bg-zinc-700">Próx.</span>@endif
          </a>
        @else
          @php $open = collect($node['children'])->contains(fn ($c) => Ui::isActive($c->route)) || ($p->route && $p->route !== '/' && Ui::isActive($p->route)); @endphp
          <div x-data="{ open: @js($open) }">
            <button type="button" class="nav-link w-full" @click="open = !open" :aria-expanded="open">
              {!! Ui::icon($p->icon) !!} <span class="flex-1 text-left">{{ $p->name }}</span>
              <span class="transition-transform" :class="open ? 'rotate-90' : ''">{!! Ui::icon('chevron-right', 14) !!}</span>
            </button>
            <div x-show="open" @if (! $open) x-cloak @endif class="ml-[18px] space-y-0.5 border-l border-zinc-200 pl-1.5 dark:border-zinc-700">
              @foreach ($node['children'] as $c)
                <a href="{{ Ui::moduleUrl($c) }}" wire:navigate class="nav-link {{ ! $c->is_offline && Ui::isActive($c->route) ? 'active' : '' }} {{ $c->is_offline ? 'opacity-60' : '' }}">
                  {!! Ui::icon($c->icon, 16) !!} <span class="flex-1">{{ $c->name }}</span>
                </a>
              @endforeach
            </div>
          </div>
        @endif
      @endforeach
    </div>
    <div class="py-1.5 text-center text-xs dimmed">{{ $company?->rif }} · Obralia {{ \Illuminate\Support\Str::beforeLast(config('obralia.version'), '.') }}</div>
  </nav>

  <main class="min-h-screen pt-[60px] sm:pl-[260px]">
    <div class="p-4">
      {{ $slot }}
    </div>
  </main>

  @include('partials.overlays')
  @livewireScriptConfig
</body>
</html>
