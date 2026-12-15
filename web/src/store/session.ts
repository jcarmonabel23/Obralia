import { create } from 'zustand';
import type { Currency, Perm, RateType, SessionPayload } from '@/api/types';

const PREFS_KEY = 'obralia.prefs';
function loadPrefs(): { currency: Currency; rateType: RateType; navCollapsed: boolean } {
  try {
    const p = JSON.parse(localStorage.getItem(PREFS_KEY) ?? '{}');
    return { currency: p.currency === 'VES' ? 'VES' : 'USD', rateType: p.rateType === 'PARALLEL' ? 'PARALLEL' : 'BCV', navCollapsed: !!p.navCollapsed };
  } catch {
    return { currency: 'USD', rateType: 'BCV', navCollapsed: false };
  }
}

interface SessionState {
  ready: boolean;
  token: string | null;
  session: SessionPayload | null;
  currency: Currency;
  rateType: RateType;
  navCollapsed: boolean;
  setSession: (s: SessionPayload | null, token?: string | null) => void;
  setToken: (t: string | null) => void;
  setReady: () => void;
  setPrefs: (p: Partial<{ currency: Currency; rateType: RateType; navCollapsed: boolean }>) => void;
}

export const useSession = create<SessionState>((set, get) => ({
  ready: false,
  token: null,
  session: null,
  ...loadPrefs(),
  setSession: (session, token) => set({ session, token: token === undefined ? (session?.accessToken ?? get().token) : token }),
  setToken: (token) => set({ token }),
  setReady: () => set({ ready: true }),
  setPrefs: (p) => {
    set(p);
    const { currency, rateType, navCollapsed } = get();
    try { localStorage.setItem(PREFS_KEY, JSON.stringify({ currency, rateType, navCollapsed })); } catch { /* sin almacenamiento */ }
  },
}));

/** ¿Tiene el permiso en el módulo, para la empresa activa? */
export function can(module: string, perm: Perm = 'access'): boolean {
  const s = useSession.getState().session;
  return !!s?.permissions?.[module]?.includes(perm);
}
export function useCan() {
  const perms = useSession((s) => s.session?.permissions);
  return (module: string, perm: Perm = 'access') => !!perms?.[module]?.includes(perm);
}
