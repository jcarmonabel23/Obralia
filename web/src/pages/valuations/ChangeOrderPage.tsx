import { useMemo, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  ActionIcon, Alert, Badge, Button, Divider, Grid, Group, List, Loader, Menu, Modal, NumberInput, Paper, SegmentedControl, Stack, Table, Text, Textarea, TextInput, Title, Tooltip,
} from '@mantine/core';
import { useDebouncedValue } from '@mantine/hooks';
import {
  IconAlertTriangle, IconArrowBackUp, IconCheck, IconChevronDown, IconDownload, IconEye, IconPencil, IconPlus, IconSend, IconTrash,
} from '@tabler/icons-react';
import { ApiError, del, download, get, notifyError, notifyOk, post, put } from '@/api/client';
import type { Apu, ChangeOrderDetail, ChangeOrderRow, Currency } from '@/api/types';
import { ApuSummary, ApuTables } from '@/components/ApuView';
import { date, dateTime, num, SYMBOL } from '@/lib/format';
import { useChangeOrder, useRefreshValuations, VAL_STATUS } from '@/lib/valuations';
import { useCan, useSession } from '@/store/session';
import { ValHeader } from './ValShell';

const signed = (v: string | number | undefined) => `${Number(v) > 0 ? '+' : ''}${num(v, 2)}`;

