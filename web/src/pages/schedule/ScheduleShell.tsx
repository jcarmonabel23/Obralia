import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { Alert, Anchor, Badge, Group, Paper, SegmentedControl, SimpleGrid, Stack, Text, TextInput, Title, Tooltip } from '@mantine/core';
import { IconAlertTriangle, IconArrowLeft } from '@tabler/icons-react';
import { get } from '@/api/client';
import type { ScheduleProject, ScheduleSummary } from '@/api/types';
import type { Column } from '@/components/DataTable';
import { DataTable } from '@/components/DataTable';
import { PageHeader } from '@/components/PageHeader';
import { date, num } from '@/lib/format';
import { STATUS } from '@/lib/projects';
import { useCan } from '@/store/session';

export const VIEWS = [
  { module: 'SCH_GANTT', route: '/cronograma/gantt', label: 'Programa' },
  { module: 'SCH_CASHFLOW', route: '/cronograma/desembolsos', label: 'Desembolsos y curva S' },
  { module: 'SCH_RESOURCES', route: '/cronograma/recursos', label: 'Personal y equipos' },
] as const;
type View = (typeof VIEWS)[number];

const columns: Column<ScheduleProject & { client_name?: string | null; city?: string | null }>[] = [
  { key: 'code', label: 'Código', width: 120, render: (r) => <span className="mono">{r.code}</span> },
  { key: 'name', label: 'Obra', render: (r) => <><Text size="sm" fw={500}>{r.name}</Text><Text size="xs" c="dimmed">{[r.client_name, r.city].filter(Boolean).join(' · ')}</Text></> },
  { key: 'status', label: 'Estado', width: 150, visibleFrom: 'sm', render: (r) => <Badge color={STATUS[r.status].color}>{STATUS[r.status].label}</Badge> },
  { key: 'start_date', label: 'Inicio', width: 110, visibleFrom: 'md', render: (r) => date(r.start_date) },
  { key: 'duration_days', label: 'Plazo (días)', width: 110, numeric: true, visibleFrom: 'md', render: (r) => r.duration_days ?? '—' },
];

/** Entrada a cada pantalla del cronograma: las obras a su alcance en esa pantalla. */
export function ScheduleProjectsPage({ module }: { module: View['module'] }) {
  const nav = useNavigate();
  const view = VIEWS.find((v) => v.module === module)!;
  const [page, setPage] = useState(1);
  const [q, setQ] = useState('');
  const list = useQuery({
    queryKey: ['schedule-projects', module, q, page],
    queryFn: () => get<{ data: ScheduleProject[]; meta: { total: number; page: number; perPage: number; lastPage: number } }>('/schedule/projects', { module, q, page }),
    placeholderData: (p) => p,
  });
  return (
    <>
      <PageHeader title={view.label} subtitle="Elija una obra. El cronograma se calcula con las cantidades y los rendimientos de su presupuesto." />
      <TextInput mb="sm" w={{ base: '100%', sm: 360 }} placeholder="Buscar obra…" value={q} onChange={(e) => { setQ(e.currentTarget.value); setPage(1); }} />
      <DataTable columns={columns} rows={list.data?.data} loading={list.isLoading} meta={list.data?.meta} onPage={setPage} onRowClick={(r) => nav(`${view.route}/${r.id}`)}
        empty="No hay obras a su alcance. Si espera ver alguna, pida que se la asignen." />
    </>
  );
}

/** Encabezado común: obra, cambio entre las tres vistas y cifras del programa. */
export function ScheduleHeader({ project: p, summary: s, current, actions }: { project: ScheduleProject; summary: ScheduleSummary; current: View['module']; actions?: React.ReactNode }) {
  const nav = useNavigate();
  const can = useCan();
  const views = VIEWS.filter((v) => can(v.module, 'view'));
  const view = VIEWS.find((v) => v.module === current)!;
  const stat = (label: string, value: React.ReactNode, hint?: React.ReactNode) => (
    <div><Text size="xs" c="dimmed">{label}</Text><Text fw={600}>{value}</Text>{hint && <Text size="xs" c="dimmed">{hint}</Text>}</div>
  );
  return (
    <Stack gap="sm" mb="sm">
      <Group justify="space-between" align="flex-start" wrap="wrap">
        <Stack gap={4} maw={760}>
          <Anchor size="sm" onClick={() => nav(view.route)}><Group gap={4}><IconArrowLeft size={14} />{view.label}</Group></Anchor>
          <Title order={3}>{p.name}</Title>
          <Group gap="xs"><Badge variant="outline" className="mono">{p.code}</Badge><Badge color={STATUS[p.status].color}>{STATUS[p.status].label}</Badge></Group>
        </Stack>
        {actions && <Group gap="xs">{actions}</Group>}
      </Group>
      {views.length > 1 && (
        <SegmentedControl w="fit-content" value={current} onChange={(m) => nav(`${VIEWS.find((v) => v.module === m)!.route}/${p.id}`)}
          data={views.map((v) => ({ value: v.module, label: v.label }))} />
      )}
      <Paper withBorder radius="md" p="sm">
        <SimpleGrid cols={{ base: 2, sm: 5 }}>
          {stat('Inicio', date(s.start), s.startAssumed ? 'Fecha del presupuesto: la obra no tiene fecha de inicio' : null)}
          {stat('Fin programado', date(s.finish))}
          {stat('Duración', `${num(s.workDays, 0)} días laborables`, `${num(s.calendarDays, 0)} días continuos`)}
          {stat('Plazo del contrato', s.contractDays ? `${num(s.contractDays, 0)} días` : '—', s.deadline ? `Vence el ${date(s.deadline)}` : 'Sin plazo cargado')}
          {stat('Línea base', s.baseline ? s.baseline.name : 'Ninguna', s.baseline
            ? (s.baseline.delay > 0 ? `Termina ${s.baseline.delay} día(s) después` : s.baseline.delay < 0 ? `Termina ${-s.baseline.delay} día(s) antes` : 'Termina el mismo día')
            : null)}
        </SimpleGrid>
      </Paper>
      {s.overrun > 0 && (
        <Alert color="orange" py="xs" icon={<IconAlertTriangle size={16} />}>
          El programa termina {s.overrun} día(s) después del plazo del contrato. Aumente cuadrillas en la ruta crítica o solape partidas.
        </Alert>
      )}
      {s.capped > 0 && (
        <Tooltip label="Una partida calculada en más de 10 años suele indicar un rendimiento mal cargado en su análisis.">
          <Alert color="yellow" py="xs">{s.capped} partida(s) se limitaron a 3.650 días laborables. Revise su rendimiento o fije la duración.</Alert>
        </Tooltip>
      )}
    </Stack>
  );
}
