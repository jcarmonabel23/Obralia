import { useMemo, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import {
  ActionIcon, Alert, Badge, Button, Checkbox, Divider, Grid, Group, List, Loader, Menu, Modal, NumberInput, Paper, SegmentedControl, Select, Stack, Table, Text, Textarea,
  TextInput, Title, Tooltip,
} from '@mantine/core';
import {
  IconArrowBarToRight, IconCheck, IconChevronDown, IconDownload, IconFileImport, IconLockOpen, IconPencil, IconPlus, IconSend, IconTrash, IconArrowBackUp, IconAlertTriangle,
} from '@tabler/icons-react';
import { ApiError, del, download, notifyError, notifyOk, post, put } from '@/api/client';
import type { Deduction, DeductionBase, ValuationDetail, ValuationRow } from '@/api/types';
import { date, dateTime, num, RATE_LABEL, SYMBOL } from '@/lib/format';
import { BASES, DEDUCTION_PRESETS, useRefreshValuations, useValuation, VAL_STATUS } from '@/lib/valuations';
import { useCan, useSession } from '@/store/session';
import { ValHeader } from './ValShell';

/** Una valuación: cantidades del período por partida y su carátula. */
export function ValuationPage() {
  const { id = '', vid = '' } = useParams();
  const nav = useNavigate();
  const can = useCan();
  const me = useSession((s) => s.session?.user.id);
  const q = useValuation(id, vid);
  const refresh = useRefreshValuations(id);
  const qc = useQueryClient();
  const [edits, setEdits] = useState<Record<string, number | string>>({});
  const [filter, setFilter] = useState('all');
  const [search, setSearch] = useState('');
  const [busy, setBusy] = useState<string | null>(null);
  const [problem, setProblem] = useState<{ message: string; items: string[] } | null>(null);
  const [modal, setModal] = useState<'data' | 'return' | 'delete' | 'reopen' | null>(null);

  const rows = useMemo(() => {
    const all = q.data?.data.rows ?? [];
    const s = search.trim().toLowerCase();
    const keep = (r: ValuationRow) => r.row_type === 'CHAPTER'
      || ((filter !== 'current' || Number(edits[r.id] ?? r.quantity) !== 0) && (filter !== 'pending' || Number(r.remaining) > 0)
        && (!s || r.description.toLowerCase().includes(s) || (r.code ?? '').toLowerCase().includes(s) || r.number === s));
    return all.filter(keep).filter((r, i, l) => r.row_type === 'ITEM' || (l[i + 1] && l[i + 1].row_type === 'ITEM'));
  }, [q.data, filter, search, edits]);

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Valuación no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: d } = q.data;
  const v = d.valuation;
  const cur = v.currency_code;
  const draft = v.status === 'DRAFT';
  const editable = draft && can('VAL_VALUATIONS', 'edit');
  const dirty = Object.keys(edits).length > 0;
  const mine = me && (me === v.created_by || me === v.submitted_by);

  const run = async (key: string, fn: () => Promise<unknown>, ok: string) => {
    setBusy(key);
    setProblem(null);
    try {
      await fn();
      await refresh();
      notifyOk(ok);
    } catch (e) {
      if (e instanceof ApiError && Array.isArray((e.details as { items?: string[] } | undefined)?.items)) setProblem({ message: e.message, items: (e.details as { items: string[] }).items });
      else notifyError(e);
    } finally { setBusy(null); }
  };
  const saveQuantities = () => run('save', async () => {
    // La respuesta ya trae la valuación recalculada: se muestra de inmediato, sin esperar a la recarga.
    qc.setQueryData(['valuations', id, 'one', vid], await put(`/valuations/${id}/${vid}/items`, { lines: Object.entries(edits).map(([k, x]) => ({ budget_item_id: k, quantity: x === '' ? 0 : Number(x) })) }));
    setEdits({});
  }, 'Cantidades guardadas.');
  const save = async (doc: string, format: string) => {
    setBusy('download');
    try { await download(`/valuations/${id}/${vid}/export`, { doc, format }); } catch (e) { notifyError(e, 'No se pudo descargar'); } finally { setBusy(null); }
  };

  return (
    <>
      <ValHeader project={p} current="VAL_VALUATIONS" back={{ label: 'Valuaciones de la obra', to: `/valuaciones/listado/${id}` }} actions={<>
        {editable && d.summary.pendingMeasurements > 0 && (
          <Button variant="default" leftSection={<IconFileImport size={16} />} loading={busy === 'meas'} disabled={dirty}
            onClick={() => run('meas', () => post(`/valuations/${id}/${vid}/measurements`), 'Mediciones agregadas.')}>
            Traer mediciones ({d.summary.pendingMeasurements})
          </Button>
        )}
        {editable && <Button variant="default" leftSection={<IconPencil size={16} />} onClick={() => setModal('data')}>Datos y retenciones</Button>}
        {editable && <Button leftSection={<IconSend size={16} />} loading={busy === 'submit'} disabled={dirty}
          onClick={() => run('submit', () => post(`/valuations/${id}/${vid}/submit`), 'Valuación enviada a aprobación.')}>Enviar a aprobación</Button>}
        {v.status === 'SUBMITTED' && (can('VAL_VALUATIONS', 'approve') || (can('VAL_VALUATIONS', 'edit') && me === v.submitted_by)) && (
          <Button variant="default" leftSection={<IconArrowBackUp size={16} />} onClick={() => setModal('return')}>Devolver a borrador</Button>
        )}
        {v.status === 'SUBMITTED' && can('VAL_VALUATIONS', 'approve') && (
          <Tooltip label="Quien elabora o envía la valuación no la aprueba" disabled={!mine}>
            <Button color="teal" leftSection={<IconCheck size={16} />} loading={busy === 'approve'} disabled={!!mine}
              onClick={() => run('approve', () => post(`/valuations/${id}/${vid}/approve`), 'Valuación aprobada: montos y tasa congelados.')}>Aprobar</Button>
          </Tooltip>
        )}
        {v.status === 'APPROVED' && can('VAL_VALUATIONS', 'configure') && (
          <Button variant="default" leftSection={<IconLockOpen size={16} />} onClick={() => setModal('reopen')}>Reabrir</Button>
        )}
        {draft && can('VAL_VALUATIONS', 'delete') && (
          <ActionIcon variant="default" size="lg" aria-label="Eliminar valuación" onClick={() => setModal('delete')}><IconTrash size={16} /></ActionIcon>
        )}
        {can('VAL_VALUATIONS', 'download') && (
          <Menu position="bottom-end">
            <Menu.Target><Button variant="default" leftSection={<IconDownload size={16} />} rightSection={<IconChevronDown size={14} />} loading={busy === 'download'}>Descargar</Button></Menu.Target>
            <Menu.Dropdown>
              <Menu.Item onClick={() => save('cover', 'pdf')}>Carátula (PDF)</Menu.Item>
              <Menu.Item onClick={() => save('detail', 'pdf')}>Detalle por partida (PDF)</Menu.Item>
              <Menu.Item onClick={() => save('detail', 'xlsx')}>Detalle y carátula (Excel)</Menu.Item>
            </Menu.Dropdown>
          </Menu>
        )}
      </>} />

      <Group gap="xs" mb="xs" wrap="wrap">
        <Title order={4}>{v.title}</Title>
        <Badge color={VAL_STATUS[v.status].color}>{VAL_STATUS[v.status].label}</Badge>
        {v.is_final && <Badge variant="outline">Final</Badge>}
        <Text size="sm" c="dimmed">Período {date(v.period_start)} – {date(v.period_end)} · fecha {date(v.valuation_date)}</Text>
      </Group>
      <Text size="xs" c="dimmed" mb="sm">
        {[v.people.createdBy && `Elaborada por ${v.people.createdBy}`, v.people.submittedBy && `enviada por ${v.people.submittedBy} el ${dateTime(v.submitted_at)}`,
          v.people.approvedBy && `aprobada por ${v.people.approvedBy} el ${dateTime(v.approved_at)}`].filter(Boolean).join(' · ')}
      </Text>
      {v.return_reason && draft && <Alert color="orange" mb="sm" title="Devuelta a borrador">{v.return_reason}</Alert>}
      {problem && (
        <Alert color="red" mb="sm" icon={<IconAlertTriangle size={16} />} title={problem.message} withCloseButton onClose={() => setProblem(null)}>
          <List size="sm">{problem.items.slice(0, 12).map((x) => <List.Item key={x}>{x}</List.Item>)}</List>
        </Alert>
      )}
      {d.summary.over > 0 && !problem && (
        <Alert color="red" mb="sm" icon={<IconAlertTriangle size={16} />}>
          {d.summary.over} partida(s) pasan de lo contratado (en rojo). Así no se puede enviar: la diferencia requiere un aumento de obra.
        </Alert>
      )}

      <Grid gutter="md">
        <Grid.Col span={{ base: 12, xl: 8 }}>
          <Group mb="xs" justify="space-between">
            <Group gap="xs">
              <SegmentedControl size="xs" value={filter} onChange={setFilter}
                data={[{ value: 'all', label: 'Todas' }, { value: 'current', label: 'Con cantidad' }, { value: 'pending', label: 'Por ejecutar' }]} />
              <TextInput size="xs" placeholder="Buscar partida…" value={search} onChange={(e) => setSearch(e.currentTarget.value)} w={200} />
            </Group>
            {dirty && (
              <Group gap="xs">
                <Text size="sm" c="dimmed">{Object.keys(edits).length} cambio(s) sin guardar</Text>
                <Button size="xs" variant="default" onClick={() => setEdits({})}>Descartar</Button>
                <Button size="xs" loading={busy === 'save'} onClick={saveQuantities}>Guardar cantidades</Button>
              </Group>
            )}
          </Group>
          <Paper withBorder radius="md">
            <Table.ScrollContainer minWidth={920}>
              <Table fz="xs" striped>
                <Table.Thead><Table.Tr>
                  <Table.Th w={44}>Nº</Table.Th><Table.Th miw={220}>Partida</Table.Th><Table.Th className="num">Precio</Table.Th><Table.Th className="num">Contrato</Table.Th>
                  <Table.Th className="num">Anterior</Table.Th><Table.Th className="num" w={150}>Esta valuación</Table.Th><Table.Th className="num">Acumulado</Table.Th>
                  <Table.Th className="num">%</Table.Th><Table.Th className="num">Monto</Table.Th>
                </Table.Tr></Table.Thead>
                <Table.Tbody>
                  {rows.map((r) => r.row_type === 'CHAPTER' ? (
                    <Table.Tr key={r.id}><Table.Td className="mono" fw={600}>{r.number}</Table.Td><Table.Td colSpan={8} fw={600}>{r.description}</Table.Td></Table.Tr>
                  ) : (
                    <ItemRow key={r.id} r={r} editable={editable} value={edits[r.id]} onChange={(x) => setEdits((e) => {
                      const n = { ...e };
                      if (x === undefined || Number(x) === Number(r.quantity)) delete n[r.id]; else n[r.id] = x;
                      return n;
                    })} />
                  ))}
                  {rows.length === 0 && <Table.Tr><Table.Td colSpan={9}><Text c="dimmed" ta="center" size="sm">Sin partidas con ese filtro.</Text></Table.Td></Table.Tr>}
                </Table.Tbody>
              </Table>
            </Table.ScrollContainer>
          </Paper>
          <Text size="xs" c="dimmed" mt="xs">Precios del contrato (presupuesto protegido y obras extras aprobadas), sin IVA. «Contrato» incluye aumentos y disminuciones aprobados. «Anterior» = lo aprobado en valuaciones anteriores.</Text>
        </Grid.Col>
        <Grid.Col span={{ base: 12, xl: 4 }}>
          <Cover d={d} cur={cur} />
        </Grid.Col>
      </Grid>

      <DataModal opened={modal === 'data'} d={d} projectId={id} onClose={() => setModal(null)} onDone={refresh} />
      <ReasonModal opened={modal === 'return'} needReason={!!me && me !== v.submitted_by} onClose={() => setModal(null)}
        onConfirm={(reason) => run('return', () => post(`/valuations/${id}/${vid}/return`, { reason }), 'Valuación devuelta a borrador.').then(() => setModal(null))} />
      <Modal opened={modal === 'reopen'} onClose={() => setModal(null)} title={`Reabrir la ${v.title}`}>
        <Text size="sm">Vuelve a borrador y suelta la tasa congelada: al aprobarla de nuevo se toma la tasa de su fecha y se recalculan los montos. Solo se reabre la última valuación.</Text>
        <Group justify="flex-end" mt="md"><Button variant="default" onClick={() => setModal(null)}>Cancelar</Button>
          <Button color="orange" loading={busy === 'reopen'} onClick={() => run('reopen', () => post(`/valuations/${id}/${vid}/reopen`), 'Valuación reabierta.').then(() => setModal(null))}>Reabrir</Button></Group>
      </Modal>
      <Modal opened={modal === 'delete'} onClose={() => setModal(null)} title={`Eliminar la ${v.title}`}>
        <Text size="sm">Se borran sus cantidades y retenciones. Las mediciones que tomó quedan libres para la próxima valuación.</Text>
        <Group justify="flex-end" mt="md"><Button variant="default" onClick={() => setModal(null)}>Cancelar</Button>
          <Button color="red" loading={busy === 'delete'} onClick={async () => {
            setBusy('delete');
            try { await del(`/valuations/${id}/${vid}`); await refresh(); notifyOk('Valuación eliminada.'); nav(`/valuaciones/listado/${id}`); } catch (e) { notifyError(e); } finally { setBusy(null); }
          }}>Eliminar</Button></Group>
      </Modal>
    </>
  );
}