/** Un acta de modificación: aumentos y disminuciones de partidas contratadas y obras extras. */
export function ChangeOrderPage() {
  const { id = '', cid = '' } = useParams();
  const nav = useNavigate();
  const can = useCan();
  const me = useSession((s) => s.session?.user.id);
  const q = useChangeOrder(id, cid);
  const refresh = useRefreshValuations(id);
  const qc = useQueryClient();
  const [edits, setEdits] = useState<Record<string, number | string>>({});
  const [filter, setFilter] = useState('changed');
  const [search, setSearch] = useState('');
  const [busy, setBusy] = useState<string | null>(null);
  const [problem, setProblem] = useState<{ message: string; items: string[] } | null>(null);
  const [modal, setModal] = useState<'data' | 'return' | 'delete' | null>(null);
  const [extra, setExtra] = useState<ChangeOrderRow | 'new' | null>(null);
  const [apu, setApu] = useState<ChangeOrderRow | null>(null);

  const all = q.data?.data.rows ?? [];
  const contract = useMemo(() => {
    const s = search.trim().toLowerCase();
    const keep = (r: ChangeOrderRow) => r.row_type === 'CHAPTER' || (!r.own_extra
      && (filter !== 'changed' || Number(edits[r.id] ?? r.change) !== 0)
      && (!s || r.description.toLowerCase().includes(s) || (r.code ?? '').toLowerCase().includes(s) || r.number.toLowerCase() === s));
    return all.filter(keep).filter((r, i, l) => r.row_type === 'ITEM' || (l[i + 1] && l[i + 1].row_type === 'ITEM'));
  }, [all, filter, search, edits]);
  const extras = all.filter((r) => r.own_extra);

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Acta no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: d } = q.data;
  const o = d.order;
  const cur = p.currency_code;
  const editable = o.status === 'DRAFT' && can('VAL_CHANGES', 'edit');
  const dirty = Object.keys(edits).length > 0;
  const mine = me && (me === o.created_by || me === o.submitted_by);

  const run = async (key: string, fn: () => Promise<unknown>, ok: string) => {
    setBusy(key);
    setProblem(null);
    try {
      await fn();
      await refresh();
      notifyOk(ok);
    } catch (e) {
      const items = e instanceof ApiError ? (e.details as { items?: string[] } | undefined)?.items : undefined;
      if (e instanceof ApiError && Array.isArray(items)) setProblem({ message: e.message, items }); else notifyError(e);
    } finally { setBusy(null); }
  };
  const saveChanges = () => run('save', async () => {
    // La respuesta ya trae el acta recalculada: se muestra de inmediato, sin esperar a la recarga.
    qc.setQueryData(['valuations', id, 'change', cid], await put(`/change-orders/${id}/${cid}/items`, { lines: Object.entries(edits).map(([k, x]) => ({ budget_item_id: k, quantity: x === '' ? 0 : Number(x) })) }));
    setEdits({});
  }, 'Variaciones guardadas.');
  const save = async (format: string) => {
    setBusy('download');
    try { await download(`/change-orders/${id}/${cid}/export`, { format }); } catch (e) { notifyError(e, 'No se pudo descargar'); } finally { setBusy(null); }
  };
  const belowValued = all.filter((r) => r.row_type === 'ITEM' && r.below_valued).length;

  return (
    <>
      <ValHeader project={p} current="VAL_CHANGES" back={{ label: 'Modificaciones de la obra', to: `/valuaciones/modificaciones/${id}` }} actions={<>
        {editable && <Button variant="default" leftSection={<IconPencil size={16} />} onClick={() => setModal('data')}>Datos del acta</Button>}
        {editable && <Button leftSection={<IconSend size={16} />} loading={busy === 'submit'} disabled={dirty}
          onClick={() => run('submit', () => post(`/change-orders/${id}/${cid}/submit`), 'Acta enviada a aprobación.')}>Enviar a aprobación</Button>}
        {o.status === 'SUBMITTED' && (can('VAL_CHANGES', 'approve') || (can('VAL_CHANGES', 'edit') && me === o.submitted_by)) && (
          <Button variant="default" leftSection={<IconArrowBackUp size={16} />} onClick={() => setModal('return')}>Devolver a borrador</Button>
        )}
        {o.status === 'SUBMITTED' && can('VAL_CHANGES', 'approve') && (
          <Tooltip label="Quien elabora o envía el acta no la aprueba" disabled={!mine}>
            <Button color="teal" leftSection={<IconCheck size={16} />} loading={busy === 'approve'} disabled={!!mine}
              onClick={() => run('approve', () => post(`/change-orders/${id}/${cid}/approve`), 'Acta aprobada: el contrato queda modificado.')}>Aprobar</Button>
          </Tooltip>
        )}
        {o.status === 'DRAFT' && can('VAL_CHANGES', 'delete') && (
          <ActionIcon variant="default" size="lg" aria-label="Eliminar acta" onClick={() => setModal('delete')}><IconTrash size={16} /></ActionIcon>
        )}
        {can('VAL_CHANGES', 'download') && (
          <Menu position="bottom-end">
            <Menu.Target><Button variant="default" leftSection={<IconDownload size={16} />} rightSection={<IconChevronDown size={14} />} loading={busy === 'download'}>Descargar</Button></Menu.Target>
            <Menu.Dropdown><Menu.Item onClick={() => save('pdf')}>Acta (PDF)</Menu.Item><Menu.Item onClick={() => save('xlsx')}>Acta (Excel)</Menu.Item></Menu.Dropdown>
          </Menu>
        )}
      </>} />

      <Group gap="xs" mb={4} wrap="wrap">
        <Title order={4}>{o.name}</Title>
        <Badge color={VAL_STATUS[o.status].color}>{VAL_STATUS[o.status].label}</Badge>
        <Text size="sm" c="dimmed">{o.title} · {date(o.order_date)}</Text>
      </Group>
      <Text size="xs" c="dimmed" mb="sm">
        {[o.people.createdBy && `Elaborada por ${o.people.createdBy}`, o.people.submittedBy && `enviada por ${o.people.submittedBy} el ${dateTime(o.submitted_at)}`,
          o.people.approvedBy && `aprobada por ${o.people.approvedBy} el ${dateTime(o.approved_at)}`].filter(Boolean).join(' · ')}
      </Text>
      {o.reason && <Text size="sm" mb="sm"><b>Justificación:</b> {o.reason}</Text>}
      {o.return_reason && o.status === 'DRAFT' && <Alert color="orange" mb="sm" title="Devuelta a borrador">{o.return_reason}</Alert>}
      {problem && (
        <Alert color="red" mb="sm" icon={<IconAlertTriangle size={16} />} title={problem.message} withCloseButton onClose={() => setProblem(null)}>
          <List size="sm">{problem.items.slice(0, 12).map((x) => <List.Item key={x}>{x}</List.Item>)}</List>
        </Alert>
      )}
      {belowValued > 0 && !problem && o.status !== 'APPROVED' && (
        <Alert color="red" mb="sm" icon={<IconAlertTriangle size={16} />}>
          {belowValued} partida(s) quedarían por debajo de lo ya valuado (en rojo). Así no se puede enviar.
        </Alert>
      )}

      <Grid gutter="md">
        <Grid.Col span={{ base: 12, xl: 8 }}>
          <Paper withBorder radius="md" p="sm" mb="md">
            <Group justify="space-between" mb="xs">
              <Title order={5}>Obras extras de esta acta</Title>
              {editable && <Button size="xs" variant="light" leftSection={<IconPlus size={14} />} onClick={() => setExtra('new')}>Agregar obra extra</Button>}
            </Group>
            {extras.length === 0 ? <Text size="sm" c="dimmed">Sin obras extras. Son partidas que no están en el contrato, con su propio precio.</Text> : (
              <Table.ScrollContainer minWidth={700}>
                <Table fz="xs" striped>
                  <Table.Thead><Table.Tr>
                    <Table.Th w={44}>Nº</Table.Th><Table.Th>Descripción</Table.Th><Table.Th>Und.</Table.Th><Table.Th className="num">Precio</Table.Th>
                    <Table.Th className="num">Cantidad</Table.Th><Table.Th className="num">Monto</Table.Th><Table.Th w={96} />
                  </Table.Tr></Table.Thead>
                  <Table.Tbody>
                    {extras.map((r) => (
                      <Table.Tr key={r.id}>
                        <Table.Td className="mono">{r.number}</Table.Td>
                        <Table.Td><Text size="xs" lineClamp={2}>{r.description}</Text>{r.code && <Text size="xs" c="dimmed">{r.code} · con análisis de precio</Text>}</Table.Td>
                        <Table.Td>{r.unit_code}</Table.Td>
                        <Table.Td className="num">{num(r.unit_price, 2)}</Table.Td>
                        <Table.Td className="num">{num(r.change, 2)}</Table.Td>
                        <Table.Td className="num">{num(r.amount, 2)}</Table.Td>
                        <Table.Td><Group gap={2} justify="flex-end" wrap="nowrap">
                          <ActionIcon variant="subtle" aria-label="Ver análisis de precio" onClick={() => setApu(r)}><IconEye size={14} /></ActionIcon>
                          {editable && <ActionIcon variant="subtle" aria-label="Editar obra extra" onClick={() => setExtra(r)}><IconPencil size={14} /></ActionIcon>}
                          {editable && <ActionIcon variant="subtle" color="red" aria-label="Quitar obra extra"
                            onClick={() => run(`del-${r.id}`, () => del(`/change-orders/${id}/${cid}/extras/${r.id}`), 'Obra extra quitada.')}><IconTrash size={14} /></ActionIcon>}
                        </Group></Table.Td>
                      </Table.Tr>
                    ))}
                  </Table.Tbody>
                </Table>
              </Table.ScrollContainer>
            )}
          </Paper>

          <Group mb="xs" justify="space-between">
            <Group gap="xs">
              <Title order={5} mr="xs">Aumentos y disminuciones</Title>
              <SegmentedControl size="xs" value={filter} onChange={setFilter} data={[{ value: 'changed', label: 'Con variación' }, { value: 'all', label: 'Todas' }]} />
              <TextInput size="xs" placeholder="Buscar partida…" value={search} onChange={(e) => setSearch(e.currentTarget.value)} w={180} />
            </Group>
            {dirty && (
              <Group gap="xs">
                <Text size="sm" c="dimmed">{Object.keys(edits).length} cambio(s) sin guardar</Text>
                <Button size="xs" variant="default" onClick={() => setEdits({})}>Descartar</Button>
                <Button size="xs" loading={busy === 'save'} onClick={saveChanges}>Guardar variaciones</Button>
              </Group>
            )}
          </Group>
          <Paper withBorder radius="md">
            <Table.ScrollContainer minWidth={900}>
              <Table fz="xs" striped>
                <Table.Thead><Table.Tr>
                  <Table.Th w={44}>Nº</Table.Th><Table.Th miw={220}>Partida</Table.Th><Table.Th className="num">Precio</Table.Th><Table.Th className="num">Contratado</Table.Th>
                  <Table.Th className="num">Valuado</Table.Th><Table.Th className="num" w={140}>Variación</Table.Th><Table.Th className="num">Nueva cantidad</Table.Th>
                  <Table.Th className="num">Monto</Table.Th>
                </Table.Tr></Table.Thead>
                <Table.Tbody>
                  {contract.map((r) => r.row_type === 'CHAPTER' ? (
                    <Table.Tr key={r.id}><Table.Td className="mono" fw={600}>{r.number}</Table.Td><Table.Td colSpan={7} fw={600}>{r.description}</Table.Td></Table.Tr>
                  ) : (
                    <ChangeRow key={r.id} r={r} editable={editable} value={edits[r.id]} onChange={(x) => setEdits((e) => {
                      const n = { ...e };
                      if (x === undefined || Number(x) === Number(r.change)) delete n[r.id]; else n[r.id] = x;
                      return n;
                    })} />
                  ))}
                  {contract.length === 0 && (
                    <Table.Tr><Table.Td colSpan={8}><Text c="dimmed" ta="center" size="sm">
                      {filter === 'changed' ? 'Sin aumentos ni disminuciones. Elija «Todas» para cargarlos.' : 'Sin partidas con ese filtro.'}
                    </Text></Table.Td></Table.Tr>
                  )}
                </Table.Tbody>
              </Table>
            </Table.ScrollContainer>
          </Paper>
          <Text size="xs" c="dimmed" mt="xs">Variación positiva = aumento; negativa = disminución. Precios del contrato, sin IVA. «Valuado» incluye la valuación abierta.</Text>
        </Grid.Col>
        <Grid.Col span={{ base: 12, xl: 4 }}>
          <Summary d={d} cur={cur} />
        </Grid.Col>
      </Grid>

      <DataModal opened={modal === 'data'} d={d} projectId={id} onClose={() => setModal(null)} onDone={refresh} />
      <ReturnModal opened={modal === 'return'} needReason={!!me && me !== o.submitted_by} onClose={() => setModal(null)}
        onConfirm={(reason) => run('return', () => post(`/change-orders/${id}/${cid}/return`, { reason }), 'Acta devuelta a borrador.').then(() => setModal(null))} />
      <Modal opened={modal === 'delete'} onClose={() => setModal(null)} title={`Eliminar el ${o.name}`}>
        <Text size="sm">Se borran sus variaciones y sus obras extras con su análisis de precio.</Text>
        <Group justify="flex-end" mt="md"><Button variant="default" onClick={() => setModal(null)}>Cancelar</Button>
          <Button color="red" loading={busy === 'delete'} onClick={async () => {
            setBusy('delete');
            try { await del(`/change-orders/${id}/${cid}`); await refresh(); notifyOk('Acta eliminada.'); nav(`/valuaciones/modificaciones/${id}`); } catch (e) { notifyError(e); } finally { setBusy(null); }
          }}>Eliminar</Button></Group>
      </Modal>
      <ExtraModal row={extra} projectId={id} orderId={cid} cur={cur} onClose={() => setExtra(null)} onDone={refresh} />
      <ApuModal row={apu} projectId={id} orderId={cid} cur={cur} onClose={() => setApu(null)} />
    </>
  );
}

