import { useQuery } from '@tanstack/react-query';
import { get } from '@/api/client';
import type { Currency, InputType } from '@/api/types';
import { useSession } from '@/store/session';

export interface Catalogs {
  units: { code: string; name: string }[];
  families: { id: string; input_type: InputType; code: string; name: string }[];
  priceBooks: { id: string; code: string; name: string; currency_code: Currency; is_default: boolean }[];
}
export function useCatalogs() {
  const company = useSession((s) => s.session?.activeCompany?.id);
  return useQuery({ queryKey: ['catalogs', company], queryFn: () => get<Catalogs>('/prices/lookups/catalogs'), staleTime: 60_000 });
}
export const CURRENCY_OPTIONS = [{ value: 'USD', label: 'US$ – Dólar' }, { value: 'VES', label: 'Bs. – Bolívar' }];
export const INPUT_TYPE_OPTIONS = [{ value: 'MATERIAL', label: 'Material' }, { value: 'EQUIPMENT', label: 'Equipo' }, { value: 'LABOR', label: 'Mano de obra' }];