function ItemRow({ r, editable, value, onChange }: { r: ValuationRow; editable: boolean; value: number | string | undefined; onChange: (v: number | string | undefined) => void }) {
  const qty = value ?? Number(r.quantity);
  const acc = Number(r.previous) + (Number(qty) || 0);
  const budget = Number(r.budget);
  const over = acc > budget + 1e-9;
  const pending = budget - Number(r.previous);
  const amount = value === undefined ? Number(r.amount) : Math.round((Number(qty) || 0) * Number(r.unit_price) * 100) / 100;
  return (
    <Table.Tr>
      <Table.Td className="mono">{r.number}</Table.Td>
      <Table.Td><Tooltip label={r.description} multiline w={420} openDelay={400}><Text size="xs" lineClamp={2}>{r.description}</Text></Tooltip>
        <Text size="xs" c="dimmed">{r.unit_code}{r.measured ? ` · ${num(r.measured, 2)} de mediciones` : ''}</Text></Table.Td>
      <Table.Td className="num">{num(r.unit_price, 2)}</Table.Td>
      <Table.Td className="num">{num(r.budget, 2)}</Table.Td>
      <Table.Td className="num">{Number(r.previous) ? num(r.previous, 2) : ''}</Table.Td>
      <Table.Td className="num">
        {editable ? (
          <Group gap={2} wrap="nowrap" justify="flex-end">
            <NumberInput size="xs" w={110} value={qty === 0 ? '' : qty} placeholder="0" onChange={(x) => onChange(x === '' ? 0 : x)} decimalScale={4} decimalSeparator="," thousandSeparator="."
              hideControls error={over} aria-label={`Cantidad de la partida ${r.number}`} />
            <Tooltip label={`Todo lo pendiente: ${num(pending, 2)}`}>
              <ActionIcon size="sm" variant="subtle" disabled={pending <= 0} aria-label="Completar lo pendiente" onClick={() => onChange(Math.round(pending * 10000) / 10000)}><IconArrowBarToRight size={14} /></ActionIcon>
            </Tooltip>
          </Group>
        ) : (Number(qty) ? <b>{num(qty, 2)}</b> : '')}
      </Table.Td>
      <Table.Td className="num" c={over ? 'red' : undefined} fw={over ? 600 : undefined}>{num(acc, 2)}</Table.Td>
      <Table.Td className="num" c={over ? 'red' : undefined}>{budget ? num((acc / budget) * 100, 1) : '—'}</Table.Td>
      <Table.Td className="num">{amount ? num(amount, 2) : ''}</Table.Td>
    </Table.Tr>
  );
}

