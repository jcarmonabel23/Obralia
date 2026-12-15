import { Badge, Box, Group } from '@mantine/core';
import { CrudPage } from '@/components/CrudPage';
import { refreshSession } from '@/api/client';
import { companyFields } from '../settings/companyFields';

export function CompaniesPage() {
  return (
    <CrudPage<any>
      title="Empresas constructoras" entity="Empresa" module="ADM_COMPANIES" path="/admin/companies"
      subtitle="Cada empresa tiene sus propios datos (aislados en la base de datos), usuarios, permisos, parámetros y bases de precios. Al crearla usted queda como su administrador."
      columns={[
        { key: 'code', label: 'Código', width: 120, render: (c) => <Group gap={6} wrap="nowrap"><Box w={10} h={10} style={{ borderRadius: 10, background: c.brand_color ?? '#c2410c' }} /><b>{c.code}</b></Group> },
        { key: 'name', label: 'Nombre' },
        { key: 'rif', label: 'RIF', width: 130 },
        { key: 'city', label: 'Ciudad', visibleFrom: 'md' },
        { key: 'is_active', label: 'Estado', width: 100, render: (c) => <Badge color={c.is_active ? 'teal' : 'gray'}>{c.is_active ? 'Activa' : 'Suspendida'}</Badge> },
      ]}
      fields={[{ name: 'code', label: 'Código', required: true, upper: true, disabledOnEdit: true }, ...companyFields, { name: 'is_active', label: 'Activa', type: 'switch' }]}
      defaults={{ is_active: true, brand_color: '#c2410c' }}
      canDelete={() => false}
      fromForm={(v) => { setTimeout(() => refreshSession(), 800); return v; }}
      modalSize="xl"
    />
  );
}