function ChangeRow({ r, editable, value, onChange }: { r: ChangeOrderRow; editable: boolean; value: number | string | undefined; onChange: (v: number | string | undefined) => void }) {
  const change = value ?? Number(r.change);
  const after = Number(r.contracted) + (Number(change) || 0);
  const below = after < Number(r.valued) - 1e-9 || after < 0;
  const amount = value === undefined ? Number(r.amount) : Math.round((Number(change) || 0) * Number(r.unit_price) * 100) / 100;
  return (
    <Table.Tr>
      <Table.Td className="mono">{r.number}</Table.Td>
      <Table.Td><Tooltip label={r.description} multiline w={420} openDelay={400}><Text size="xs" lineClamp={2}>{r.description}</Text></Tooltip>
        <Text size="xs" c="dimmed">{r.unit_code}{r.origin === 'EXTRA' ? ` · obra extra del acta Nº ${r.change_order_number}` : ''}</Text></Table.Td>
      <Table.Td className="num">{num(r.unit_price, 2)}</Table.Td>
      <Table.Td className="num">{num(r.contracted, 2)}</Table.Td>
      <Table.Td className="num">{Number(r.valued) ? num(r.valued, 2) : ''}</Table.Td>
      <Table.Td className="num">
        {editable ? (
          <NumberInput size="xs" w={120} ml="auto" value={change === 0 ? '' : change} placeholder="0" onChange={(x) => onChange(x === '' ? 0 : x)} decimalScale={4}
            decimalSeparator="," thousandSeparator="." hideControls allowNegative error={below} aria-label={`Variación de la partida ${r.number}`} />
        ) : (Number(change) ? <b>{signed(change)}</b> : '')}
      </Table.Td>
      <Table.Td className="num" c={below ? 'red' : undefined} fw={below ? 600 : undefined}>{num(after, 2)}</Table.Td>
      <Table.Td className="num">{amount ? signed(amount) : ''}</Table.Td>
    </Table.Tr>
  );
}

