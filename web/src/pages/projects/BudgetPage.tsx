import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import {
  ActionIcon, Alert, Anchor, Badge, Button, Checkbox, Group, Loader, Menu, Modal, NumberInput, Paper, Progress, Select, SimpleGrid, Stack, Switch, Table, Tabs, Text, Textarea, TextInput, Title,
} from '@mantine/core';
import { useDebouncedValue } from '@mantine/hooks';
import { modals } from '@mantine/modals';
import {
  IconArrowDown, IconArrowLeft, IconArrowUp, IconChartGantt, IconChevronDown, IconFileInvoice, IconCurrencyDollar, IconDotsVertical, IconDownload, IconFolderPlus, IconLock, IconLockOpen, IconPencil, IconPercentage,
  IconPlus, IconRefresh, IconSearch, IconSortAscending, IconTrash,
} from '@tabler/icons-react';
import { api, del, download, get, notifyError, notifyOk, post, put } from '@/api/client';
import type { Budget, BudgetRow, ItemTemplate, Project } from '@/api/types';
import { date, money, num, RATE_LABEL } from '@/lib/format';
import { STATUS, useBudget, useProjectCatalogs, useRefreshBudget } from '@/lib/projects';
import { useCan } from '@/store/session';
import { BudgetInputs } from './BudgetInputs';

