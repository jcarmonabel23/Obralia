import { notifications } from '@mantine/notifications';
import { useSession } from '@/store/session';
import type { SessionPayload } from './types';

export class ApiError extends Error {
  constructor(public status: number, public code: string, message: string, public details?: Record<string, string[]> | unknown, public traceId?: string) {
    super(message);
  }
  /** Errores de validación por campo: { campo: 'mensaje' } */
  get fieldErrors(): Record<string, string> {
    const out: Record<string, string> = {};
    if (this.details && typeof this.details === 'object' && !Array.isArray(this.details)) {
      for (const [k, v] of Object.entries(this.details as Record<string, unknown>)) if (Array.isArray(v) && typeof v[0] === 'string') out[k] = v.join(' ');
    }
    return out;
  }
}

type Query = Record<string, string | number | boolean | null | undefined>;
interface Opts { query?: Query; body?: unknown; form?: FormData; noRetry?: boolean; signal?: AbortSignal }

const BASE = '/api/v1';
let refreshing: Promise<boolean> | null = null;

function url(path: string, query?: Query) {
  const qs = new URLSearchParams();
  for (const [k, v] of Object.entries(query ?? {})) if (v !== undefined && v !== null && v !== '') qs.set(k, String(v));
  const s = qs.toString();
  return `${BASE}${path}${s ? `?${s}` : ''}`;
}

/** Renueva el token de acceso con la cookie httpOnly de refresh (una sola vez aunque haya varias peticiones esperando). */
export function refreshSession(): Promise<boolean> {
  if (!refreshing) {
    refreshing = (async () => {
      try {
        const r = await fetch(`${BASE}/auth/refresh`, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!r.ok) {
          useSession.getState().setSession(null, null);
          return false;
        }
        const s = (await r.json()) as SessionPayload;
        useSession.getState().setSession(s, s.accessToken ?? null);
        return true;
      } catch {
        return false;
      } finally {
        setTimeout(() => { refreshing = null; }, 0);
      }
    })();
  }
  return refreshing;
}

export async function api<T = unknown>(method: string, path: string, opts: Opts = {}): Promise<T> {
  const { token, session } = useSession.getState();
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (token) headers.Authorization = `Bearer ${token}`;
  if (session?.activeCompany) headers['X-Company-Id'] = session.activeCompany.id;
  let body: BodyInit | undefined;
  if (opts.form) body = opts.form;
  else if (opts.body !== undefined) { headers['Content-Type'] = 'application/json'; body = JSON.stringify(opts.body); }

  const res = await fetch(url(path, opts.query), { method, headers, body, credentials: 'same-origin', signal: opts.signal });
  if (res.status === 204) return undefined as T;
  const data = await res.json().catch(() => ({}));
  if (res.ok) return data as T;

  const err = data?.error ?? {};
  const e = new ApiError(res.status, err.code ?? 'HTTP_' + res.status, err.message ?? 'Error de comunicación con el servidor.', err.details, err.traceId);

  if (res.status === 401 && !opts.noRetry && token && !path.startsWith('/auth/login') && !path.startsWith('/auth/otp')) {
    if (await refreshSession()) return api<T>(method, path, { ...opts, noRetry: true });
    notifications.show({ color: 'orange', title: 'Sesión finalizada', message: e.message });
  }
  if (e.code === 'COMPANY_CHANGED') {
    // La empresa activa cambió en otra pestaña: se recarga la sesión.
    await refreshSession();
    notifications.show({ color: 'orange', title: 'Empresa cambiada', message: 'La empresa activa cambió en otra ventana. Se actualizó la vista.' });
  }
  throw e;
}

export const get = <T>(path: string, query?: Query, signal?: AbortSignal) => api<T>('GET', path, { query, signal });
export const post = <T>(path: string, body?: unknown) => api<T>('POST', path, { body });
export const put = <T>(path: string, body?: unknown) => api<T>('PUT', path, { body });
export const del = <T>(path: string) => api<T>('DELETE', path);

/** Descarga un archivo generado por la API respetando el nombre que esta indica. */
export async function download(path: string, query?: Query, retried = false): Promise<void> {
  const { token, session } = useSession.getState();
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (token) headers.Authorization = `Bearer ${token}`;
  if (session?.activeCompany) headers['X-Company-Id'] = session.activeCompany.id;
  const res = await fetch(url(path, query), { headers, credentials: 'same-origin' });
  if (res.status === 401 && !retried && (await refreshSession())) return download(path, query, true);
  if (!res.ok) {
    const err = (await res.json().catch(() => ({})))?.error ?? {};
    throw new ApiError(res.status, err.code ?? 'HTTP_' + res.status, err.message ?? 'No se pudo descargar el archivo.', err.details, err.traceId);
  }
  const name = /filename="?([^";]+)"?/.exec(res.headers.get('Content-Disposition') ?? '')?.[1] ?? 'descarga';
  const href = URL.createObjectURL(await res.blob());
  const a = Object.assign(document.createElement('a'), { href, download: name });
  a.click();
  setTimeout(() => URL.revokeObjectURL(href), 10_000);
}

export function notifyError(e: unknown, title = 'No se pudo completar') {
  const msg = e instanceof ApiError ? e.message : 'Error inesperado.';
  const trace = e instanceof ApiError && e.traceId ? ` (ref. ${e.traceId.slice(0, 8)})` : '';
  notifications.show({ color: 'red', title, message: msg + trace });
}
export function notifyOk(message: string) {
  notifications.show({ color: 'teal', message });
}