function Summary({ d, cur }: { d: ChangeOrderDetail; cur: Currency }) {
  const s = d.summary;
  const line = (label: string, value: string, opts: { bold?: boolean; sign?: boolean } = {}) => (
    <Table.Tr fw={opts.bold ? 700 : undefined}><Table.Td>{label}</Table.Td><Table.Td className="num">{opts.sign ? signed(value) : num(value, 2)}</Table.Td></Table.Tr>
  );
  return (
    <Paper withBorder radius="md" p="sm">
      <Title order={5} mb={6}>Contrato ({SYMBOL[cur]}, sin IVA)</Title>
      <Table fz="sm" withRowBorders={false} verticalSpacing={3}>
        <Table.Tbody>
          {line('Contrato original', s.original)}
          {line('Actas aprobadas anteriores', s.previousChanges, { sign: true })}
          {line('Contrato antes de esta acta', s.before, { bold: true })}
          <Table.Tr><Table.Td colSpan={2}><Divider /></Table.Td></Table.Tr>
          {line('Aumentos', s.increases, { sign: true })}
          {line('Disminuciones', s.decreases, { sign: true })}
          {line('Obras extras', s.extras, { sign: true })}
          {line('Variación de esta acta', s.net, { bold: true, sign: true })}
          <Table.Tr><Table.Td colSpan={2}><Divider /></Table.Td></Table.Tr>
          {line('Contrato modificado', s.after, { bold: true })}
        </Table.Tbody>
      </Table>
      <Text size="xs" c="dimmed" mt={6}>{signed(s.variationPct)} % sobre el contrato original. Al aprobar el acta, valuaciones y mediciones toman las nuevas cantidades.</Text>
    </Paper>
  );
}

