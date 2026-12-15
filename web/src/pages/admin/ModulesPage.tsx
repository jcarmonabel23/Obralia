import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Badge, Switch, Text, TextInput } from '@mantine/core';
import { get, notifyError, notifyOk, put } from '@/api/client';
import { DataTable } from '@/components/DataTable';
import { PageHeader } from '@/components/PageHeader';
import { useCan } from '@/store/session';

interface Mod { id: string; code: string; parent_code: string | null; name: string; scope: string; is_active: boolean; is_offline: boolean; offline_message: string | null; order_list: number }

export function ModulesPage() {
  const can = useCan();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['admin-modules'], queryFn: () => get<{ data: Mod[] }>('/admin/modules') });
  const edit = can('ADM_MODULES', 'edit');
  const upd = async (m: Mod, patch: Partial<Mod>) => {
    try { await put(`/admin/modules/${m.id}`, patch); notifyOk('Módulo actualizado.'); qc.invalidateQueries({ queryKey: ['admin-modules'] }); } catch (e) { notifyError(e); }
  };
  return (
    <>
      <PageHeader title="Módulos" subtitle="Encienda o apague módulos para toda la plataforma. Un módulo «fuera de línea» se muestra con su mensaje y la API lo rechaza (503)." />
      <DataTable<Mod>
        rows={q.data?.data} loading={q.isLoading}
        columns={[
          { key: 'code', label: 'Código', width: 150, render: (m) => <Text size="sm" ff="monospace" pl={m.parent_code ? 'md' : 0}>{m.code}</Text> },
          { key: 'name', label: 'Nombre', render: (m) => edit ? <TextInput size="xs" defaultValue={m.name} onBlur={(e) => e.currentTarget.value !== m.name && upd(m, { name: e.currentTarget.value })} /> : m.name },
          { key: 'scope', label: 'Alcance', width: 100, render: (m) => <Badge color={m.scope === 'platform' ? 'grape' : m.scope === 'global' ? 'blue' : 'gray'}>{({ company: 'Empresa', global: 'Global', platform: 'Plataforma' } as Record<string, string>)[m.scope]}</Badge> },
          { key: 'is_offline', label: 'Fuera de línea', width: 120, render: (m) => <Switch checked={m.is_offline} disabled={!edit} onChange={(e) => upd(m, { is_offline: e.currentTarget.checked })} /> },
          { key: 'offline_message', label: 'Mensaje', render: (m) => edit ? <TextInput size="xs" defaultValue={m.offline_message ?? ''} onBlur={(e) => e.currentTarget.value !== (m.offline_message ?? '') && upd(m, { offline_message: e.currentTarget.value || null })} /> : m.offline_message },
        ]}
      />
    </>
  );
}
