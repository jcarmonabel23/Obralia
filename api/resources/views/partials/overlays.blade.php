{{-- Avisos y confirmación (stores de Alpine definidos en resources/js/app.js). --}}
<div class="fixed top-3 right-3 z-[60] flex w-80 max-w-[calc(100vw-1.5rem)] flex-col gap-2" x-data aria-live="polite">
  <template x-for="t in $store.toasts.items" :key="t.id">
    <div class="flex items-start gap-2 rounded-lg border bg-white p-3 text-sm shadow-lg dark:bg-zinc-800"
         :class="{ 'border-red-300 dark:border-red-700': t.type === 'error', 'border-amber-300 dark:border-amber-700': t.type === 'warning', 'border-emerald-300 dark:border-emerald-700': t.type === 'success', 'border-zinc-200 dark:border-zinc-700': t.type === 'info' }">
      <span class="mt-1 h-2 w-2 shrink-0 rounded-full" :class="{ 'bg-red-500': t.type === 'error', 'bg-amber-500': t.type === 'warning', 'bg-emerald-500': t.type === 'success', 'bg-sky-500': t.type === 'info' }"></span>
      <span class="flex-1" x-text="t.message"></span>
      <button type="button" class="dimmed hover:text-zinc-900 dark:hover:text-white" @click="$store.toasts.remove(t.id)" aria-label="Cerrar">{!! Ui::icon('x', 14) !!}</button>
    </div>
  </template>
</div>

<div x-data x-cloak x-show="$store.confirm.open" class="fixed inset-0 z-[70] flex items-center justify-center bg-black/40 p-4 backdrop-blur-[2px]"
     @keydown.escape.window="$store.confirm.cancel()">
  <div class="w-full max-w-sm rounded-lg bg-white p-5 shadow-xl dark:bg-zinc-800" @click.outside="$store.confirm.cancel()" role="dialog" aria-modal="true">
    <h3 class="mb-2 text-base" x-text="$store.confirm.title"></h3>
    <p class="mb-4 text-sm dimmed whitespace-pre-line" x-text="$store.confirm.message"></p>
    <div class="flex justify-end gap-2">
      <button type="button" class="btn btn-default" @click="$store.confirm.cancel()">Cancelar</button>
      <button type="button" class="btn" :class="$store.confirm.danger ? 'btn-danger' : 'btn-primary'" @click="$store.confirm.accept()" x-text="$store.confirm.okLabel"></button>
    </div>
  </div>
</div>

@if (session('toast') || session('toast-error'))
  <script nonce="{{ Vite::cspNonce() }}">
    window.addEventListener('DOMContentLoaded', () => window.dispatchEvent(new CustomEvent('toast', { detail: @json(['message' => session('toast') ?? session('toast-error'), 'type' => session('toast-error') ? 'error' : 'success']) })));
  </script>
@endif