export function ReturnModal({ opened, needReason, onClose, onConfirm }: { opened: boolean; needReason: boolean; onClose: () => void; onConfirm: (reason: string | null) => Promise<void> }) {
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  return (
    <Modal opened={opened} onClose={onClose} title="Devolver a borrador">
      <Stack>
        <Textarea label={needReason ? 'Motivo' : 'Motivo (opcional)'} description="Lo verá quien lo elaboró" autosize minRows={3} maxLength={1000}
          value={reason} onChange={(e) => setReason(e.currentTarget.value)} />
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button>
          <Button loading={busy} disabled={needReason && !reason.trim()} onClick={async () => { setBusy(true); await onConfirm(reason.trim() || null); setBusy(false); setReason(''); }}>Devolver</Button></Group>
      </Stack>
    </Modal>
  );
}

function DataModal({ opened, d, projectId, onClose, onDone }: { opened: boolean; d: ChangeOrderDetail; projectId: string; onClose: () => void; onDone: () => Promise<unknown> }) {
  const o = d.order;
  const [f, setF] = useState({ title: '', order_date: '', reason: '', notes: '' });
  const [loaded, setLoaded] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  if (opened && !loaded) {
    setLoaded(true);
    setF({ title: o.title, order_date: o.order_date, reason: o.reason ?? '', notes: o.notes ?? '' });
    setError(null);
  }
  if (!opened && loaded) setLoaded(false);
  const save = async () => {
    setBusy(true);
    setError(null);
    try {
      await put(`/change-orders/${projectId}/${o.id}`, { title: f.title.trim(), order_date: f.order_date, reason: f.reason.trim() || null, notes: f.notes.trim() || null });
      await onDone();
      notifyOk('Acta actualizada.');
      onClose();
    } catch (e) { setError(e instanceof ApiError ? e.message : 'No se pudo guardar.'); } finally { setBusy(false); }
  };
  return (
    <Modal opened={opened} onClose={onClose} size="lg" title={`Datos del ${o.name}`}>
      <Stack>
        <Group grow align="flex-start">
          <TextInput label="Título" required maxLength={200} value={f.title} onChange={(e) => setF({ ...f, title: e.currentTarget.value })} />
          <TextInput type="date" label="Fecha" required maw={180} value={f.order_date} onChange={(e) => setF({ ...f, order_date: e.currentTarget.value })} />
        </Group>
        <Textarea label="Justificación" autosize minRows={3} maxLength={4000} value={f.reason} onChange={(e) => setF({ ...f, reason: e.currentTarget.value })} />
        <Textarea label="Observaciones" autosize minRows={2} maxLength={2000} value={f.notes} onChange={(e) => setF({ ...f, notes: e.currentTarget.value })} />
        {error && <Alert color="red">{error}</Alert>}
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button loading={busy} disabled={!f.title.trim() || !f.order_date} onClick={save}>Guardar</Button></Group>
      </Stack>
    </Modal>
  );
}