/** Presupuesto de una obra: partidas por capítulo, insumos y resumen. */
export function BudgetPage() {
  const id = useParams().id!;
  const nav = useNavigate();
  const can = useCan();
  const q = useBudget(id);
  const refresh = useRefreshBudget(id);
  const [tab, setTab] = useState<string | null>('items');
  const [adding, setAdding] = useState<{ before: string | null } | null>(null);
  const [chapter, setChapter] = useState<{ row?: BudgetRow; before: string | null } | null>(null);
  const [vat, setVat] = useState(true);
  const [busy, setBusy] = useState(false);

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Obra no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: b } = q.data;
  const edit = can('PRJ_BUDGETS', 'edit') && !p.is_protected;
  const base = `/projects/${id}/budget`;

  const run = async (fn: () => Promise<unknown>, ok?: string | ((r: any) => string)) => {
    setBusy(true);
    try {
      const r = await fn();
      await refresh();
      if (ok) notifyOk(typeof ok === 'string' ? ok : ok(r));
    } catch (e) { notifyError(e); } finally { setBusy(false); }
  };
  const changed = (r: { changed: number }) => (r.changed ? `${r.changed} partida(s) cambiaron de precio.` : 'Ninguna partida cambió de precio.');
  const ask = (title: string, text: string, fn: () => void, color?: string) =>
    modals.openConfirmModal({ title, children: <Text size="sm">{text}</Text>, labels: { confirm: 'Continuar', cancel: 'Cancelar' }, confirmProps: { color }, onConfirm: fn });
  const addBlank = () => run(async () => {
    const r = await post<{ data: { id: string } }>(`${base}/items`, { row_type: 'ITEM', description: 'PARTIDA NUEVA', quantity: 1 });
    nav(`/obras/presupuestos/${id}/partidas/${r.data.id}`);
  });
  const save = async (doc: string, format: string) => {
    setBusy(true);
    try { await download(`${base}/export`, { doc, format, vat: vat ? 1 : 0 }); } catch (e) { notifyError(e, 'No se pudo descargar'); } finally { setBusy(false); }
  };

  return (
    <Stack>
      <Group justify="space-between" align="flex-start" wrap="wrap">
        <Stack gap={4} maw={760}>
          <Anchor size="sm" onClick={() => nav('/obras/presupuestos')}><Group gap={4}><IconArrowLeft size={14} />Presupuestos</Group></Anchor>
          <Title order={3}>{p.name}</Title>
          <Group gap="xs">
            <Badge variant="outline" className="mono">{p.code}</Badge>
            <Badge variant="light" color={STATUS[p.status].color}>{STATUS[p.status].label}</Badge>
            {p.is_protected && <Badge color="dark" leftSection={<IconLock size={11} />}>Protegido</Badge>}
            <Text size="sm" c="dimmed">
              {date(p.budget_date)}{p.budget_rate ? ` · tasa ${RATE_LABEL[p.rate_type]} Bs. ${num(p.budget_rate, 4)} (${date(p.budget_rate_date)})` : ' · sin tasa de cambio'}
            </Text>
          </Group>
        </Stack>
        <Group gap="xs">
          {can('SCH_GANTT', 'view') && <Button variant="default" leftSection={<IconChartGantt size={16} />} onClick={() => nav(`/cronograma/gantt/${id}`)}>Cronograma</Button>}
          {can('VAL_VALUATIONS', 'view') && <Button variant="default" leftSection={<IconFileInvoice size={16} />} onClick={() => nav(`/valuaciones/listado/${id}`)}>Valuaciones</Button>}
          {edit && <Button leftSection={<IconPlus size={16} />} onClick={() => setAdding({ before: null })}>Agregar partidas</Button>}
          {edit && <Button variant="default" leftSection={<IconFolderPlus size={16} />} onClick={() => setChapter({ before: null })}>Capítulo</Button>}
          {(edit || can('PRJ_BUDGETS', 'configure')) && (
            <Menu position="bottom-end" width={300}>
              <Menu.Target><Button variant="default" rightSection={<IconChevronDown size={14} />} loading={busy}>Operaciones</Button></Menu.Target>
              <Menu.Dropdown>
                {edit && (
                  <>
                    <Menu.Item leftSection={<IconPlus size={16} />} onClick={addBlank}>Partida en blanco</Menu.Item>
                    <Menu.Item leftSection={<IconSortAscending size={16} />} onClick={() => run(() => post(`${base}/sort`), 'Partidas ordenadas por código COVENIN.')}>Ordenar por código COVENIN</Menu.Item>
                    <Menu.Divider />
                    <Menu.Item leftSection={<IconRefresh size={16} />} onClick={() => run(() => post(`${base}/recalculate`), changed)}>Recalcular todo</Menu.Item>
                    <Menu.Item leftSection={<IconSearch size={16} />} onClick={() => ask('Actualizar precios', 'Los insumos que vienen de la base de precios tomarán su precio actual. Se pierden los precios que haya ajustado en esta obra.', () => run(() => post(`${base}/refresh-prices`), changed))}>Traer precios de la base</Menu.Item>
                    <Menu.Item leftSection={<IconCurrencyDollar size={16} />} onClick={() => run(() => post(`${base}/refresh-rate`), changed)}>Actualizar tasa a la fecha del presupuesto</Menu.Item>
                    <Menu.Item leftSection={<IconPercentage size={16} />} onClick={() => ask('Copiar parámetros de la empresa', 'Se reemplazan los porcentajes, el IVA y los bonos de esta obra por los que tiene hoy la empresa.', () => run(() => post(`${base}/sync-parameters`), changed))}>Copiar parámetros de la empresa</Menu.Item>
                  </>
                )}
                {can('PRJ_BUDGETS', 'configure') && (
                  <>
                    {edit && <Menu.Divider />}
                    {p.is_protected
                      ? <Menu.Item leftSection={<IconLockOpen size={16} />} onClick={() => ask('Desproteger presupuesto', 'Se podrá volver a modificar.', () => run(() => post(`${base}/unprotect`), 'Presupuesto desprotegido.'))}>Desproteger presupuesto</Menu.Item>
                      : <Menu.Item leftSection={<IconLock size={16} />} onClick={() => run(() => post(`${base}/protect`), 'Presupuesto protegido: nadie puede modificarlo.')}>Proteger presupuesto</Menu.Item>}
                  </>
                )}
              </Menu.Dropdown>
            </Menu>
          )}
          {can('PRJ_BUDGETS', 'download') && (
            <Menu position="bottom-end" width={260} closeOnItemClick>
              <Menu.Target><Button variant="default" leftSection={<IconDownload size={16} />} loading={busy}>Descargar</Button></Menu.Target>
              <Menu.Dropdown>
                <Menu.Item closeMenuOnClick={false} component="div"><Switch size="xs" label="Presupuesto con IVA" checked={vat} onChange={(e) => setVat(e.currentTarget.checked)} /></Menu.Item>
                {([['budget', 'Presupuesto'], ['apu', 'Análisis de precios'], ['inputs', 'Insumos']] as const).map(([doc, label]) => (
                  <div key={doc}>
                    <Menu.Label>{label}</Menu.Label>
                    <Menu.Item onClick={() => save(doc, 'pdf')} disabled={!b.itemsCount}>PDF</Menu.Item>
                    <Menu.Item onClick={() => save(doc, 'xlsx')} disabled={!b.itemsCount}>Excel</Menu.Item>
                  </div>
                ))}
              </Menu.Dropdown>
            </Menu>
          )}
        </Group>
      </Group>

      <Totals b={b} p={p} />
      <Warnings b={b} />

      <Tabs value={tab} onChange={setTab} keepMounted={false}>
        <Tabs.List mb="sm">
          <Tabs.Tab value="items">Partidas ({b.itemsCount})</Tabs.Tab>
          <Tabs.Tab value="inputs">Insumos</Tabs.Tab>
          <Tabs.Tab value="summary">Resumen</Tabs.Tab>
        </Tabs.List>
        <Tabs.Panel value="items">
          <ItemsTable b={b} p={p} edit={edit} busy={busy} run={run} base={base} onOpen={(r) => nav(`/obras/presupuestos/${id}/partidas/${r.id}`)}
            onInsert={(before) => setAdding({ before })} onInsertChapter={(before) => setChapter({ before })} onRename={(row) => setChapter({ row, before: null })} />
        </Tabs.Panel>
        <Tabs.Panel value="inputs"><BudgetInputs project={p} edit={edit} /></Tabs.Panel>
        <Tabs.Panel value="summary"><Summary b={b} p={p} /></Tabs.Panel>
      </Tabs>

      <AddItemsModal open={adding} project={p} onClose={() => setAdding(null)} onDone={refresh} />
      <ChapterModal open={chapter} base={base} onClose={() => setChapter(null)} onDone={refresh} />
    </Stack>
  );
}

