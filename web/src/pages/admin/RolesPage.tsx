import { useQuery } from '@tanstack/react-query';
import { Badge, Group } from '@mantine/core';
import { get } from '@/api/client';
import { CrudPage } from '@/components/CrudPage';

export function RolesPage() {
  const perms = useQuery({ queryKey: ['admin-catalog'], queryFn: () => get<{ permissions: { slug: string; name: string }[] }>('/admin/catalog'), staleTime: 300_000 });
  const opts = (perms.data?.permissions ?? []).map((p) => ({ value: p.slug, label: p.name }));
  const name = Object.fromEntries(opts.map((o) => [o.value, o.label]));
  return (
    <CrudPage<any>
      title="Roles" entity="Rol" module="ADM_ROLES" path="/admin/roles"
      subtitle="Plantillas de permisos comunes a todas las empresas. El rol se asigna a un usuario por módulo y por empresa."
      columns={[
        { key: 'code', label: 'Código', width: 130, render: (r) => <><b>{r.code}</b>{r.is_system && <Badge ml={4} size="xs" color="gray">Sistema</Badge>}</> },
        { key: 'name', label: 'Nombre' },
        { key: 'permissions', label: 'Permisos', render: (r) => <Group gap={4}>{(r.permissions ?? []).map((p: string) => <Badge key={p} size="xs" color="gray">{name[p] ?? p}</Badge>)}</Group> },
      ]}
      fields={[
        { name: 'code', label: 'Código', required: true, upper: true, disabledOnEdit: true },
        { name: 'name', label: 'Nombre', required: true },
        { name: 'description', label: 'Descripción', type: 'textarea' },
        { name: 'permissions', label: 'Permisos', type: 'multiselect', options: opts, span: 2 },
        { name: 'is_active', label: 'Activo', type: 'switch' },
      ]}
      defaults={{ permissions: ['access', 'view'], is_active: true }}
      canDelete={(r) => !r.is_system}
      fromForm={(v, editing) => { const { code, name: n, description, permissions, is_active } = v; return editing ? { name: n, description, permissions, is_active } : { code, name: n, description, permissions, is_active }; }}
    />
  );
}
