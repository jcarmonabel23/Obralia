// Interfaz web de Obralia. Livewire (con Alpine) se empaqueta aquí; el layout usa @livewireScriptConfig.
import { Livewire, Alpine } from '../../vendor/livewire/livewire/dist/livewire.esm';
import './charts';

const companyId = () => document.querySelector('meta[name="company-id"]')?.content ?? '';

// Cada petición de Livewire declara la empresa con que se dibujó la página (si otra pestaña la cambió, 409).
Livewire.hook('request', ({ options, fail }) => {
  options.headers = { ...(options.headers ?? {}), 'X-Company-Id': companyId() };
  fail(({ status, preventDefault }) => {
    if (status === 401 || status === 419) { preventDefault(); window.location.href = '/ingresar'; }
    else if (status === 409) { preventDefault(); window.location.reload(); }
  });
});

// Avisos (toasts): $dispatch('toast', { message, type }) desde Alpine o $this->dispatch('toast', ...) desde Livewire.
Alpine.store('toasts', {
  items: [],
  push(message, type = 'success') {
    const id = Date.now() + Math.random();
    this.items.push({ id, message, type });
    setTimeout(() => this.remove(id), type === 'error' ? 7000 : 4500);
  },
  remove(id) { this.items = this.items.filter((t) => t.id !== id); },
});
window.addEventListener('toast', (e) => {
  const d = Array.isArray(e.detail) ? e.detail[0] : e.detail;
  if (d?.message) Alpine.store('toasts').push(d.message, d.type ?? 'success');
});

// Confirmación propia (no usa window.confirm):
// $store.confirm.ask('¿Eliminar?', () => $wire.borrar(id), { danger: true, ok: 'Eliminar' })
Alpine.store('confirm', {
  open: false, title: 'Confirmar', message: '', okLabel: 'Confirmar', danger: false, action: null,
  ask(message, action, opts = {}) {
    Object.assign(this, { open: true, message, action, title: opts.title ?? 'Confirmar', okLabel: opts.ok ?? 'Confirmar', danger: !!opts.danger });
  },
  accept() { const a = this.action; this.open = false; this.action = null; if (a) a(); },
  cancel() { this.open = false; this.action = null; },
});

// Tema claro / oscuro (se guarda en el navegador; el <head> lo aplica antes de pintar).
Alpine.store('theme', {
  dark: document.documentElement.classList.contains('dark'),
  toggle() {
    this.dark = !this.dark;
    document.documentElement.classList.toggle('dark', this.dark);
    try { localStorage.setItem('obralia.theme', this.dark ? 'dark' : 'light'); } catch { /* sin almacenamiento */ }
  },
});

// Cierre por inactividad: tras el tiempo de la sesión sin uso, cierra la sesión en el servidor.
let idleTimer;
const resetIdle = () => {
  const el = document.querySelector('meta[name="idle-timeout"]');
  if (!el) return;
  clearTimeout(idleTimer);
  idleTimer = setTimeout(() => document.getElementById('idle-logout')?.submit(), Number(el.content) * 1000);
};
['mousedown', 'keydown', 'touchstart', 'scroll'].forEach((e) => window.addEventListener(e, resetIdle, { passive: true }));
document.addEventListener('livewire:navigated', resetIdle);

window.Alpine = Alpine;
Livewire.start();