function Totals({ b, p }: { b: Budget; p: Project }) {
  const t = b.totals;
  const e = t.equivalent;
  const cell = (label: string, v: string, eq?: string, strong?: boolean) => (
    <div>
      <Text size="xs" c="dimmed">{label}</Text>
      <Text fw={strong ? 800 : 600} fz={strong ? 22 : 18} c={strong ? 'ocre.7' : undefined} className="num" ta="left">{money(v, p.currency_code)}</Text>
      {e && eq !== undefined && <Text size="xs" c="dimmed">{money(eq, e.currency)}</Text>}
    </div>
  );
  return (
    <Paper withBorder radius="md" p="md">
      <SimpleGrid cols={{ base: 1, xs: 3 }}>
        {cell('Subtotal', t.subtotal, e?.subtotal)}
        {cell(`IVA ${num(t.vatPct, 2)} %${t.vatApplication === 'UTILITY' ? ' sobre la utilidad' : ''}`, t.vat, e?.vat)}
        {cell('Total', t.total, e?.total, true)}
      </SimpleGrid>
    </Paper>
  );
}

function Warnings({ b }: { b: Budget }) {
  const w = b.warnings;
  const msgs = [
    w.noApu && `${w.noApu} partida(s) sin análisis ni precio asumido`, w.zeroPrice && `${w.zeroPrice} con precio cero`, w.zeroQuantity && `${w.zeroQuantity} con cantidad cero`,
  ].filter(Boolean);
  return msgs.length ? <Alert color="yellow" py="xs">Revise el presupuesto: {msgs.join(', ')}.</Alert> : null;
}