function Cover({ d, cur }: { d: ValuationDetail; cur: 'USD' | 'VES' }) {
  const v = d.valuation;
  const s = d.summary;
  const e = d.equivalent;
  const line = (label: React.ReactNode, value: string, opts: { minus?: boolean; bold?: boolean; eq?: string } = {}) => (
    <Table.Tr fw={opts.bold ? 700 : undefined}>
      <Table.Td>{label}</Table.Td>
      <Table.Td className="num">{opts.minus && Number(value) ? '−' : ''}{num(value, 2)}</Table.Td>
      {e && <Table.Td className="num" c="dimmed">{opts.eq !== undefined ? `${opts.minus && Number(opts.eq) ? '−' : ''}${num(opts.eq, 2)}` : ''}</Table.Td>}
    </Table.Tr>
  );
  return (
    <Stack gap="sm">
      <Paper withBorder radius="md" p="sm">
        <Title order={5} mb={6}>Carátula</Title>
        <Table fz="sm" withRowBorders={false} verticalSpacing={3}>
          <Table.Thead><Table.Tr><Table.Th /><Table.Th className="num">{SYMBOL[cur]}</Table.Th>{e && <Table.Th className="num">{SYMBOL[e.currency]}</Table.Th>}</Table.Tr></Table.Thead>
          <Table.Tbody>
            {line('Monto valuado', v.gross, { eq: e?.gross })}
            {line(`Amortización del anticipo (${num(v.advance_pct, 2)} %)`, v.amortization, { minus: true })}
            {line('Neto', v.net, { bold: true, eq: e?.net })}
            {line(`IVA (${num(v.vat_pct, 2)} %)`, v.vat, { eq: e?.vat })}
            {d.deductions.map((x) => <Line key={x.id ?? x.name} x={x} e={!!e} />)}
            <Table.Tr><Table.Td colSpan={e ? 3 : 2}><Divider /></Table.Td></Table.Tr>
            {line('Total a pagar', v.payable, { bold: true, eq: e?.payable })}
          </Table.Tbody>
        </Table>
        <Text size="xs" c="dimmed" mt={6}>
          {e ? `Tasa ${RATE_LABEL[e.rateType]} ${num(e.rate, 4)} del ${date(e.rateDate)}${e.estimated ? ' (estimada: se congela al aprobar)' : ', congelada al aprobar'}.`
            : `Sin tasa ${RATE_LABEL[v.rate_type]} para la fecha de la valuación: hay que cargarla antes de aprobar.`}
        </Text>
      </Paper>
      <Paper withBorder radius="md" p="sm">
        <Title order={5} mb={6}>Contrato ({SYMBOL[cur]}, sin IVA)</Title>
        <Table fz="sm" withRowBorders={false} verticalSpacing={3}>
          <Table.Tbody>
            {line('Monto del contrato', s.contract)}
            {line('Valuado anterior', s.previous)}
            {line('Esta valuación', s.current)}
            {line(`Acumulado (${num(s.accumulatedPct, 2)} %)`, s.accumulated, { bold: true })}
            {line('Por valuar', s.remaining)}
          </Table.Tbody>
        </Table>
      </Paper>
      <Paper withBorder radius="md" p="sm">
        <Title order={5} mb={6}>Anticipo ({num(s.advance.pct, 2)} %)</Title>
        <Table fz="sm" withRowBorders={false} verticalSpacing={3}>
          <Table.Tbody>
            {line('Recibido a la fecha', s.advance.received)}
            {line('Amortizado anterior', s.advance.previous)}
            {line('En esta valuación', s.advance.current)}
            {line('Saldo por amortizar', s.advance.balance, { bold: true })}
          </Table.Tbody>
        </Table>
      </Paper>
      {v.notes && <Paper withBorder radius="md" p="sm"><Text size="sm"><b>Observaciones:</b> {v.notes}</Text></Paper>}
    </Stack>
  );
}

