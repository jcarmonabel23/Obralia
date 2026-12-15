import { useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ActionIcon, Badge, Button, Checkbox, Group, Loader, Modal, Select, Stack, Text, TextInput, Tooltip } from '@mantine/core';
import { IconCalculator, IconCopy, IconLock, IconUsers } from '@tabler/icons-react';
import { get, notifyError, notifyOk, post, put } from '@/api/client';
import type { Project } from '@/api/types';
import { CrudPage } from '@/components/CrudPage';
import type { Column } from '@/components/DataTable';
import { DataTable } from '@/components/DataTable';
import type { Field } from '@/components/Fields';
import { PageHeader } from '@/components/PageHeader';
import { CURRENCY_OPTIONS } from '@/lib/catalogs';
import { date, money } from '@/lib/format';
import { useProjectCatalogs, STATUS } from '@/lib/projects';
import { useCan } from '@/store/session';

const PCT_FIELDS = ['social_benefits_pct', 'admin_pct', 'utility_pct', 'financing_pct', 'vat_pct'] as const;
const FORM_FIELDS = ['code', 'name', 'description', 'status', 'contract_number', 'client_name', 'client_rif', 'location', 'city', 'state', 'start_date',
  'duration_days', 'budget_title', 'budget_date', 'price_book_id', 'currency_code', 'rate_type', ...PCT_FIELDS, 'vat_application', 'notes'] as const;

const columns: Column<Project>[] = [
  { key: 'code', label: 'Código', width: 120, render: (r) => <Group gap={4} wrap="nowrap"><span className="mono">{r.code}</span>{r.is_protected && <Tooltip label="Presupuesto protegido"><IconLock size={14} /></Tooltip>}</Group> },
  { key: 'name', label: 'Obra', render: (r) => <><Text size="sm" fw={500}>{r.name}</Text><Text size="xs" c="dimmed">{[r.client_name, r.city].filter(Boolean).join(' · ')}</Text></> },
  { key: 'status', label: 'Estado', width: 150, visibleFrom: 'sm', render: (r) => <Badge variant="light" color={STATUS[r.status].color}>{STATUS[r.status].label}</Badge> },
  { key: 'budget_date', label: 'Fecha', width: 100, visibleFrom: 'md', render: (r) => date(r.budget_date) },
  { key: 'items_count', label: 'Partidas', numeric: true, width: 80, visibleFrom: 'lg' },
  { key: 'total', label: 'Total con IVA', numeric: true, width: 170, render: (r) => <><Text size="sm" fw={600}>{money(r.total, r.currency_code)}</Text>{r.equivalent && <Text size="xs" c="dimmed">{money(r.equivalent.total, r.equivalent.currency)}</Text>}</> },
];