function ItemsTable({ b, p, edit, busy, run, base, onOpen, onInsert, onInsertChapter, onRename }: {
  b: Budget; p: Project; edit: boolean; busy: boolean; base: string; run: (fn: () => Promise<unknown>, ok?: string) => Promise<void>;
  onOpen: (r: BudgetRow) => void; onInsert: (before: string) => void; onInsertChapter: (before: string) => void; onRename: (r: BudgetRow) => void;
}) {
  const rows = b.items;
  const chapterTotal = new Map(b.chapters.map((c) => [c.id, c.total]));
  if (!rows.length) return <Paper withBorder p="xl" radius="md"><Text c="dimmed" ta="center">El presupuesto está vacío.{edit ? ' Agregue partidas desde la base de precios o cree un capítulo.' : ''}</Text></Paper>;

  // Un capítulo salta bloques completos; una partida, un renglón.
  const heads = rows.map((r, i) => (r.row_type === 'CHAPTER' ? i : -1)).filter((i) => i >= 0);
  const target = (i: number, dir: -1 | 1): string | null | undefined => {
    if (rows[i].row_type === 'ITEM') return dir < 0 ? rows[i - 1]?.id : i + 1 < rows.length ? (rows[i + 2]?.id ?? null) : undefined;
    const k = heads.indexOf(i);
    if (dir < 0) return k > 0 ? rows[heads[k - 1]].id : undefined;
    return k + 1 < heads.length ? (heads[k + 2] !== undefined ? rows[heads[k + 2]].id : null) : undefined;
  };
  const move = (r: BudgetRow, before: string | null | undefined) => before !== undefined && run(() => post(`${base}/items/${r.id}/move`, { before_id: before }));
  const remove = (r: BudgetRow) => {
    const isChapter = r.row_type === 'CHAPTER';
    modals.openConfirmModal({
      title: isChapter ? 'Eliminar capítulo' : 'Eliminar partida',
      children: <Text size="sm">{isChapter ? `Se elimina el título «${r.description}». Sus partidas se conservan y pasan al capítulo anterior.` : `¿Eliminar la partida ${r.number}, «${r.description.slice(0, 120)}»?`}</Text>,
      labels: { confirm: 'Eliminar', cancel: 'Cancelar' }, confirmProps: { color: 'red' }, onConfirm: () => run(() => del(`${base}/items/${r.id}`), 'Eliminado.'),
    });
  };

  return (
    <Paper withBorder radius="md">
      <Table.ScrollContainer minWidth={820}>
        <Table highlightOnHover fz="sm" verticalSpacing={6}>
          <Table.Thead><Table.Tr>
            <Table.Th w={50}>Nº</Table.Th><Table.Th w={120}>Código</Table.Th><Table.Th>Descripción</Table.Th><Table.Th w={60}>Und</Table.Th>
            <Table.Th w={120} className="num">Cantidad</Table.Th><Table.Th w={120} className="num">P. unitario</Table.Th><Table.Th w={140} className="num">Total {p.currency_code === 'USD' ? 'US$' : 'Bs.'}</Table.Th><Table.Th w={44} />
          </Table.Tr></Table.Thead>
          <Table.Tbody>
            {rows.map((r, i) => {
              const menu = edit && (
                <Menu position="bottom-end" width={220}>
                  <Menu.Target><ActionIcon variant="subtle" color="gray" aria-label={`Acciones del renglón ${r.number}`} disabled={busy}><IconDotsVertical size={16} /></ActionIcon></Menu.Target>
                  <Menu.Dropdown>
                    {r.row_type === 'CHAPTER' && <Menu.Item leftSection={<IconPencil size={14} />} onClick={() => onRename(r)}>Cambiar nombre</Menu.Item>}
                    <Menu.Item leftSection={<IconArrowUp size={14} />} disabled={target(i, -1) === undefined} onClick={() => move(r, target(i, -1))}>Subir</Menu.Item>
                    <Menu.Item leftSection={<IconArrowDown size={14} />} disabled={target(i, 1) === undefined} onClick={() => move(r, target(i, 1))}>Bajar</Menu.Item>
                    <Menu.Item leftSection={<IconPlus size={14} />} onClick={() => onInsert(r.id)}>Insertar partidas antes</Menu.Item>
                    <Menu.Item leftSection={<IconFolderPlus size={14} />} onClick={() => onInsertChapter(r.id)}>Insertar capítulo antes</Menu.Item>
                    <Menu.Divider />
                    <Menu.Item color="red" leftSection={<IconTrash size={14} />} onClick={() => remove(r)}>Eliminar</Menu.Item>
                  </Menu.Dropdown>
                </Menu>
              );
              if (r.row_type === 'CHAPTER') {
                return (
                  <Table.Tr key={r.id} bg="var(--mantine-color-default-hover)">
                    <Table.Td colSpan={6}><Text fw={700} size="sm">{r.number}. {r.description}</Text></Table.Td>
                    <Table.Td className="num"><b>{num(chapterTotal.get(r.id), 2)}</b></Table.Td><Table.Td>{menu}</Table.Td>
                  </Table.Tr>
                );
              }
              return (
                <Table.Tr key={r.id} className="clickable-row" onClick={() => onOpen(r)}>
                  <Table.Td>{r.alt_number || r.number}</Table.Td>
                  <Table.Td className="mono">{r.covenin_code || r.code || '—'}</Table.Td>
                  <Table.Td><Text size="sm" lineClamp={2}>{r.description}</Text></Table.Td>
                  <Table.Td>{r.unit_code ?? ''}</Table.Td>
                  <Table.Td className="num" onClick={(e) => edit && e.stopPropagation()}>
                    {edit ? <QuantityCell row={r} onSave={(v) => run(() => put(`${base}/items/${r.id}`, { quantity: v }))} /> : num(r.quantity, 2)}
                  </Table.Td>
                  <Table.Td className="num">{num(r.unit_price, Math.max(2, p.unit_price_decimals))}{r.assumed_price !== null && <Text size="xs" c="orange">asumido</Text>}</Table.Td>
                  <Table.Td className="num">{num(r.total, 2)}</Table.Td>
                  <Table.Td onClick={(e) => e.stopPropagation()}>{menu}</Table.Td>
                </Table.Tr>
              );
            })}
          </Table.Tbody>
        </Table>
      </Table.ScrollContainer>
    </Paper>
  );
}

