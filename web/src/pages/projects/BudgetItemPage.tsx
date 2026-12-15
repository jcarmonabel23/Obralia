import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { ActionIcon, Alert, Anchor, Badge, Button, Divider, Grid, Group, Loader, Modal, NumberInput, SegmentedControl, Stack, Text, Title, Tooltip } from '@mantine/core';
import { IconArrowLeft, IconChevronLeft, IconChevronRight, IconDownload, IconPencil, IconTargetArrow } from '@tabler/icons-react';
import { ApiError, download, get, notifyError, notifyOk, post, put } from '@/api/client';
import type { Apu, BudgetItemDetail, Input, Project, ProjectInputs } from '@/api/types';
import { ApuSummary, ApuTables } from '@/components/ApuView';
import { LinesEditor, type EditLine, type LookupInput } from '@/components/ApuLinesEditor';
import { Fields, type Field } from '@/components/Fields';
import { money, num } from '@/lib/format';
import { useBudget, useProjectCatalogs, useRefreshBudget } from '@/lib/projects';
import { useCan } from '@/store/session';

type Detail = { project: Project; data: BudgetItemDetail; apu: Apu | null };
const PCTS = [['social_benefits_pct', 'Prestaciones (FCAS) %'], ['admin_pct', 'Administración %'], ['utility_pct', 'Utilidad %'], ['financing_pct', 'Financiamiento %']] as const;
/** Los insumos que aún no están en la obra llevan este prefijo: la API los copia de la base al guardar. */
const BOOK = 'book:';

const toLines = (d: BudgetItemDetail): EditLine[] => d.lines.map((l) => ({ input_id: l.project_input_id, quantity: Number(l.quantity), waste_pct: l.waste_pct, depreciation: l.depreciation, input: l.input }));

