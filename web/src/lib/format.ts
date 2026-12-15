import { useQuery } from '@tanstack/react-query';
import { get } from '@/api/client';
import type { Currency, LatestRates, RateType } from '@/api/types';
import { useSession } from '@/store/session';

const nf = (d: number) => new Intl.NumberFormat('es-VE', { minimumFractionDigits: d, maximumFractionDigits: d });
const cache: Record<number, Intl.NumberFormat> = {};

export function num(v: string | number | null | undefined, decimals = 2): string {
  if (v === null || v === undefined || v === '') return '—';
  const n = typeof v === 'number' ? v : Number(v);
  if (!Number.isFinite(n)) return String(v);
  return (cache[decimals] ??= nf(decimals)).format(n);
}
export const SYMBOL: Record<Currency, string> = { USD: 'US$', VES: 'Bs.' };
export function money(v: string | number | null | undefined, currency: Currency = 'USD', decimals = 2) {
  return v === null || v === undefined || v === '' ? '—' : `${SYMBOL[currency]} ${num(v, decimals)}`;
}
export function date(v: string | null | undefined) {
  if (!v) return '—';
  const [y, m, d] = v.slice(0, 10).split('-');
  return d ? `${d}/${m}/${y}` : v;
}
export function dateTime(v: string | null | undefined) {
  if (!v) return '—';
  const dt = new Date(v.replace(' ', 'T').replace(/([+-]\d\d)$/, '$1:00'));
  return Number.isNaN(dt.getTime()) ? v : dt.toLocaleString('es-VE', { dateStyle: 'short', timeStyle: 'short' });
}
export const RATE_LABEL: Record<RateType, string> = { BCV: 'BCV', PARALLEL: 'Paralela' };
export const INPUT_TYPE_LABEL = { MATERIAL: 'Materiales', EQUIPMENT: 'Equipos', LABOR: 'Mano de obra' } as const;

export function useLatestRates() {
  const company = useSession((s) => s.session?.activeCompany?.id);
  return useQuery({
    queryKey: ['rates', 'latest', company],
    queryFn: () => get<{ data: LatestRates; today: string }>('/rates/latest'),
    staleTime: 5 * 60_000,
    enabled: !!company,
  });
}

/**
 * Conversión para mostrar: lleva un monto de su moneda a la moneda de visualización elegida en la barra
 * (USD o Bs.) con la tasa elegida (BCV o paralela). Los cálculos oficiales los hace la API.
 */
export function useMoney() {
  const { currency, rateType } = useSession();
  const rates = useLatestRates().data?.data;
  const rate = rates?.[rateType]?.rate ? Number(rates[rateType]!.rate) : null;
  const convert = (v: string | number | null | undefined, from: Currency): number | null => {
    if (v === null || v === undefined || v === '') return null;
    const n = Number(v);
    if (from === currency) return n;
    if (!rate) return null;
    return from === 'USD' ? n * rate : n / rate;
  };
  return {
    currency, rateType, rate,
    convert,
    fmt: (v: string | number | null | undefined, from: Currency, decimals = 2) => {
      const c = convert(v, from);
      return c === null ? (v === null || v === undefined || v === '' ? '—' : `${money(v, from, decimals)} (sin tasa)`) : money(c, currency, decimals);
    },
    /** Monto en la otra moneda (texto secundario). */
    other: (v: string | number | null | undefined, from: Currency, decimals = 2) => {
      if (v === null || v === undefined || v === '' || !rate) return '';
      const n = Number(v);
      const to: Currency = currency === 'USD' ? 'VES' : 'USD';
      const base = from === currency ? n : (convert(v, from) ?? n);
      const val = to === 'VES' ? base * rate : base / rate;
      return money(val, to, decimals);
    },
  };
}

/** Fecha local de hoy en formato AAAA-MM-DD (no la UTC). */
export function today(): string {
  const d = new Date();
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}
