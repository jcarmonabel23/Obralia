import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Badge, Code, Group, Modal, ScrollArea, Select, SimpleGrid, Tabs, Text, TextInput } from '@mantine/core';
import { useDebouncedValue } from '@mantine/hooks';
import { get } from '@/api/client';
import type { Page } from '@/api/types';
import { DataTable } from '@/components/DataTable';
import { PageHeader } from '@/components/PageHeader';
import { dateTime } from '@/lib/format';

interface DataRow { id: number; table: string; recordId: string; action: 'INSERT' | 'UPDATE' | 'DELETE'; user: string | null; old: Record<string, unknown> | null; new: Record<string, unknown> | null; traceId: string | null; createdAt: string }
interface AccessRow { id: number; event: string; user: string | null; email: string | null; ip: string | null; userAgent: string | null; details: Record<string, unknown> | null; createdAt: string }
const ACTION_COLOR = { INSERT: 'teal', UPDATE: 'blue', DELETE: 'red' } as const;
const EVENT_COLOR = (e: string) => (/FAIL|LOCK|REUSE|INVALID/.test(e) ? 'red' : /OK|LOGIN/.test(e) ? 'teal' : 'gray');

export function AuditPage() {
  return (
    <>
      <PageHeader title="Auditoría" subtitle="Registro inalterable de cambios en los datos y de accesos. Ni siquiera la aplicación puede modificarlo o borrarlo." />
      <Tabs defaultValue="data" keepMounted={false}>
        <Tabs.List mb="sm"><Tabs.Tab value="data">Cambios en datos</Tabs.Tab><Tabs.Tab value="access">Accesos</Tabs.Tab></Tabs.List>
        <Tabs.Panel value="data"><DataLog /></Tabs.Panel>
        <Tabs.Panel value="access"><AccessLog /></Tabs.Panel>
      </Tabs>
    </>
  );
}

function DataLog() {
  const [table, setTable] = useState<string | null>(null);
  const [action, setAction] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [sel, setSel] = useState<DataRow | null>(null);
  const params = { table_name: table, action, page, perPage: 50 };
  const q = useQuery({ queryKey: ['audit-data', params], queryFn: () => get<Page<DataRow> & { tables: string[] }>('/admin/audit/data', params), placeholderData: (p) => p });
  return (
    <>
      <Group mb="sm">
        <Select placeholder="Tabla" clearable searchable data={q.data?.tables ?? []} value={table} onChange={(v) => { setTable(v); setPage(1); }} w={220} />
        <Select placeholder="Acción" clearable data={[{ value: 'INSERT', label: 'Alta' }, { value: 'UPDATE', label: 'Cambio' }, { value: 'DELETE', label: 'Baja' }]} value={action} onChange={(v) => { setAction(v); setPage(1); }} w={140} />
      </Group>
      <DataTable<DataRow>
        rows={q.data?.data} meta={q.data?.meta} onPage={setPage} loading={q.isLoading} onRowClick={setSel}
        columns={[
          { key: 'createdAt', label: 'Fecha', width: 150, render: (r) => dateTime(r.createdAt) },
          { key: 'action', label: 'Acción', width: 90, render: (r) => <Badge color={ACTION_COLOR[r.action]}>{r.action}</Badge> },
          { key: 'table', label: 'Tabla', width: 160 },
          { key: 'summary', label: 'Registro', render: (r) => <Text size="xs" lineClamp={1}>{String((r.new ?? r.old)?.code ?? (r.new ?? r.old)?.name ?? (r.new ?? r.old)?.email ?? r.recordId)}</Text> },
          { key: 'user', label: 'Usuario', render: (r) => <Text size="xs">{r.user ?? 'Sistema'}</Text>, visibleFrom: 'md' },
        ]}
      />
      <Modal opened={!!sel} onClose={() => setSel(null)} title={sel ? `${sel.action} · ${sel.table}` : ''} size="xl">
        {sel && <Diff row={sel} />}
      </Modal>
    </>
  );
}

function Diff({ row }: { row: DataRow }) {
  const keys = [...new Set([...Object.keys(row.old ?? {}), ...Object.keys(row.new ?? {})])].filter((k) => !['updated_at'].includes(k));
  const changed = keys.filter((k) => JSON.stringify(row.old?.[k]) !== JSON.stringify(row.new?.[k]));
  const show = row.action === 'UPDATE' ? changed : keys;
  return (
    <ScrollArea.Autosize mah="65vh">
      <Text size="xs" c="dimmed" mb="xs">{dateTime(row.createdAt)} · {row.user ?? 'Sistema'} · traza {row.traceId ?? '—'}</Text>
      <SimpleGrid cols={3} spacing={4}>
        <Text size="xs" fw={600}>Campo</Text><Text size="xs" fw={600}>Antes</Text><Text size="xs" fw={600}>Después</Text>
        {show.map((k) => [
          <Text key={k + 'k'} size="xs" ff="monospace">{k}</Text>,
          <Code key={k + 'o'} block>{JSON.stringify(row.old?.[k] ?? null)}</Code>,
          <Code key={k + 'n'} block>{JSON.stringify(row.new?.[k] ?? null)}</Code>,
        ])}
      </SimpleGrid>
    </ScrollArea.Autosize>
  );
}

function AccessLog() {
  const [q, setQ] = useState('');
  const [dq] = useDebouncedValue(q, 300);
  const [page, setPage] = useState(1);
  const params = { q: dq, page, perPage: 50 };
  const list = useQuery({ queryKey: ['audit-access', params], queryFn: () => get<Page<AccessRow>>('/admin/audit/access', params), placeholderData: (p) => p });
  return (
    <>
      <TextInput mb="sm" placeholder="Buscar por correo" value={q} onChange={(e) => { setQ(e.currentTarget.value); setPage(1); }} w={300} />
      <DataTable<AccessRow>
        rows={list.data?.data} meta={list.data?.meta} onPage={setPage} loading={list.isLoading}
        columns={[
          { key: 'createdAt', label: 'Fecha', width: 150, render: (r) => dateTime(r.createdAt) },
          { key: 'event', label: 'Evento', width: 170, render: (r) => <Badge color={EVENT_COLOR(r.event)}>{r.event}</Badge> },
          { key: 'email', label: 'Usuario', render: (r) => <Text size="xs">{r.user ?? ''} {r.email ? `<${r.email}>` : ''}</Text> },
          { key: 'ip', label: 'IP', width: 120, visibleFrom: 'md' },
          { key: 'userAgent', label: 'Navegador', visibleFrom: 'lg', render: (r) => <Text size="xs" lineClamp={1}>{r.userAgent}</Text> },
        ]}
      />
    </>
  );
}