/** Análisis de precio de una partida dentro de la obra. */
export function BudgetItemPage() {
  const { id, itemId } = useParams() as { id: string; itemId: string };
  const nav = useNavigate();
  const can = useCan();
  const refresh = useRefreshBudget(id);
  const budget = useBudget(id).data?.data;
  const books = useProjectCatalogs().data?.priceBooks ?? [];
  const q = useQuery({ queryKey: ['budget-item', id, itemId], queryFn: () => get<Detail>(`/projects/${id}/budget/items/${itemId}`) });
  const [editing, setEditing] = useState(false);
  const [lines, setLines] = useState<EditLine[]>([]);
  const [dataOpen, setDataOpen] = useState(false);
  const [solveOpen, setSolveOpen] = useState(false);
  useEffect(() => { if (q.data) setLines(toLines(q.data.data)); setEditing(false); }, [q.data]);

  if (q.isLoading) return <Loader />;
  if (!q.data?.apu) return <Alert color="red">{q.error instanceof ApiError ? q.error.message : 'Partida no encontrada.'}</Alert>;
  const { project: p, data: t, apu: a } = q.data;
  const cur = p.currency_code;
  const edit = can('PRJ_BUDGETS', 'edit') && !p.is_protected;
  const bookId = books.some((b) => b.id === p.price_book_id) ? p.price_book_id : (books[0]?.id ?? null);
  const siblings = budget?.items.filter((r) => r.row_type === 'ITEM') ?? [];
  const at = siblings.findIndex((r) => r.id === itemId);
  const go = (n: number) => nav(`/obras/presupuestos/${id}/partidas/${siblings[n].id}`);

  // Primero los insumos que la obra ya tiene (con su precio propio) y luego los de la base de precios.
  const lookup = async (type: string, term: string): Promise<LookupInput[]> => {
    const [own, book] = await Promise.all([
      get<ProjectInputs>(`/projects/${id}/budget/inputs`),
      bookId ? get<{ data: Input[] }>('/projects/lookups/inputs', { price_book_id: bookId, input_type: type, q: term }) : Promise.resolve({ data: [] as Input[] }),
    ]);
    const s = term.replace(/^\*/, '').toLowerCase();
    const mine = own.data.filter((i) => i.input_type === type && `${i.code} ${i.description}`.toLowerCase().includes(s)).slice(0, 30);
    const known = new Set(mine.map((i) => `${i.code}|${i.description}`));
    return [
      ...mine.map((i) => ({ ...i, hint: `en la obra, ${money(i.price, i.currency_code)}` })),
      ...book.data.filter((i) => !known.has(`${i.code}|${i.description}`)).map((i) => ({ ...i, id: BOOK + i.id, hint: `${money(i.price, i.currency_code)}` })),
    ];
  };
  const saveLines = async () => {
    try {
      const nz = (v: number | string | null) => (v === '' ? null : v);
      await put(`/projects/${id}/budget/items/${itemId}/lines`, {
        lines: lines.map((l) => ({
          ...(l.input_id.startsWith(BOOK) ? { input_id: l.input_id.slice(BOOK.length) } : { project_input_id: l.input_id }),
          quantity: Number(l.quantity), waste_pct: nz(l.waste_pct), depreciation: nz(l.depreciation),
        })),
      });
      setEditing(false);
      await refresh();
      notifyOk('Análisis guardado y partida recalculada.');
    } catch (e) { notifyError(e); }
  };

  return (
    <Stack>
      <Group justify="space-between" align="flex-start" wrap="wrap">
        <Stack gap={4} maw={860}>
          <Anchor size="sm" onClick={() => nav(`/obras/presupuestos/${id}`)}><Group gap={4}><IconArrowLeft size={14} />{p.code} · {p.name}</Group></Anchor>
          <Group gap="xs">
            <Title order={3}>Partida {t.alt_number || t.number}</Title>
            {(t.code || t.covenin_code) && <Badge variant="outline" className="mono">{[t.code, t.covenin_code].filter(Boolean).join(' · ')}</Badge>}
            {p.is_protected && <Badge color="dark">Protegido</Badge>}
          </Group>
          <Text style={{ whiteSpace: 'pre-line' }}>{t.description}</Text>
          <Text size="sm" c="dimmed">Cantidad <b>{num(t.quantity, 2)} {t.unit_code ?? ''}</b> · rendimiento <b>{num(t.yield, 4)}</b> {t.unit_code ?? 'und'}/día{t.notes ? ` · ${t.notes}` : ''}</Text>
        </Stack>
        <Group gap="xs">
          <ActionIcon variant="default" size="lg" disabled={at <= 0} onClick={() => go(at - 1)} aria-label="Partida anterior"><IconChevronLeft size={18} /></ActionIcon>
          <ActionIcon variant="default" size="lg" disabled={at < 0 || at >= siblings.length - 1} onClick={() => go(at + 1)} aria-label="Partida siguiente"><IconChevronRight size={18} /></ActionIcon>
          {edit && <Button variant="default" leftSection={<IconPencil size={16} />} onClick={() => setDataOpen(true)}>Datos y precio</Button>}
          {edit && <Button variant="default" leftSection={<IconTargetArrow size={16} />} onClick={() => setSolveOpen(true)}>Llegar a un precio</Button>}
          {can('PRJ_BUDGETS', 'download') && <Tooltip label="Descargar este análisis en PDF"><ActionIcon variant="default" size="lg" aria-label="Descargar PDF" onClick={() => download(`/projects/${id}/budget/export`, { doc: 'apu', format: 'pdf', itemId }).catch((e) => notifyError(e))}><IconDownload size={18} /></ActionIcon></Tooltip>}
        </Group>
      </Group>

      {a.warnings.map((w) => <Alert key={w} color="yellow" py="xs">{w}</Alert>)}
      <Grid>
        <Grid.Col span={{ base: 12, lg: 8 }}>
          {editing
            ? <LinesEditor lines={lines} setLines={setLines} lookupKey={['project', id, bookId]} lookup={lookup} onSave={saveLines} onCancel={() => { setEditing(false); setLines(toLines(t)); }} />
            : (
              <Stack>
                {edit && <Group justify="flex-end"><Button size="xs" variant="light" leftSection={<IconPencil size={14} />} onClick={() => setEditing(true)}>Editar insumos</Button></Group>}
                <ApuTables a={a} cur={cur} />
              </Stack>
            )}
        </Grid.Col>
        <Grid.Col span={{ base: 12, lg: 4 }}>
          <ApuSummary a={a} cur={cur} unit={t.unit_code}>
            <Divider my="sm" />
            {t.assumed_price !== null && <Group justify="space-between"><Text size="sm" c="orange" fw={600}>Precio asumido</Text><Text fw={700} c="orange">{money(t.assumed_price, cur)}</Text></Group>}
            <Group justify="space-between"><Text size="sm">Total de la partida</Text><Text fw={700}>{money(t.total, cur)}</Text></Group>
            {a.rate && <Text size="xs" c="dimmed">Tasa congelada en la obra: Bs. {num(a.rate, 4)} por US$.</Text>}
          </ApuSummary>
        </Grid.Col>
      </Grid>
      <DataModal opened={dataOpen} onClose={() => setDataOpen(false)} item={t} project={p} onDone={refresh} />
      <SolveModal opened={solveOpen} onClose={() => setSolveOpen(false)} item={t} project={p} current={a.unitPrice} onDone={refresh} />
    </Stack>
  );
}