/** Datos de las obras: contrato, parámetros del presupuesto y usuarios asignados. */
export function ProjectsPage() {
  const nav = useNavigate();
  const can = useCan();
  const cats = useProjectCatalogs().data;
  const [status, setStatus] = useState<string | null>(null);
  const [dup, setDup] = useState<Project | null>(null);
  const [team, setTeam] = useState<Project | null>(null);
  const seesBudgets = can('PRJ_BUDGETS', 'view');
  const d = cats?.defaults;
  const def = (v: unknown) => (v === undefined ? undefined : `Empresa: ${v} %`);

  const fields: Field[] = [
    { name: 'code', label: 'Código', upper: true, placeholder: 'Vacío = correlativo automático' },
    { name: 'status', label: 'Estado', type: 'select', options: Object.entries(STATUS).map(([value, s]) => ({ value, label: s.label })), required: true },
    { name: 'name', label: 'Nombre de la obra', required: true, span: 2 },
    { name: 'description', label: 'Descripción', type: 'textarea' },
    { name: 'client_name', label: 'Propietario o ente contratante' },
    { name: 'client_rif', label: 'RIF del propietario', upper: true },
    { name: 'contract_number', label: 'Nº de contrato' },
    { name: 'location', label: 'Ubicación' },
    { name: 'city', label: 'Ciudad' },
    { name: 'state', label: 'Estado (entidad)' },
    { name: 'start_date', label: 'Fecha de inicio', type: 'date' },
    { name: 'duration_days', label: 'Plazo de ejecución (días)', type: 'number', decimals: 0, min: 1 },
    { name: 'budget_title', label: 'Título del presupuesto impreso', placeholder: 'Presupuesto' },
    { name: 'budget_date', label: 'Fecha del presupuesto', type: 'date', required: true, description: 'Define la tasa de cambio que queda congelada' },
    { name: 'currency_code', label: 'Moneda del contrato', type: 'select', options: CURRENCY_OPTIONS, required: true },
    { name: 'rate_type', label: 'Tasa de cambio', type: 'select', options: [{ value: 'BCV', label: 'Oficial BCV' }, { value: 'PARALLEL', label: 'Paralela' }], required: true },
    { name: 'price_book_id', label: 'Base de precios', type: 'select', options: (cats?.priceBooks ?? []).map((b) => ({ value: b.id, label: `${b.code} · ${b.name}` })), span: 2 },
    { name: 'social_benefits_pct', label: 'Prestaciones sociales (FCAS) %', type: 'number', min: 0, placeholder: def(d?.social_benefits_pct) },
    { name: 'admin_pct', label: 'Administración %', type: 'number', min: 0, max: 100, placeholder: def(d?.admin_pct) },
    { name: 'utility_pct', label: 'Utilidad %', type: 'number', min: 0, max: 100, placeholder: def(d?.utility_pct) },
    { name: 'financing_pct', label: 'Financiamiento %', type: 'number', min: 0, max: 100, placeholder: def(d?.financing_pct) },
    { name: 'vat_pct', label: 'IVA %', type: 'number', min: 0, max: 100, placeholder: def(d?.vat_pct) },
    { name: 'vat_application', label: 'Aplicación del IVA', type: 'select', options: [{ value: 'TOTAL', label: 'Sobre el total' }, { value: 'UTILITY', label: 'Solo sobre la utilidad' }], placeholder: 'La de la empresa' },
    { name: 'notes', label: 'Notas', type: 'textarea' },
  ];

  return (
    <>
      <CrudPage<Project>
        title="Obras" entity="Obra" module="PRJ_PROJECTS" path="/projects" columns={columns} fields={fields} modalSize="xl"
        subtitle="Cada obra guarda su moneda, su tasa y sus porcentajes: los cambios posteriores de la empresa no la alteran."
        searchPlaceholder="Buscar por código, nombre, propietario o contrato…"
        params={{ status }}
        filters={<Select placeholder="Todos los estados" clearable value={status} onChange={setStatus} data={Object.entries(STATUS).map(([value, s]) => ({ value, label: s.label }))} w={190} />}
        onRowClick={seesBudgets ? (r) => nav(`/obras/presupuestos/${r.id}`) : undefined}
        canDelete={(r) => r.status === 'BUDGET' && !r.is_protected}
        defaults={{ status: 'BUDGET', budget_date: new Date().toLocaleDateString('en-CA'), currency_code: 'USD', rate_type: 'BCV', price_book_id: cats?.priceBooks[0]?.id ?? null }}
        toForm={(r) => ({ ...r, ...Object.fromEntries(PCT_FIELDS.map((k) => [k, Number(r[k])])) })}
        fromForm={(v) => Object.fromEntries(FORM_FIELDS
          // Un porcentaje vacío no se envía: al crear toma el de la empresa y al editar conserva el actual.
          .filter((k) => !((([...PCT_FIELDS, 'vat_application'] as string[]).includes(k)) && (v[k] === null || v[k] === undefined || v[k] === '')))
          .map((k) => [k, v[k] === '' ? null : (v[k] ?? null)]))}
        rowActions={(r) => (
          <>
            {seesBudgets && <Tooltip label="Presupuesto"><ActionIcon variant="subtle" onClick={() => nav(`/obras/presupuestos/${r.id}`)} aria-label="Presupuesto"><IconCalculator size={16} /></ActionIcon></Tooltip>}
            {can('PRJ_PROJECTS', 'configure') && <Tooltip label="Usuarios asignados"><ActionIcon variant="subtle" onClick={() => setTeam(r)} aria-label="Usuarios asignados"><IconUsers size={16} /></ActionIcon></Tooltip>}
            {can('PRJ_PROJECTS', 'add_new') && <Tooltip label="Duplicar"><ActionIcon variant="subtle" onClick={() => setDup(r)} aria-label="Duplicar"><IconCopy size={16} /></ActionIcon></Tooltip>}
          </>
        )}
      />
      <DuplicateModal project={dup} onClose={() => setDup(null)} />
      <TeamModal project={team} onClose={() => setTeam(null)} />
    </>
  );
}

