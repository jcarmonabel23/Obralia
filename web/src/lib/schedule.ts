import { useQuery, useQueryClient } from '@tanstack/react-query';
import { get } from '@/api/client';
import type { Cashflow, Gantt, PeriodUnit, Predecessor, Resources, ScheduleProject } from '@/api/types';

type Answer<T> = { project: ScheduleProject; data: T };

export const useGantt = (id: string) => useQuery({ queryKey: ['schedule', id, 'gantt'], queryFn: () => get<Answer<Gantt>>(`/schedule/${id}/gantt`) });
export const useCashflow = (id: string, unit: PeriodUnit) =>
  useQuery({ queryKey: ['schedule', id, 'cashflow', unit], queryFn: () => get<Answer<Cashflow>>(`/schedule/${id}/cashflow`, { unit }), placeholderData: (p) => p });
export const useResources = (id: string, unit: PeriodUnit) =>
  useQuery({ queryKey: ['schedule', id, 'resources', unit], queryFn: () => get<Answer<Resources>>(`/schedule/${id}/resources`, { unit }), placeholderData: (p) => p });

/** Cualquier cambio del programa mueve a la vez el Gantt, los desembolsos y los recursos. */
export function useRefreshSchedule(id: string) {
  const qc = useQueryClient();
  return () => qc.invalidateQueries({ queryKey: ['schedule', id] });
}

const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
export const monthName = (m: number) => MONTHS[m];

/** Etiqueta de un período: «ene 26» o la semana «05/01». */
export function periodLabel(key: string, unit: PeriodUnit, long = false) {
  const [y, m, d] = key.split('-');
  if (unit === 'MONTH') return `${MONTHS[Number(m) - 1]} ${long ? y : y.slice(2)}`;
  return long ? `Semana del ${d}/${m}/${y}` : `${d}/${m}`;
}

/** Días desde el 1/1/1970, sin husos horarios. */
export const dayNumber = (iso: string) => {
  const [y, m, d] = iso.slice(0, 10).split('-').map(Number);
  return Date.UTC(y, m - 1, d) / 86_400_000;
};
export const isoFromDay = (n: number) => new Date(n * 86_400_000).toISOString().slice(0, 10);

/** Predecesoras en notación corta: 3FC, 5CC+2, 7FC50%. */
export function predText(list: Predecessor[] = []) {
  return list.map((p) => `${p.number}${p.type === 'FS' ? 'FC' : 'CC'}${p.type === 'FS' && Number(p.pct) < 100 ? `${Number(p.pct)}%` : ''}${p.lag ? (p.lag > 0 ? `+${p.lag}` : p.lag) : ''}`).join(', ');
}

export const WEEKDAYS = [['1', 'Lu'], ['2', 'Ma'], ['3', 'Mi'], ['4', 'Ju'], ['5', 'Vi'], ['6', 'Sá'], ['7', 'Do']] as const;

/** Escala con valores redondos: 0, 25, 50… o 0, 2.000, 4.000… */
export function niceTicks(max: number, count = 4): number[] {
  if (!(max > 0)) return [0, 1];
  const raw = max / count;
  const mag = 10 ** Math.floor(Math.log10(raw));
  const step = [1, 2, 2.5, 5, 10].map((f) => f * mag).find((s) => s >= raw) ?? 10 * mag;
  const top = Math.ceil(max / step) * step;
  return Array.from({ length: Math.round(top / step) + 1 }, (_, i) => i * step);
}