function Line({ x, e }: { x: Deduction; e: boolean }) {
  return (
    <Table.Tr>
      <Table.Td>{x.name} <Text span size="xs" c="dimmed">({num(x.pct, 2)} % s/ {BASES[x.base].toLowerCase()})</Text></Table.Td>
      <Table.Td className="num">{Number(x.amount) ? '−' : ''}{num(x.amount, 2)}</Table.Td>
      {e && <Table.Td />}
    </Table.Tr>
  );
}

function ReasonModal({ opened, needReason, onClose, onConfirm }: { opened: boolean; needReason: boolean; onClose: () => void; onConfirm: (reason: string | null) => Promise<void> }) {
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  return (
    <Modal opened={opened} onClose={onClose} title="Devolver a borrador">
      <Stack>
        <Textarea label={needReason ? 'Motivo' : 'Motivo (opcional)'} description="Lo verá quien elaboró la valuación" autosize minRows={3} maxLength={1000}
          value={reason} onChange={(e) => setReason(e.currentTarget.value)} />
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button>
          <Button loading={busy} disabled={needReason && !reason.trim()} onClick={async () => { setBusy(true); await onConfirm(reason.trim() || null); setBusy(false); setReason(''); }}>Devolver</Button></Group>
      </Stack>
    </Modal>
  );
}