type Template = { id: string; code: string; covenin_code: string | null; description: string; unit_code: string | null; reference_price: string | null };

/** Obra extra: de la base de precios de la obra (con su análisis) o a precio convenido. */
function ExtraModal({ row, projectId, orderId, cur, onClose, onDone }: {
  row: ChangeOrderRow | 'new' | null; projectId: string; orderId: string; cur: Currency; onClose: () => void; onDone: () => Promise<unknown>;
}) {
  const [mode, setMode] = useState('book');
  const [q, setQ] = useState('');
  const [dq] = useDebouncedValue(q, 300);
  const [tpl, setTpl] = useState<Template | null>(null);
  const [f, setF] = useState({ description: '', unit_code: '', unit_price: '' as number | string, quantity: '' as number | string });
  const [opened, setOpened] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const isNew = row === 'new';
  const key = isNew ? 'new' : row?.id ?? null;
  if (key && opened !== key) {
    setOpened(key);
    setTpl(null);
    setQ('');
    setMode(isNew ? 'book' : row?.code ? 'book' : 'manual');
    setF(row && row !== 'new'
      ? { description: row.description, unit_code: row.unit_code ?? '', unit_price: row.code ? '' : Number(row.unit_price), quantity: Number(row.change) }
      : { description: '', unit_code: '', unit_price: '', quantity: '' });
    setError(null);
  }
  if (!key && opened) setOpened(null);
  const found = useQuery({
    queryKey: ['change-templates', projectId, dq], enabled: isNew && mode === 'book' && opened === 'new', placeholderData: (x) => x,
    queryFn: () => get<{ data: Template[] }>(`/change-orders/${projectId}/templates`, { q: dq }),
  });
  const save = async () => {
    setBusy(true);
    setError(null);
    const price = f.unit_price === '' ? null : Number(f.unit_price);
    try {
      if (isNew) {
        await post(`/change-orders/${projectId}/${orderId}/extras`, mode === 'book'
          ? { template_id: tpl?.id, quantity: Number(f.quantity), ...(price !== null ? { unit_price: price } : {}) }
          : { description: f.description.trim(), unit_code: f.unit_code.trim() || null, unit_price: price, quantity: Number(f.quantity) });
      } else {
        await put(`/change-orders/${projectId}/${orderId}/extras/${(row as ChangeOrderRow).id}`, {
          description: f.description.trim(), unit_code: f.unit_code.trim() || null, unit_price: price, quantity: Number(f.quantity),
        });
      }
      await onDone();
      notifyOk('Obra extra guardada.');
      onClose();
    } catch (e) { setError(e instanceof ApiError ? e.message : 'No se pudo guardar.'); } finally { setBusy(false); }
  };
  const ready = Number(f.quantity) > 0 && (isNew && mode === 'book' ? !!tpl : !!f.description.trim() && (mode === 'book' || f.unit_price !== ''));
  return (
    <Modal opened={!!row} onClose={onClose} size="xl" title={isNew ? 'Agregar obra extra' : 'Editar obra extra'}>
      <Stack>
        {isNew && (
          <SegmentedControl value={mode} onChange={(m) => { setMode(m); setError(null); }}
            data={[{ value: 'book', label: 'De la base de precios (con análisis)' }, { value: 'manual', label: 'Precio convenido' }]} />
        )}
        {isNew && mode === 'book' ? (
          <>
            <TextInput label="Buscar en la base de precios de la obra" placeholder="Código o descripción…" value={q} onChange={(e) => setQ(e.currentTarget.value)} />
            <Paper withBorder radius="sm" mah={260} style={{ overflowY: 'auto' }}>
              <Table fz="xs" highlightOnHover>
                <Table.Tbody>
                  {(found.data?.data ?? []).map((t) => (
                    <Table.Tr key={t.id} style={{ cursor: 'pointer' }} bg={tpl?.id === t.id ? 'var(--mantine-primary-color-light)' : undefined} onClick={() => setTpl(t)}>
                      <Table.Td className="mono" w={110}>{t.code}</Table.Td><Table.Td>{t.description}</Table.Td><Table.Td w={60}>{t.unit_code}</Table.Td>
                    </Table.Tr>
                  ))}
                  {found.data && found.data.data.length === 0 && <Table.Tr><Table.Td><Text size="sm" c="dimmed" p="xs">Sin resultados. La obra necesita una base de precios.</Text></Table.Td></Table.Tr>}
                </Table.Tbody>
              </Table>
            </Paper>
            <Text size="xs" c="dimmed">Se copia su análisis y se calcula con los porcentajes, la tasa y los precios de insumos de la obra.</Text>
          </>
        ) : (
          <Group grow align="flex-start">
            <Textarea label="Descripción" required autosize minRows={2} maxLength={2000} value={f.description} onChange={(e) => setF({ ...f, description: e.currentTarget.value })} />
            <TextInput label="Unidad" maxLength={20} maw={110} value={f.unit_code} onChange={(e) => setF({ ...f, unit_code: e.currentTarget.value.toUpperCase() })} />
          </Group>
        )}
        <Group grow align="flex-start">
          <NumberInput label="Cantidad" required min={0} decimalScale={4} decimalSeparator="," thousandSeparator="." value={f.quantity} onChange={(x) => setF({ ...f, quantity: x })} />
          <NumberInput label={`Precio unitario (${SYMBOL[cur]}, sin IVA)`} required={mode === 'manual'} min={0} decimalScale={2} decimalSeparator="," thousandSeparator="."
            description={mode === 'book' ? 'Vacío: el del análisis' : 'Precio convenido con el contratante'} value={f.unit_price} onChange={(x) => setF({ ...f, unit_price: x })} />
        </Group>
        {error && <Alert color="red">{error}</Alert>}
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button loading={busy} disabled={!ready} onClick={save}>Guardar</Button></Group>
      </Stack>
    </Modal>
  );
}

