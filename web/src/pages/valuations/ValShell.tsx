import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Anchor, Badge, Group, SegmentedControl, Stack, Text, TextInput, Title } from '@mantine/core';
import { IconArrowLeft } from '@tabler/icons-react';
import type { PickerProject, ValProject } from '@/api/types';
import type { Column } from '@/components/DataTable';
import { DataTable } from '@/components/DataTable';
import { PageHeader } from '@/components/PageHeader';
import { date, money } from '@/lib/format';
import { STATUS } from '@/lib/projects';
import { usePicker, VAL_VIEWS, type ValView } from '@/lib/valuations';
import { useCan } from '@/store/session';

const HELP: Record<ValView, string> = {
  VAL_VALUATIONS: 'Elija una obra. Para valuar, su presupuesto debe estar protegido.',
  PRJ_MEASUREMENTS: 'Elija una obra para cargar o aprobar sus mediciones.',
  VAL_ADVANCES: 'Elija una obra para registrar su anticipo y ver cuánto falta por amortizar.',
  VAL_DEDUCTIONS: 'Elija una obra para definir las retenciones de su carátula.',
  VAL_CHANGES: 'Elija una obra para tramitar aumentos, disminuciones y obras extras. Su presupuesto debe estar protegido.',
  ESC_ESCALATIONS: 'Elija una obra para reconsiderar los precios de sus valuaciones aprobadas.',
  CLS_CLOSING: 'Elija una obra para ver su cuadro de cierre y tramitar el cierre y el acta de terminación.',
};

const columns: Column<PickerProject>[] = [
  { key: 'code', label: 'Código', width: 120, render: (r) => <span className="mono">{r.code}</span> },
  { key: 'name', label: 'Obra', render: (r) => <><Text size="sm" fw={500}>{r.name}</Text><Text size="xs" c="dimmed">{[r.client_name, r.city].filter(Boolean).join(' · ')}</Text></> },
  { key: 'status', label: 'Estado', width: 150, visibleFrom: 'sm', render: (r) => <Badge color={STATUS[r.status].color}>{STATUS[r.status].label}</Badge> },
  { key: 'is_protected', label: 'Presupuesto', width: 130, visibleFrom: 'md', render: (r) => r.is_protected ? <Badge variant="light" color="teal">Protegido</Badge> : <Badge variant="light" color="gray">Abierto</Badge> },
  { key: 'subtotal', label: 'Contrato sin IVA', width: 170, numeric: true, visibleFrom: 'md', render: (r) => money(r.subtotal, r.currency_code) },
  { key: 'start_date', label: 'Inicio', width: 110, visibleFrom: 'lg', render: (r) => date(r.start_date) },
];

/** Entrada a una pantalla por obra: las obras a su alcance en esa pantalla. */
export function ValProjectsPage({ module }: { module: ValView }) {
  const nav = useNavigate();
  const view = VAL_VIEWS.find((v) => v.module === module)!;
  const [page, setPage] = useState(1);
  const [q, setQ] = useState('');
  const list = usePicker(module, q, page);
  return (
    <>
      <PageHeader title={view.label} subtitle={HELP[module]} />
      <TextInput mb="sm" w={{ base: '100%', sm: 360 }} placeholder="Buscar obra…" value={q} onChange={(e) => { setQ(e.currentTarget.value); setPage(1); }} />
      <DataTable columns={columns} rows={list.data?.data} loading={list.isLoading} meta={list.data?.meta} onPage={setPage} onRowClick={(r) => nav(`${view.route}/${r.id}`)}
        empty="No hay obras a su alcance. Si espera ver alguna, pida que se la asignen." />
    </>
  );
}

/** Encabezado común: obra y cambio entre valuaciones, mediciones, anticipos, retenciones y modificaciones. */
export function ValHeader({ project: p, current, actions, back }: { project: ValProject; current: ValView; actions?: React.ReactNode; back?: { label: string; to: string } }) {
  const nav = useNavigate();
  const can = useCan();
  const views = VAL_VIEWS.filter((v) => can(v.module, 'view'));
  const view = VAL_VIEWS.find((v) => v.module === current)!;
  const to = back ?? { label: view.label, to: view.route };
  return (
    <Stack gap="sm" mb="sm">
      <Group justify="space-between" align="flex-start" wrap="wrap">
        <Stack gap={4} maw={760}>
          <Anchor size="sm" onClick={() => nav(to.to)}><Group gap={4}><IconArrowLeft size={14} />{to.label}</Group></Anchor>
          <Title order={3}>{p.name}</Title>
          <Group gap="xs">
            <Badge variant="outline" className="mono">{p.code}</Badge><Badge color={STATUS[p.status].color}>{STATUS[p.status].label}</Badge>
            {p.is_protected ? <Badge variant="light" color="teal">Presupuesto protegido</Badge> : <Badge variant="light" color="gray">Presupuesto abierto</Badge>}
          </Group>
        </Stack>
        {actions && <Group gap="xs">{actions}</Group>}
      </Group>
      {views.length > 1 && !back && (
        <SegmentedControl w="fit-content" value={current} onChange={(m) => nav(`${VAL_VIEWS.find((v) => v.module === m)!.route}/${p.id}`)}
          data={views.map((v) => ({ value: v.module, label: v.label }))} />
      )}
    </Stack>
  );
}

/** Cifra con rótulo, para las franjas de resumen. */
export function Stat({ label, value, hint }: { label: string; value: React.ReactNode; hint?: React.ReactNode }) {
  return <div><Text size="xs" c="dimmed">{label}</Text><Text fw={600}>{value}</Text>{hint && <Text size="xs" c="dimmed">{hint}</Text>}</div>;
}