/** Entrada al módulo de presupuestos: elegir la obra. */
export function BudgetsPage() {
  const nav = useNavigate();
  const [page, setPage] = useState(1);
  const [q, setQ] = useState('');
  const list = useQuery({
    queryKey: ['/projects', { q, page, budgets: true }],
    queryFn: () => get<{ data: Project[]; meta: { total: number; page: number; perPage: number; lastPage: number } }>('/projects', { q, page }),
    placeholderData: (p) => p,
  });
  return (
    <>
      <PageHeader title="Presupuestos" subtitle="Elija una obra para abrir su presupuesto, sus análisis de precios y sus insumos." />
      <TextInput mb="sm" w={{ base: '100%', sm: 360 }} placeholder="Buscar obra…" value={q} onChange={(e) => { setQ(e.currentTarget.value); setPage(1); }} />
      <DataTable columns={columns} rows={list.data?.data} loading={list.isLoading} meta={list.data?.meta} onPage={setPage} onRowClick={(r) => nav(`/obras/presupuestos/${r.id}`)}
        empty="No hay obras a su alcance. Si espera ver alguna, pida que se la asignen." />
    </>
  );
}

function DuplicateModal({ project, onClose }: { project: Project | null; onClose: () => void }) {
  const qc = useQueryClient();
  const [code, setCode] = useState('');
  const [name, setName] = useState('');
  const [busy, setBusy] = useState(false);
  useEffect(() => { if (project) { setCode(`${project.code}-C`.slice(0, 30)); setName(`${project.name} (copia)`.slice(0, 300)); } }, [project]);
  const run = async () => {
    setBusy(true);
    try {
      await post(`/projects/${project!.id}/duplicate`, { code, name });
      notifyOk('Obra duplicada con todo su presupuesto.');
      qc.invalidateQueries({ queryKey: ['/projects'] });
      onClose();
    } catch (e) { notifyError(e, 'No se pudo duplicar'); } finally { setBusy(false); }
  };
  return (
    <Modal opened={!!project} onClose={onClose} title={`Duplicar ${project?.code ?? ''}`}>
      <Stack>
        <TextInput label="Código" value={code} onChange={(e) => setCode(e.currentTarget.value.toUpperCase())} required />
        <TextInput label="Nombre" value={name} onChange={(e) => setName(e.currentTarget.value)} required />
        <Text size="xs" c="dimmed">Se copian partidas, análisis, insumos y precios. La copia queda sin proteger.</Text>
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button onClick={run} loading={busy} disabled={!code || !name}>Duplicar</Button></Group>
      </Stack>
    </Modal>
  );
}

function TeamModal({ project, onClose }: { project: Project | null; onClose: () => void }) {
  const [sel, setSel] = useState<string[]>([]);
  const q = useQuery({
    queryKey: ['project-members', project?.id], enabled: !!project, staleTime: 0,
    queryFn: () => get<{ data: { id: string; name: string; position: string | null; assigned: boolean }[] }>(`/projects/${project!.id}/members`),
  });
  useEffect(() => { if (q.data) setSel(q.data.data.filter((u) => u.assigned).map((u) => u.id)); }, [q.data]);
  const save = async () => {
    try { await put(`/projects/${project!.id}/members`, { userIds: sel }); notifyOk('Usuarios asignados.'); onClose(); } catch (e) { notifyError(e); }
  };
  return (
    <Modal opened={!!project} onClose={onClose} title={`Usuarios de ${project?.code ?? ''}`}>
      <Stack>
        <Text size="sm" c="dimmed">Quien tiene el permiso «Ver todo» ve esta obra aunque no esté marcado. Quien solo tiene «Ver lo propio» necesita estar asignado.</Text>
        {q.isLoading ? <Loader size="sm" /> : (
          <Checkbox.Group value={sel} onChange={setSel}>
            <Stack gap="xs">{q.data?.data.map((u) => <Checkbox key={u.id} value={u.id} label={u.name} description={u.position} />)}</Stack>
          </Checkbox.Group>
        )}
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button onClick={save} disabled={!q.data}>Guardar</Button></Group>
      </Stack>
    </Modal>
  );
}
