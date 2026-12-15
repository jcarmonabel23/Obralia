import { useQuery } from '@tanstack/react-query';
import { get } from '@/api/client';
import type { Currency, ProjectStatus } from '@/api/types';
import { useSession } from '@/store/session';

export interface PortfolioRow {
  id: string; code: string; name: string; status: ProjectStatus; currency_code: Currency; client_name: string | null;
  start_date: string | null; end_date: string | null; is_protected: boolean; closed: boolean;
  original: string; contract: string; valued: string; escalations: string; financialPct: string | null;
  actualPct: string | null; programmedPct: string | null; deviation: string | null; behind: boolean; overdue: boolean;
  lastValuation: string | null; pending: number;
}
export interface PortfolioSummary {
  projects: number; byStatus: Partial<Record<ProjectStatus, number>>; behind: number; overdue: number; pending: number;
  currencies: Partial<Record<Currency, { projects: number; contract: string; valued: string; toValue: string; escalations: string; financialPct: string | null }>>;
}
export type AlertLevel = 'critical' | 'warning' | 'info';
export interface Alert {
  code: string; level: AlertLevel; title: string; message: string | null; date: string; link: string;
  project: { id: string; code: string; name: string } | null;
}
export interface ReportDef {
  code: string; group: string; name: string; description: string; module: string; scope: 'company' | 'project';
  formats: ('pdf' | 'xlsx')[]; path: string; params: Record<string, string>;
}

const company = () => useSession.getState().session?.activeCompany?.id;

export const usePortfolio = (enabled = true) => useQuery({
  queryKey: ['dashboard', company(), 'portfolio'], enabled,
  queryFn: () => get<{ data: { summary: PortfolioSummary; projects: PortfolioRow[]; behindPoints: number } }>('/dashboard/portfolio').then((r) => r.data),
});
export const useAlerts = (enabled = true) => useQuery({
  queryKey: ['dashboard', company(), 'alerts'], enabled, refetchInterval: 5 * 60_000,
  queryFn: () => get<{ data: { alerts: Alert[]; counts: Record<AlertLevel, number> } }>('/dashboard/alerts').then((r) => r.data),
});
export const useReports = () => useQuery({ queryKey: ['dashboard', company(), 'reports'], queryFn: () => get<{ data: ReportDef[] }>('/dashboard/reports').then((r) => r.data) });

export const LEVEL: Record<AlertLevel, { label: string; plural: string; color: string }> = {
  critical: { label: 'Crítica', plural: 'Críticas', color: 'red' },
  warning: { label: 'Advertencia', plural: 'Advertencias', color: 'yellow' },
  info: { label: 'Informativa', plural: 'Informativas', color: 'blue' },
};
