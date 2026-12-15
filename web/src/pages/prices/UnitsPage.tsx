import { Badge } from '@mantine/core';
import { CrudPage } from '@/components/CrudPage';

export function UnitsPage() {
  return (
    <CrudPage<{ id: string; code: string; name: string; is_active: boolean }>
      title="Unidades de medida" entity="Unidad" module="PRC_UNITS" path="/prices/units" perPage={50}
      columns={[
        { key: 'code', label: 'Código', width: 140, render: (r) => <b>{r.code}</b> },
        { key: 'name', label: 'Nombre' },
        { key: 'is_active', label: 'Estado', width: 100, render: (r) => <Badge color={r.is_active ? 'teal' : 'gray'}>{r.is_active ? 'Activa' : 'Inactiva'}</Badge> },
      ]}
      fields={[
        { name: 'code', label: 'Código', required: true, upper: true },
        { name: 'name', label: 'Nombre', required: true },
        { name: 'is_active', label: 'Activa', type: 'switch' },
      ]}
      defaults={{ is_active: true }}
    />
  );
}