function DataModal({ opened, onClose, item, project: p, onDone }: { opened: boolean; onClose: () => void; item: BudgetItemDetail; project: Project; onDone: () => Promise<unknown> }) {
  const units = (useProjectCatalogs().data?.units ?? []).map((u) => ({ value: u.code, label: u.code }));
  const [v, setV] = useState<Record<string, any>>({});
  const [errors, setErrors] = useState<Record<string, string>>({});
  useEffect(() => {
    if (!opened) return;
    const n = (x: string | null) => (x === null ? null : Number(x));
    setErrors({});
    setV({ ...item, quantity: n(item.quantity), yield: n(item.yield), assumed_price: n(item.assumed_price), ...Object.fromEntries(PCTS.map(([k]) => [k, n(item[k])])) });
  }, [opened, item]);
  const fields: Field[] = [
    { name: 'code', label: 'Código', upper: true },
    { name: 'covenin_code', label: 'Código COVENIN', upper: true },
    { name: 'description', label: 'Descripción', type: 'textarea', required: true },
    { name: 'unit_code', label: 'Unidad', type: 'select', options: units },
    { name: 'alt_number', label: 'Nº alterno', placeholder: `Vacío = ${item.number}` },
    { name: 'quantity', label: 'Cantidad', type: 'number', min: 0, required: true },
    { name: 'yield', label: 'Rendimiento (unidades por día)', type: 'number', min: 0, decimals: 6, required: true },
    { name: 'assumed_price', label: 'Precio unitario asumido', type: 'number', min: 0, span: 2, description: 'Con un valor aquí, la partida usa este precio en vez del que resulta de su análisis. Déjelo vacío para usar el calculado.' },
    ...PCTS.map(([name, label]): Field => ({ name, label, type: 'number', min: 0, decimals: 6, placeholder: `El de la obra: ${num(p[name], 2)}` })),
    { name: 'notes', label: 'Notas', type: 'textarea' },
  ];
  const save = async () => {
    try {
      await put(`/projects/${p.id}/budget/items/${item.id}`, Object.fromEntries(fields.map((f) => [f.name, v[f.name] === '' ? null : (v[f.name] ?? null)])));
      await onDone();
      notifyOk('Partida actualizada.');
      onClose();
    } catch (e) { if (e instanceof ApiError) setErrors(e.fieldErrors); notifyError(e); }
  };
  return (
    <Modal opened={opened} onClose={onClose} title={`Partida ${item.alt_number || item.number}`} size="lg">
      <Fields fields={fields} values={v} errors={errors} onChange={(n, x) => setV((s) => ({ ...s, [n]: x }))} />
      <Group justify="flex-end" mt="md"><Button variant="default" onClick={onClose}>Cancelar</Button><Button onClick={save}>Guardar</Button></Group>
    </Modal>
  );
}

interface Solved { field: 'utility_pct' | 'yield'; value: string; before: string; achieved: string }

/** Recálculo inverso: qué utilidad o rendimiento hace falta para un precio dado. Primero simula; aplicar es aparte. */
function SolveModal({ opened, onClose, item, project: p, current, onDone }: { opened: boolean; onClose: () => void; item: BudgetItemDetail; project: Project; current: string; onDone: () => Promise<unknown> }) {
  const [target, setTarget] = useState<number | string>('');
  const [method, setMethod] = useState('UTILITY');
  const [res, setRes] = useState<Solved | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  useEffect(() => { if (opened) { setTarget(Number(current)); setRes(null); setError(null); } }, [opened, current]);
  const call = async (apply: boolean) => {
    setError(null);
    setBusy(true);
    try {
      const r = await post<{ data: Solved }>(`/projects/${p.id}/budget/items/${item.id}/solve`, { target_price: target, method, apply });
      if (!apply) return setRes(r.data);
      await onDone();
      notifyOk(`Precio unitario: ${money(r.data.achieved, p.currency_code)}.`);
      onClose();
    } catch (e) { setRes(null); setError(e instanceof ApiError ? e.message : 'Error inesperado.'); } finally { setBusy(false); }
  };
  const label = res?.field === 'yield' ? 'Rendimiento' : 'Utilidad';
  return (
    <Modal opened={opened} onClose={onClose} title="Llegar a un precio unitario">
      <Stack>
        <Text size="sm">Precio calculado hoy: <b>{money(current, p.currency_code)}</b></Text>
        <NumberInput label="Precio unitario deseado" value={target} onChange={(v) => { setTarget(v); setRes(null); }} min={0} decimalScale={4} decimalSeparator="," thousandSeparator="." data-autofocus />
        <div><Text size="sm" fw={500} mb={4}>Ajustando</Text>
          <SegmentedControl fullWidth value={method} onChange={(v) => { setMethod(v); setRes(null); }} data={[{ value: 'UTILITY', label: 'La utilidad' }, { value: 'YIELD', label: 'El rendimiento' }]} /></div>
        {error && <Alert color="orange">{error}</Alert>}
        {res && (
          <Alert color="teal">
            {label}: de {num(res.before, 4)} a <b>{num(res.value, 4)}</b>{res.field === 'yield' ? ` ${item.unit_code ?? 'und'}/día` : ' %'}. El precio queda en <b>{money(res.achieved, p.currency_code)}</b>.
            {item.assumed_price !== null && ' Se quitará el precio asumido.'}
          </Alert>
        )}
        <Group justify="flex-end">
          <Button variant="default" onClick={() => call(false)} loading={busy} disabled={!Number(target)}>Calcular</Button>
          <Button onClick={() => call(true)} disabled={!res || busy}>Aplicar a la partida</Button>
        </Group>
      </Stack>
    </Modal>
  );
}
