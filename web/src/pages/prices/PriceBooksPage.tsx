import { Badge } from '@mantine/core';
import { CrudPage } from '@/components/CrudPage';
import type { PriceBook } from '@/api/types';
import { CURRENCY_OPTIONS } from '@/lib/catalogs';
import { date, num } from '@/lib/format';
import { useQueryClient } from '@tanstack/react-query';

export function PriceBooksPage() {
  const qc = useQueryClient();
  return (
    <CrudPage<PriceBook>
      title="Bases de precios" entity="Base de precios" module="PRC_BOOKS" path="/prices/books"
      subtitle="Cada base agrupa insumos y partidas con su moneda y fecha de precios."
      columns={[
        { key: 'code', label: 'Código', width: 150, render: (r) => <><b>{r.code}</b> {r.is_default && <Badge ml={4} size="xs">Predeterminada</Badge>}</> },
        { key: 'name', label: 'Nombre' },
        { key: 'currency_code', label: 'Moneda', width: 80 },
        { key: 'price_date', label: 'Fecha precios', width: 110, render: (r) => date(r.price_date), visibleFrom: 'md' },
        { key: 'items_count', label: 'Partidas', numeric: true, render: (r) => num(r.items_count, 0) },
        { key: 'inputs', label: 'Insumos', numeric: true, render: (r) => num((r.materials_count ?? 0) + (r.equipment_count ?? 0) + (r.labor_count ?? 0), 0) },
      ]}
      fields={[
        { name: 'code', label: 'Código', required: true, upper: true, description: 'Mayúsculas, números, guion' },
        { name: 'name', label: 'Nombre', required: true },
        { name: 'currency_code', label: 'Moneda', type: 'select', required: true, options: CURRENCY_OPTIONS },
        { name: 'price_date', label: 'Fecha de los precios', type: 'date' },
        { name: 'description', label: 'Descripción', type: 'textarea' },
        { name: 'is_default', label: 'Base predeterminada', type: 'switch' },
        { name: 'is_active', label: 'Activa', type: 'switch' },
      ]}
      defaults={{ currency_code: 'USD', is_active: true, is_default: false }}
      canDelete={(r) => !r.is_default}
      fromForm={(v) => { qc.invalidateQueries({ queryKey: ['catalogs'] }); return v; }}
    />
  );
}
