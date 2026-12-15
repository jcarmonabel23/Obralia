import { useQuery, useQueryClient } from '@tanstack/react-query';
import { get } from '@/api/client';
import type { Budget, Currency, Project, ProjectStatus } from '@/api/types';
import { useSession } from '@/store/session';

export const STATUS: Record<ProjectStatus, { label: string; color: string }> = {
  BUDGET: { label: 'Presupuesto', color: 'blue' }, IN_PROGRESS: { label: 'En ejecución', color: 'teal' }, SUSPENDED: { label: 'Suspendida', color: 'yellow' },
  FINISHED: { label: 'Terminada', color: 'gray' }, CANCELLED: { label: 'Cancelada', color: 'red' },
};

interface ProjectCatalogs {
  units: { code: string; name: string }[];
  priceBooks: { id: string; code: string; name: string; currency_code: Currency; is_default: boolean }[];
  defaults: Record<string, any>;
}

/** Unidades, bases de precios y parámetros de la empresa para los formularios de obras. */
export function useProjectCatalogs() {
  const company = useSession((s) => s.session?.activeCompany?.id);
  return useQuery({ queryKey: ['project-catalogs', company], queryFn: () => get<ProjectCatalogs>('/projects/lookups/catalogs'), staleTime: 60_000 });
}

export function useBudget(id: string) {
  return useQuery({ queryKey: ['budget', id], queryFn: () => get<{ project: Project; data: Budget }>(`/projects/${id}/budget`) });
}

/** Tras cualquier cambio del presupuesto cambian a la vez renglones, insumos, APU y los totales del listado. */
export function useRefreshBudget(id: string) {
  const qc = useQueryClient();
  return () => Promise.all([
    qc.invalidateQueries({ queryKey: ['budget', id] }), qc.invalidateQueries({ queryKey: ['budget-inputs', id] }),
    qc.invalidateQueries({ queryKey: ['budget-item', id] }), qc.invalidateQueries({ queryKey: ['/projects'] }),
  ]);
}
