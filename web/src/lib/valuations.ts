import { useQuery, useQueryClient } from '@tanstack/react-query';
import { get } from '@/api/client';
import type { AdvanceRow, AdvanceStatus, ChangeOrderDetail, ChangeOrdersOverview, ClosingDetail, ClosingProject, EscalationDetail, EscalationMethod, EscalationsOverview, EscProject, Deduction, DeductionBase, MeasurementRow, MeasurementSummaryRow, PickerProject, ValProject, ValuationDetail, ValuationStatus, ValuationsOverview } from '@/api/types';

type Answer<T> = { project: ValProject; data: T };
type Page<T> = { data: T[]; meta: { total: number; page: number; perPage: number; lastPage: number } };

export const usePicker = (module: string, q: string, page: number) =>
  useQuery({ queryKey: ['picker', module, q, page], queryFn: () => get<Page<PickerProject>>('/project-picker', { module, q, page }), placeholderData: (p) => p });

export const useValuations = (pid: string) => useQuery({ queryKey: ['valuations', pid, 'list'], queryFn: () => get<Answer<ValuationsOverview>>(`/valuations/${pid}`) });
export const useValuation = (pid: string, vid: string) =>
  useQuery({ queryKey: ['valuations', pid, 'one', vid], queryFn: () => get<Answer<ValuationDetail>>(`/valuations/${pid}/${vid}`) });
export const useAdvances = (pid: string) =>
  useQuery({ queryKey: ['valuations', pid, 'advances'], queryFn: () => get<Answer<{ status: AdvanceStatus; rows: AdvanceRow[] }>>(`/valuations/${pid}/advances`) });
export const useDeductions = (pid: string) =>
  useQuery({ queryKey: ['valuations', pid, 'deductions'], queryFn: () => get<Answer<{ rows: Deduction[]; bases: Record<DeductionBase, string> }>>(`/valuations/${pid}/deductions`) });
export const useMeasurements = (pid: string) =>
  useQuery({ queryKey: ['valuations', pid, 'measurements'], queryFn: () => get<Answer<{ summary: MeasurementSummaryRow[]; rows: MeasurementRow[] }>>(`/measurements/${pid}`) });

export const useChangeOrders = (pid: string) => useQuery({ queryKey: ['valuations', pid, 'changes'], queryFn: () => get<Answer<ChangeOrdersOverview>>(`/change-orders/${pid}`) });
export const useChangeOrder = (pid: string, cid: string) =>
  useQuery({ queryKey: ['valuations', pid, 'change', cid], queryFn: () => get<Answer<ChangeOrderDetail>>(`/change-orders/${pid}/${cid}`) });

export const useEscalations = (pid: string) =>
  useQuery({ queryKey: ['valuations', pid, 'escalations'], queryFn: () => get<{ project: EscProject; data: EscalationsOverview }>(`/escalations/${pid}`) });
export const useEscalation = (pid: string, eid: string) =>
  useQuery({ queryKey: ['valuations', pid, 'escalation', eid], queryFn: () => get<{ project: EscProject; data: EscalationDetail }>(`/escalations/${pid}/${eid}`) });

export const useClosing = (pid: string) =>
  useQuery({ queryKey: ['valuations', pid, 'closing'], queryFn: () => get<{ project: ClosingProject; data: ClosingDetail }>(`/closings/${pid}`) });

/** Métodos de reconsideración, con lo que hace cada uno. */
export const ESC_METHODS: Record<EscalationMethod, { label: string; short: string; help: string }> = {
  POLYNOMIAL: { label: 'Fórmula polinómica', short: 'Polinómica', help: 'Ajusta lo valuado con los índices de cada familia de insumos (mes del presupuesto contra mes de ejecución), según su incidencia en los análisis de precio.' },
  INPUTS: { label: 'Variación de precios de insumos', short: 'Por insumos', help: 'Recalcula cada partida valuada con los precios nuevos de sus insumos (materiales, equipos y mano de obra).' },
  EXCHANGE: { label: 'Diferencial cambiario', short: 'Cambiaria', help: 'Para contratos en bolívares con insumos en divisas: recalcula cada partida valuada con la tasa de la ejecución.' },
};

/** Mediciones, anticipos, actas y valuaciones se afectan entre sí: se refresca todo lo de la obra. */
export function useRefreshValuations(pid: string) {
  const qc = useQueryClient();
  return () => Promise.all([qc.invalidateQueries({ queryKey: ['valuations', pid] }), qc.invalidateQueries({ queryKey: ['schedule', pid] })]);
}

export const VAL_STATUS: Record<ValuationStatus, { label: string; color: string }> = {
  DRAFT: { label: 'Borrador', color: 'gray' },
  SUBMITTED: { label: 'Por aprobar', color: 'yellow' },
  APPROVED: { label: 'Aprobada', color: 'teal' },
};

export const BASES: Record<DeductionBase, string> = { GROSS: 'Monto valuado', NET: 'Neto (después de amortizar)', VAT: 'IVA' };

/** Retenciones frecuentes en contratos de obra, para agregarlas con un clic. */
export const DEDUCTION_PRESETS: Deduction[] = [
  { name: 'Retención de fiel cumplimiento', base: 'GROSS', pct: '5' },
  { name: 'Retención laboral', base: 'GROSS', pct: '5' },
  { name: 'Retención de ISLR', base: 'NET', pct: '2' },
  { name: 'Retención de IVA', base: 'VAT', pct: '75' },
  { name: 'Timbre fiscal (1 × 1000)', base: 'NET', pct: '0.1' },
];

/** Pantallas por obra de valuaciones, en el orden del selector. */
export const VAL_VIEWS = [
  { module: 'VAL_VALUATIONS', route: '/valuaciones/listado', label: 'Valuaciones' },
  { module: 'PRJ_MEASUREMENTS', route: '/obras/mediciones', label: 'Mediciones' },
  { module: 'VAL_ADVANCES', route: '/valuaciones/anticipos', label: 'Anticipos' },
  { module: 'VAL_DEDUCTIONS', route: '/valuaciones/retenciones', label: 'Retenciones' },
  { module: 'VAL_CHANGES', route: '/valuaciones/modificaciones', label: 'Modificaciones' },
  { module: 'ESC_ESCALATIONS', route: '/reconsideraciones/listado', label: 'Reconsideraciones' },
  { module: 'CLS_CLOSING', route: '/cierre/obras', label: 'Cierre' },
] as const;
export type ValView = (typeof VAL_VIEWS)[number]['module'];