/** Período, fecha, texto alterno, final, observaciones y retenciones de la valuación. */
function DataModal({ opened, d, projectId, onClose, onDone }: { opened: boolean; d: ValuationDetail; projectId: string; onClose: () => void; onDone: () => Promise<unknown> }) {
  const v = d.valuation;
  const [f, setF] = useState({ period_start: '', period_end: '', valuation_date: '', label: '', is_final: false, notes: '' });
  const [ded, setDed] = useState<Deduction[]>([]);
  const [loaded, setLoaded] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  if (opened && !loaded) {
    setLoaded(true);
    setF({ period_start: v.period_start, period_end: v.period_end, valuation_date: v.valuation_date, label: v.label ?? '', is_final: v.is_final, notes: v.notes ?? '' });
    setDed(d.deductions.map((x) => ({ name: x.name, base: x.base, pct: String(Number(x.pct)) })));
    setError(null);
  }
  if (!opened && loaded) setLoaded(false);
  const set = (i: number, x: Partial<Deduction>) => setDed((l) => l.map((y, j) => (j === i ? { ...y, ...x } : y)));
  const save = async () => {
    setBusy(true);
    setError(null);
    try {
      await put(`/valuations/${projectId}/${v.id}`, { ...f, label: f.label.trim() || null, notes: f.notes.trim() || null,
        deductions: ded.filter((x) => x.name.trim()).map((x) => ({ ...x, pct: Number(x.pct) || 0 })) });
      await onDone();
      notifyOk('Valuación actualizada.');
      onClose();
    } catch (e) { setError(e instanceof ApiError ? e.message : 'No se pudo guardar.'); } finally { setBusy(false); }
  };
  return (
    <Modal opened={opened} onClose={onClose} size="xl" title={`Datos de la ${v.title}`}>
      <Stack>
        <Group grow>
          <TextInput type="date" label="Desde" value={f.period_start} onChange={(e) => setF({ ...f, period_start: e.currentTarget.value })} />
          <TextInput type="date" label="Hasta" value={f.period_end} onChange={(e) => setF({ ...f, period_end: e.currentTarget.value })} />
          <TextInput type="date" label="Fecha de la valuación" description="Fija la tasa al aprobar" value={f.valuation_date} onChange={(e) => setF({ ...f, valuation_date: e.currentTarget.value })} />
        </Group>
        <Group grow align="flex-end">
          <TextInput label="Texto alterno" maxLength={40} placeholder={`Valuación Nº ${v.number}`} value={f.label} onChange={(e) => setF({ ...f, label: e.currentTarget.value })} />
          <Checkbox label="Valuación final (amortiza todo el saldo del anticipo)" checked={f.is_final} onChange={(e) => setF({ ...f, is_final: e.currentTarget.checked })} mb={8} />
        </Group>
        <Textarea label="Observaciones" autosize minRows={2} maxLength={2000} value={f.notes} onChange={(e) => setF({ ...f, notes: e.currentTarget.value })} />
        <DeductionsEditor rows={ded} set={set} setRows={setDed} />
        {error && <Alert color="red">{error}</Alert>}
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button loading={busy} onClick={save}>Guardar</Button></Group>
      </Stack>
    </Modal>
  );
}