/** Cantidad editable en la propia tabla: guarda al salir del campo o con Enter; Esc descarta. */
function QuantityCell({ row, onSave }: { row: BudgetRow; onSave: (v: number) => void }) {
  const [v, setV] = useState<number | string>(Number(row.quantity));
  useEffect(() => setV(Number(row.quantity)), [row.quantity]);
  const commit = () => {
    if (v === '') return setV(Number(row.quantity));
    if (Number(v) !== Number(row.quantity)) onSave(Number(v));
  };
  return (
    <NumberInput size="xs" aria-label={`Cantidad de la partida ${row.number}`} value={v} onChange={setV} onBlur={commit} min={0} decimalScale={4} decimalSeparator="," thousandSeparator="." hideControls
      styles={{ input: { textAlign: 'right' } }}
      onKeyDown={(e) => { if (e.key === 'Enter') e.currentTarget.blur(); if (e.key === 'Escape') setV(Number(row.quantity)); }} />
  );
}

function Summary({ b, p }: { b: Budget; p: Project }) {
  const sub = Number(b.totals.subtotal);
  const parts = ([['Materiales', b.costs.materials], ['Equipos', b.costs.equipment], ['Mano de obra', b.costs.labor], ['Administración, utilidad y financiamiento', b.costs.indirect], ['Partidas con precio asumido', b.costs.assumed]] as const)
    .filter(([, v]) => Number(v) !== 0);
  const line = (key: string, label: React.ReactNode, v: string, pct: number) => (
    <div key={key}>
      <Group justify="space-between" wrap="nowrap"><Text size="sm">{label}</Text><Text size="sm" fw={600} className="num">{money(v, p.currency_code)} · {num(pct, 2)} %</Text></Group>
      <Progress value={Math.max(0, Math.min(100, pct))} size="sm" mt={4} />
    </div>
  );
  return (
    <SimpleGrid cols={{ base: 1, lg: 2 }}>
      <Paper withBorder radius="md" p="md"><Stack gap="sm"><Text fw={600}>Por capítulo</Text>
        {b.chapters.map((c, i) => line(c.id ?? `s${i}`, `${c.number ? `${c.number}. ` : ''}${c.name} (${c.items})`, c.total, Number(c.pct)))}
        {!b.chapters.length && <Text size="sm" c="dimmed">Sin partidas.</Text>}
      </Stack></Paper>
      <Paper withBorder radius="md" p="md"><Stack gap="sm"><Text fw={600}>Por componente del precio</Text>
        {parts.map(([l, v]) => line(l, l, v, sub ? (Number(v) / sub) * 100 : 0))}
        {!parts.length && <Text size="sm" c="dimmed">Sin partidas.</Text>}
        <Text size="xs" c="dimmed">La mano de obra incluye prestaciones y bonos. La suma puede diferir en céntimos del subtotal por el redondeo de cada partida.</Text>
      </Stack></Paper>
    </SimpleGrid>
  );
}