function ApuModal({ row, projectId, orderId, cur, onClose }: { row: ChangeOrderRow | null; projectId: string; orderId: string; cur: Currency; onClose: () => void }) {
  const q = useQuery({
    queryKey: ['change-apu', projectId, orderId, row?.id], enabled: !!row,
    queryFn: () => get<{ data: { item: { description: string; unit_code: string | null; assumed_price: string | null }; apu: Apu } }>(`/change-orders/${projectId}/${orderId}/apu/${row!.id}`),
  });
  const a = q.data?.data.apu;
  return (
    <Modal opened={!!row} onClose={onClose} size="90%" title={row ? `Análisis de precio · ${row.number}` : ''}>
      {q.isLoading || !a ? <Loader /> : (
        <Grid>
          <Grid.Col span={{ base: 12, lg: 8 }}>
            <Text size="sm" mb="sm">{q.data!.data.item.description}</Text>
            {a.materials.length + a.equipment.length + a.labor.length === 0
              ? <Text size="sm" c="dimmed">Sin análisis: la obra extra tiene precio convenido.</Text> : <ApuTables a={a} cur={cur} />}
          </Grid.Col>
          <Grid.Col span={{ base: 12, lg: 4 }}><ApuSummary a={a} cur={cur} unit={q.data!.data.item.unit_code} /></Grid.Col>
        </Grid>
      )}
    </Modal>
  );
}