/** Tabla editable de retenciones, con las frecuentes a un clic. */
export function DeductionsEditor({ rows, set, setRows, disabled }: { rows: Deduction[]; set: (i: number, x: Partial<Deduction>) => void; setRows: (f: (l: Deduction[]) => Deduction[]) => void; disabled?: boolean }) {
  const missing = DEDUCTION_PRESETS.filter((x) => !rows.some((r) => r.name === x.name));
  return (
    <div>
      <Group justify="space-between" mb={4}>
        <Text size="sm" fw={600}>Retenciones</Text>
        {!disabled && (
          <Group gap="xs">
            {missing.length > 0 && (
              <Menu>
                <Menu.Target><Button size="xs" variant="subtle">Frecuentes</Button></Menu.Target>
                <Menu.Dropdown>{missing.map((x) => <Menu.Item key={x.name} onClick={() => setRows((l) => [...l, { ...x }])}>{x.name} · {x.pct} % s/ {BASES[x.base].toLowerCase()}</Menu.Item>)}</Menu.Dropdown>
              </Menu>
            )}
            <Button size="xs" variant="light" leftSection={<IconPlus size={14} />} onClick={() => setRows((l) => [...l, { name: '', base: 'GROSS', pct: '0' }])}>Agregar</Button>
          </Group>
        )}
      </Group>
      {rows.length === 0 ? <Text size="sm" c="dimmed">Sin retenciones.</Text> : (
        <Table withRowBorders={false} verticalSpacing={4}>
          <Table.Thead><Table.Tr><Table.Th>Concepto</Table.Th><Table.Th w={230}>Sobre</Table.Th><Table.Th w={110}>%</Table.Th><Table.Th w={36} /></Table.Tr></Table.Thead>
          <Table.Tbody>
            {rows.map((x, i) => (
              <Table.Tr key={i}>
                <Table.Td><TextInput size="xs" value={x.name} maxLength={120} onChange={(e) => set(i, { name: e.currentTarget.value })} disabled={disabled} aria-label="Concepto" /></Table.Td>
                <Table.Td><Select size="xs" data={Object.entries(BASES).map(([value, label]) => ({ value, label }))} value={x.base} allowDeselect={false}
                  onChange={(b) => set(i, { base: (b ?? 'GROSS') as DeductionBase })} disabled={disabled} aria-label="Base" /></Table.Td>
                <Table.Td><NumberInput size="xs" value={x.pct} onChange={(n) => set(i, { pct: String(n) })} min={0} max={100} decimalScale={4} decimalSeparator="," hideControls disabled={disabled} aria-label="Porcentaje" /></Table.Td>
                <Table.Td>{!disabled && <ActionIcon variant="subtle" color="red" aria-label="Quitar" onClick={() => setRows((l) => l.filter((_, j) => j !== i))}><IconTrash size={14} /></ActionIcon>}</Table.Td>
              </Table.Tr>
            ))}
          </Table.Tbody>
        </Table>
      )}
    </div>
  );
}