/** Busca partidas en una base de precios y agrega varias a la vez con su cantidad. */
function AddItemsModal({ open, project, onClose, onDone }: { open: { before: string | null } | null; project: Project; onClose: () => void; onDone: () => Promise<unknown> }) {
  const books = useProjectCatalogs().data?.priceBooks ?? [];
  const [book, setBook] = useState<string | null>(null);
  const [q, setQ] = useState('');
  const [dq] = useDebouncedValue(q, 300);
  const [picked, setPicked] = useState<{ t: ItemTemplate; quantity: number | string }[]>([]);
  const [busy, setBusy] = useState(false);
  const bookId = book ?? (books.some((x) => x.id === project.price_book_id) ? project.price_book_id : books[0]?.id) ?? null;
  useEffect(() => { if (open) { setPicked([]); setQ(''); } }, [open]);
  const found = useQuery({
    queryKey: ['budget-templates', bookId, dq], enabled: !!open && !!bookId, placeholderData: (x) => x,
    queryFn: () => get<{ data: ItemTemplate[] }>('/projects/lookups/templates', { price_book_id: bookId, q: dq }),
  });
  const toggle = (t: ItemTemplate) => setPicked((s) => (s.some((x) => x.t.id === t.id) ? s.filter((x) => x.t.id !== t.id) : [...s, { t, quantity: 1 }]));
  const add = async () => {
    setBusy(true);
    try {
      await post(`/projects/${project.id}/budget/items/import`, { before_id: open?.before ?? null, items: picked.map((x) => ({ template_id: x.t.id, quantity: Number(x.quantity) || 0 })) });
      await onDone();
      notifyOk(`${picked.length} partida(s) agregadas con su análisis.`);
      onClose();
    } catch (e) { notifyError(e); } finally { setBusy(false); }
  };
  return (
    <Modal opened={!!open} onClose={onClose} title="Agregar partidas de la base de precios" size="xl">
      <Stack>
        <Group grow align="flex-end">
          <Select label="Base de precios" data={books.map((x) => ({ value: x.id, label: `${x.code} · ${x.name}` }))} value={bookId} onChange={setBook} allowDeselect={false} />
          <TextInput label="Buscar" placeholder="Código, COVENIN o descripción (* busca en cualquier parte)" leftSection={<IconSearch size={16} />} value={q} onChange={(e) => setQ(e.currentTarget.value)} data-autofocus />
        </Group>
        <Table.ScrollContainer minWidth={560} h={280} type="native">
          <Table fz="sm" highlightOnHover stickyHeader>
            <Table.Thead><Table.Tr><Table.Th w={36} /><Table.Th w={120}>Código</Table.Th><Table.Th>Descripción</Table.Th><Table.Th w={60}>Und</Table.Th></Table.Tr></Table.Thead>
            <Table.Tbody>
              {(found.data?.data ?? []).map((t) => (
                <Table.Tr key={t.id} className="clickable-row" onClick={() => toggle(t)}>
                  <Table.Td><Checkbox checked={picked.some((x) => x.t.id === t.id)} readOnly aria-label={`Elegir ${t.code}`} /></Table.Td>
                  <Table.Td className="mono">{t.code}</Table.Td><Table.Td><Text size="sm" lineClamp={2}>{t.description}</Text></Table.Td><Table.Td>{t.unit_code}</Table.Td>
                </Table.Tr>
              ))}
              {found.data?.data.length === 0 && <Table.Tr><Table.Td colSpan={4}><Text size="sm" c="dimmed" ta="center">Sin resultados.</Text></Table.Td></Table.Tr>}
            </Table.Tbody>
          </Table>
        </Table.ScrollContainer>
        {picked.length > 0 && (
          <Stack gap={6}>
            <Text size="sm" fw={600}>Cantidades</Text>
            {picked.map((x) => (
              <Group key={x.t.id} wrap="nowrap" gap="sm">
                <Text size="sm" className="mono" w={110} truncate>{x.t.code}</Text><Text size="sm" lineClamp={1} flex={1}>{x.t.description}</Text>
                <NumberInput size="xs" w={130} aria-label={`Cantidad de ${x.t.code}`} min={0} decimalScale={4} decimalSeparator="," thousandSeparator="." value={x.quantity} rightSection={<Text size="xs" c="dimmed">{x.t.unit_code}</Text>}
                  rightSectionWidth={44} hideControls onChange={(v) => setPicked((s) => s.map((y) => (y.t.id === x.t.id ? { ...y, quantity: v } : y)))} />
              </Group>
            ))}
          </Stack>
        )}
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button onClick={add} loading={busy} disabled={!picked.length}>Agregar {picked.length || ''}</Button></Group>
      </Stack>
    </Modal>
  );
}

function ChapterModal({ open, base, onClose, onDone }: { open: { row?: BudgetRow; before: string | null } | null; base: string; onClose: () => void; onDone: () => Promise<unknown> }) {
  const [name, setName] = useState('');
  useEffect(() => { if (open) setName(open.row?.description ?? ''); }, [open]);
  const save = async () => {
    try {
      if (open?.row) await api('PUT', `${base}/items/${open.row.id}`, { body: { description: name } });
      else await post(`${base}/items`, { row_type: 'CHAPTER', description: name, before_id: open?.before ?? null });
      await onDone();
      onClose();
    } catch (e) { notifyError(e); }
  };
  return (
    <Modal opened={!!open} onClose={onClose} title={open?.row ? 'Cambiar nombre del capítulo' : 'Nuevo capítulo'}>
      <Stack>
        <Textarea label="Nombre" autosize value={name} onChange={(e) => setName(e.currentTarget.value.toUpperCase())} data-autofocus />
        <Text size="xs" c="dimmed">Un capítulo agrupa las partidas que le siguen hasta el próximo capítulo.</Text>
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button onClick={save} disabled={!name.trim()}>Guardar</Button></Group>
      </Stack>
    </Modal>
  );
}
