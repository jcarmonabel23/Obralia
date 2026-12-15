import { useMemo, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import {
  ActionIcon, Alert, Badge, Button, Divider, Grid, Group, List, Loader, Menu, Modal, NumberInput, Paper, SegmentedControl, Stack, Table, Text, Textarea, TextInput, Title, Tooltip,
} from '@mantine/core';
import { IconAlertTriangle, IconArrowBackUp, IconCheck, IconChevronDown, IconDownload, IconInfoCircle, IconPencil, IconSend, IconTrash } from '@tabler/icons-react';
import { ApiError, del, download, notifyError, notifyOk, post, put } from '@/api/client';
import type { EscalationDetail } from '@/api/types';
import { date, dateTime, num } from '@/lib/format';
import { ESC_METHODS, useEscalation, useRefreshValuations, VAL_STATUS } from '@/lib/valuations';
import { useCan, useSession } from '@/store/session';
import { ReturnModal } from './ChangeOrderPage';
import { ValHeader } from './ValShell';

const signed = (v: string | number | undefined, d = 2) => `${Number(v) > 0 ? '+' : ''}${num(v, d)}`;
const MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
const monthName = (d: string | null) => (d ? `${MONTHS[Number(d.slice(5, 7)) - 1]} de ${d.slice(0, 4)}` : '—');
const pctChange = (a: string | null, b: string | null) => (a && b && Number(a) ? `${signed((Number(b) / Number(a) - 1) * 100)} %` : '—');

/** Una reconsideración de precios: parámetros del método, detalle y lo que se reconoce. */
export function EscalationPage() {
  const { id = '', eid = '' } = useParams();
  const nav = useNavigate();
  const can = useCan();
  const me = useSession((s) => s.session?.user.id);
  const q = useEscalation(id, eid);
  const refresh = useRefreshValuations(id);
  const qc = useQueryClient();
  const [busy, setBusy] = useState<string | null>(null);
  const [problem, setProblem] = useState<{ message: string; items: string[] } | null>(null);
  const [modal, setModal] = useState<'data' | 'return' | 'delete' | null>(null);
  const [prices, setPrices] = useState<Record<string, number | string>>({});
  const [filter, setFilter] = useState('changed');
  const [search, setSearch] = useState('');

  const inputs = useMemo(() => {
    const all = q.data?.data.inputs ?? [];
    const s = search.trim().toLowerCase();
    return all.filter((i) => (filter === 'all' || Number(prices[i.project_input_id] ?? i.current_value) !== Number(i.base_value) || i.project_input_id in prices)
      && (!s || i.code.toLowerCase().includes(s) || i.description.toLowerCase().includes(s)));
  }, [q.data, filter, search, prices]);

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Reconsideración no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: d } = q.data;
  const e = d.escalation;
  const s = d.summary;
  const editable = e.status === 'DRAFT' && can('ESC_ESCALATIONS', 'edit');
  const mine = me && (me === e.created_by || me === e.submitted_by);
  const dirty = Object.keys(prices).length > 0;
  const setData = (r: unknown) => qc.setQueryData(['valuations', id, 'escalation', eid], r);

  const run = async (key: string, fn: () => Promise<unknown>, ok: string) => {
    setBusy(key);
    setProblem(null);
    try {
      await fn();
      await refresh();
      notifyOk(ok);
    } catch (x) {
      const checks = x instanceof ApiError ? (x.details as { checks?: { message: string; items: string[] }[] } | undefined)?.checks : undefined;
      if (x instanceof ApiError && checks?.length) setProblem({ message: x.message, items: checks.flatMap((c) => c.items) }); else notifyError(x);
    } finally { setBusy(null); }
  };
  const params = (body: Record<string, unknown>) => run('params', async () => setData(await put(`/escalations/${id}/${eid}`, body)), 'Recalculada.');
  const savePrices = () => run('prices', async () => {
    setData(await put(`/escalations/${id}/${eid}/prices`, { prices: Object.entries(prices).map(([k, x]) => ({ project_input_id: k, price: x === '' ? 0 : Number(x) })) }));
    setPrices({});
  }, 'Precios guardados y partidas recalculadas.');
  const save = async (format: string) => {
    setBusy('download');
    try { await download(`/escalations/${id}/${eid}/export`, { format }); } catch (x) { notifyError(x, 'No se pudo descargar'); } finally { setBusy(null); }
  };

  return (
    <>
      <ValHeader project={p} current="ESC_ESCALATIONS" back={{ label: 'Reconsideraciones de la obra', to: `/reconsideraciones/listado/${id}` }} actions={<>
        {editable && <Button variant="default" leftSection={<IconPencil size={16} />} onClick={() => setModal('data')}>Fecha y notas</Button>}
        {editable && <Button leftSection={<IconSend size={16} />} loading={busy === 'submit'} disabled={dirty}
          onClick={() => run('submit', () => post(`/escalations/${id}/${eid}/submit`), 'Reconsideración enviada a aprobación.')}>Enviar a aprobación</Button>}
        {e.status === 'SUBMITTED' && (can('ESC_ESCALATIONS', 'approve') || (can('ESC_ESCALATIONS', 'edit') && me === e.submitted_by)) && (
          <Button variant="default" leftSection={<IconArrowBackUp size={16} />} onClick={() => setModal('return')}>Devolver a borrador</Button>
        )}
        {e.status === 'SUBMITTED' && can('ESC_ESCALATIONS', 'approve') && (
          <Tooltip label="Quien elabora o envía la reconsideración no la aprueba" disabled={!mine}>
            <Button color="teal" leftSection={<IconCheck size={16} />} loading={busy === 'approve'} disabled={!!mine}
              onClick={() => run('approve', () => post(`/escalations/${id}/${eid}/approve`), 'Reconsideración aprobada.')}>Aprobar</Button>
          </Tooltip>
        )}
        {e.status === 'DRAFT' && can('ESC_ESCALATIONS', 'delete') && (
          <ActionIcon variant="default" size="lg" aria-label="Eliminar reconsideración" onClick={() => setModal('delete')}><IconTrash size={16} /></ActionIcon>
        )}
        {can('ESC_ESCALATIONS', 'download') && (
          <Menu position="bottom-end">
            <Menu.Target><Button variant="default" leftSection={<IconDownload size={16} />} rightSection={<IconChevronDown size={14} />} loading={busy === 'download'}>Descargar</Button></Menu.Target>
            <Menu.Dropdown><Menu.Item onClick={() => save('pdf')}>Reconsideración (PDF)</Menu.Item><Menu.Item onClick={() => save('xlsx')}>Reconsideración (Excel)</Menu.Item></Menu.Dropdown>
          </Menu>
        )}
      </>} />

      <Group gap="xs" mb={4} wrap="wrap">
        <Title order={4}>{e.name}</Title>
        <Badge color={VAL_STATUS[e.status].color}>{VAL_STATUS[e.status].label}</Badge>
        <Text size="sm" c="dimmed">{ESC_METHODS[e.method].label} · {e.valuation?.name} ({date(e.valuation?.period_start)} al {date(e.valuation?.period_end)}) · {date(e.escalation_date)}</Text>
      </Group>
      <Text size="xs" c="dimmed" mb="sm">
        {[e.people.createdBy && `Elaborada por ${e.people.createdBy}`, e.people.submittedBy && `enviada por ${e.people.submittedBy} el ${dateTime(e.submitted_at)}`,
          e.people.approvedBy && `aprobada por ${e.people.approvedBy} el ${dateTime(e.approved_at)}`].filter(Boolean).join(' · ')}
      </Text>
      {e.notes && <Text size="sm" mb="sm"><b>Notas:</b> {e.notes}</Text>}
      {e.return_reason && e.status === 'DRAFT' && <Alert color="orange" mb="sm" title="Devuelta a borrador">{e.return_reason}</Alert>}
      {problem && (
        <Alert color="red" mb="sm" icon={<IconAlertTriangle size={16} />} title={problem.message} withCloseButton onClose={() => setProblem(null)}>
          {problem.items.length > 0 && <List size="sm">{problem.items.slice(0, 12).map((x) => <List.Item key={x}>{x}</List.Item>)}</List>}
        </Alert>
      )}
      {!problem && d.checks.map((c) => (
        <Alert key={c.code} color={c.level === 'error' ? 'red' : 'yellow'} mb="sm" icon={<IconAlertTriangle size={16} />} title={c.message}>
          {c.items.length > 0 && <Text size="sm">{c.items.slice(0, 15).join(' · ')}</Text>}
        </Alert>
      ))}

      <Grid gutter="md">
        <Grid.Col span={{ base: 12, xl: 8 }}>
          {e.method === 'POLYNOMIAL' && <>
            <Params editable={editable} busy={busy === 'params'} key={`${e.base_month}${e.current_month}`}
              fields={[{ key: 'base_month', label: 'Mes base (presupuesto)', value: e.base_month?.slice(0, 7) ?? '', type: 'month' },
                { key: 'current_month', label: 'Mes de ejecución', value: e.current_month?.slice(0, 7) ?? '', type: 'month' }]}
              onSave={(v) => params({ base_month: `${v.base_month}-01`, current_month: `${v.current_month}-01` })}
              hint={`Índices de ${monthName(e.base_month)} contra ${monthName(e.current_month)}. Se cargan en Base de precios → Familias e índices.`} />
            <Paper withBorder radius="md" p="sm" mb="md">
              <Title order={5} mb="xs">Incidencia por familia</Title>
              <Table.ScrollContainer minWidth={760}>
                <Table fz="xs" striped>
                  <Table.Thead><Table.Tr>
                    <Table.Th>Código</Table.Th><Table.Th>Familia</Table.Th><Table.Th className="num">Coeficiente</Table.Th><Table.Th className="num">Monto valuado</Table.Th>
                    <Table.Th className="num">I0</Table.Th><Table.Th className="num">I1</Table.Th><Table.Th className="num">Variación índice</Table.Th><Table.Th className="num">Variación</Table.Th>
                  </Table.Tr></Table.Thead>
                  <Table.Tbody>
                    {d.families.map((f) => (
                      <Table.Tr key={f.id} c={f.family_id ? undefined : 'dimmed'}>
                        <Table.Td className="mono">{f.code ?? '—'}</Table.Td><Table.Td>{f.description}</Table.Td>
                        <Table.Td className="num">{num(f.coefficient, 4)}</Table.Td><Table.Td className="num">{num(f.amount, 2)}</Table.Td>
                        <Table.Td className="num">{f.base_value ? num(f.base_value, 2) : f.family_id ? <Text span c="red" size="xs">falta</Text> : ''}</Table.Td>
                        <Table.Td className="num">{f.current_value ? num(f.current_value, 2) : f.family_id ? <Text span c="red" size="xs">falta</Text> : ''}</Table.Td>
                        <Table.Td className="num">{f.family_id ? pctChange(f.base_value, f.current_value) : ''}</Table.Td>
                        <Table.Td className="num" fw={600}>{signed(f.variation)}</Table.Td>
                      </Table.Tr>
                    ))}
                  </Table.Tbody>
                  <Table.Tfoot><Table.Tr>
                    <Table.Th colSpan={2}>Total</Table.Th><Table.Th className="num">{num(d.families.reduce((a, f) => a + Number(f.coefficient), 0), 4)}</Table.Th>
                    <Table.Th className="num">{num(s.valued, 2)}</Table.Th><Table.Th colSpan={3} /><Table.Th className="num">{signed(s.gross)}</Table.Th>
                  </Table.Tr></Table.Tfoot>
                </Table>
              </Table.ScrollContainer>
            </Paper>
          </>}

          {e.method === 'EXCHANGE' && (
            <Params editable={editable} busy={busy === 'params'} key={`${e.base_rate}${e.current_rate}`}
              fields={[{ key: 'base_rate', label: 'Tasa del presupuesto (Bs. por US$)', value: e.base_rate ?? '', type: 'number' },
                { key: 'current_rate', label: 'Tasa de la ejecución (Bs. por US$)', value: e.current_rate ?? '', type: 'number' }]}
              onSave={(v) => params({ base_rate: Number(v.base_rate), current_rate: Number(v.current_rate) })}
              hint={`Variación de la tasa: ${pctChange(e.base_rate, e.current_rate)}. Solo cambia el costo de los insumos con precio en divisas.`} />
          )}

          {e.method === 'INPUTS' && (
            <Paper withBorder radius="md" p="sm" mb="md">
              <Group justify="space-between" mb="xs" wrap="wrap">
                <Group gap="xs">
                  <Title order={5}>Precios de los insumos</Title>
                  <SegmentedControl size="xs" value={filter} onChange={setFilter} data={[{ value: 'changed', label: 'Con cambio' }, { value: 'all', label: 'Todos' }]} />
                  <TextInput size="xs" placeholder="Buscar insumo…" value={search} onChange={(x) => setSearch(x.currentTarget.value)} />
                </Group>
                {dirty && <Group gap="xs">
                  <Text size="xs" c="dimmed">{Object.keys(prices).length} cambio(s) sin guardar</Text>
                  <Button size="xs" variant="default" onClick={() => setPrices({})}>Descartar</Button>
                  <Button size="xs" loading={busy === 'prices'} onClick={savePrices}>Guardar precios</Button>
                </Group>}
              </Group>
              {inputs.length === 0 ? (
                <Text size="sm" c="dimmed">{filter === 'changed' ? 'Ningún precio cambió. Elija «Todos» para cargar los precios nuevos.' : 'Sin insumos.'}</Text>
              ) : (
                <Table.ScrollContainer minWidth={780}>
                  <Table fz="xs" striped>
                    <Table.Thead><Table.Tr>
                      <Table.Th>Código</Table.Th><Table.Th>Insumo</Table.Th><Table.Th>Und.</Table.Th><Table.Th className="num">Cantidad usada</Table.Th>
                      <Table.Th className="num">Precio base</Table.Th><Table.Th className="num" w={150}>Precio nuevo</Table.Th><Table.Th className="num">Variación</Table.Th>
                    </Table.Tr></Table.Thead>
                    <Table.Tbody>
                      {inputs.map((i) => {
                        const v = prices[i.project_input_id] ?? Number(i.current_value);
                        return (
                          <Table.Tr key={i.id}>
                            <Table.Td className="mono">{i.code}</Table.Td><Table.Td>{i.description}</Table.Td><Table.Td>{i.unit_code}</Table.Td>
                            <Table.Td className="num">{num(i.quantity, 2)}</Table.Td>
                            <Table.Td className="num">{num(i.base_value, 2)} {i.currency_code === 'USD' ? 'US$' : 'Bs.'}</Table.Td>
                            <Table.Td>{editable ? (
                              <NumberInput size="xs" min={0} decimalScale={4} hideControls value={v} styles={{ input: { textAlign: 'right' } }}
                                onChange={(x) => setPrices((o) => ({ ...o, [i.project_input_id]: x }))} />
                            ) : <Text size="xs" ta="right">{num(i.current_value, 2)}</Text>}</Table.Td>
                            <Table.Td className="num">{pctChange(i.base_value, String(v))}</Table.Td>
                          </Table.Tr>
                        );
                      })}
                    </Table.Tbody>
                  </Table>
                </Table.ScrollContainer>
              )}
              <Text size="xs" c="dimmed" mt="xs">Por omisión, el precio nuevo es el actual de la base de precios. Los precios van en la moneda de cada insumo.</Text>
            </Paper>
          )}

          {e.method !== 'POLYNOMIAL' && (
            <Paper withBorder radius="md" p="sm" mb="md">
              <Title order={5} mb="xs">Partidas valuadas</Title>
              <Table.ScrollContainer minWidth={760}>
                <Table fz="xs" striped>
                  <Table.Thead><Table.Tr>
                    <Table.Th>Nº</Table.Th><Table.Th>Partida</Table.Th><Table.Th className="num">Cantidad</Table.Th><Table.Th className="num">Precio contrato</Table.Th>
                    <Table.Th className="num">Precio reconsiderado</Table.Th><Table.Th className="num">Monto valuado</Table.Th><Table.Th className="num">Variación</Table.Th>
                  </Table.Tr></Table.Thead>
                  <Table.Tbody>
                    {d.items.map((r) => (
                      <Table.Tr key={r.id}>
                        <Table.Td>{r.code}</Table.Td><Table.Td>{r.description}<Text size="xs" c="dimmed">{r.unit_code}</Text></Table.Td>
                        <Table.Td className="num">{num(r.quantity, 2)}</Table.Td><Table.Td className="num">{num(r.base_value, 2)}</Table.Td>
                        <Table.Td className="num">{num(r.current_value, 2)}</Table.Td><Table.Td className="num">{num(r.amount, 2)}</Table.Td>
                        <Table.Td className="num" fw={600}>{signed(r.variation)}</Table.Td>
                      </Table.Tr>
                    ))}
                  </Table.Tbody>
                  <Table.Tfoot><Table.Tr>
                    <Table.Th colSpan={5}>Total</Table.Th><Table.Th className="num">{num(s.valued, 2)}</Table.Th><Table.Th className="num">{signed(s.gross)}</Table.Th>
                  </Table.Tr></Table.Tfoot>
                </Table>
              </Table.ScrollContainer>
            </Paper>
          )}
        </Grid.Col>

        <Grid.Col span={{ base: 12, xl: 4 }}>
          <Paper withBorder radius="md" p="sm">
            <Title order={5} mb="xs">Resumen ({p.currency_code === 'USD' ? 'US$' : 'Bs.'}, sin IVA)</Title>
            <Stack gap={4}>
              <Row label="Monto valuado" value={num(s.valued, 2)} />
              <Row label="Variación sobre lo valuado" value={signed(s.gross)} />
              <Row label={`Parte del anticipo (${num(s.advancePct, 2)} % amortizado)`} value={signed(-Number(s.advanceShare))} />
              <Divider my={4} />
              <Row label="Reconsideración a reconocer" value={signed(s.variation)} bold />
            </Stack>
            <Text size="xs" c="dimmed" mt="xs">{signed(s.variationPct)} % de lo valuado. {ESC_METHODS[e.method].help}</Text>
            <Alert color="blue" variant="light" mt="sm" icon={<IconInfoCircle size={16} />}>
              <Text size="xs">Lo cubierto por el anticipo se pagó por adelantado y no se reconsidera.</Text>
            </Alert>
          </Paper>
        </Grid.Col>
      </Grid>

      <DataModal opened={modal === 'data'} d={d} projectId={id} onClose={() => setModal(null)} onDone={refresh} />
      <ReturnModal opened={modal === 'return'} needReason={!!me && me !== e.submitted_by} onClose={() => setModal(null)}
        onConfirm={(reason) => run('return', () => post(`/escalations/${id}/${eid}/return`, { reason }), 'Devuelta a borrador.').then(() => setModal(null))} />
      <Modal opened={modal === 'delete'} onClose={() => setModal(null)} title={`Eliminar la ${e.name}`}>
        <Text size="sm">Se borra con su cálculo. La valuación no cambia.</Text>
        <Group justify="flex-end" mt="md"><Button variant="default" onClick={() => setModal(null)}>Cancelar</Button>
          <Button color="red" loading={busy === 'delete'} onClick={() => run('delete', async () => { await del(`/escalations/${id}/${eid}`); nav(`/reconsideraciones/listado/${id}`); }, 'Reconsideración eliminada.')}>Eliminar</Button></Group>
      </Modal>
    </>
  );
}

function Row({ label, value, bold }: { label: string; value: string; bold?: boolean }) {
  return <Group justify="space-between" gap="xs" wrap="nowrap"><Text size="sm" fw={bold ? 700 : 400}>{label}</Text><Text size="sm" fw={bold ? 700 : 400}>{value}</Text></Group>;
}

/** Parámetros del método (meses de los índices o tasas), editables en borrador. */
function Params({ fields, editable, busy, hint, onSave }: {
  fields: { key: string; label: string; value: string; type: 'month' | 'number' }[]; editable: boolean; busy: boolean; hint: string; onSave: (v: Record<string, string>) => void;
}) {
  const [v, setV] = useState(Object.fromEntries(fields.map((f) => [f.key, f.value])));
  const changed = fields.some((f) => v[f.key] !== f.value);
  return (
    <Paper withBorder radius="md" p="sm" mb="md">
      <Group align="flex-end" wrap="wrap">
        {fields.map((f) => f.type === 'month'
          ? <TextInput key={f.key} type="month" label={f.label} value={v[f.key]} disabled={!editable} onChange={(x) => setV({ ...v, [f.key]: x.currentTarget.value })} />
          : <NumberInput key={f.key} label={f.label} min={0} decimalScale={8} hideControls value={v[f.key]} disabled={!editable} w={220}
            onChange={(x) => setV({ ...v, [f.key]: String(x) })} />)}
        {editable && <Button loading={busy} disabled={!changed || fields.some((f) => !v[f.key])} onClick={() => onSave(v)}>Recalcular</Button>}
      </Group>
      <Text size="xs" c="dimmed" mt="xs">{hint}</Text>
    </Paper>
  );
}

function DataModal({ opened, d, projectId, onClose, onDone }: { opened: boolean; d: EscalationDetail; projectId: string; onClose: () => void; onDone: () => Promise<unknown> }) {
  const e = d.escalation;
  const [f, setF] = useState({ escalation_date: '', notes: '' });
  const [loaded, setLoaded] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  if (opened && !loaded) {
    setLoaded(true);
    setF({ escalation_date: e.escalation_date, notes: e.notes ?? '' });
    setError(null);
  }
  if (!opened && loaded) setLoaded(false);
  const save = async () => {
    setBusy(true);
    setError(null);
    try {
      await put(`/escalations/${projectId}/${e.id}`, { escalation_date: f.escalation_date, notes: f.notes.trim() || null });
      await onDone();
      notifyOk('Reconsideración actualizada.');
      onClose();
    } catch (x) { setError(x instanceof ApiError ? x.message : 'No se pudo guardar.'); } finally { setBusy(false); }
  };
  return (
    <Modal opened={opened} onClose={onClose} title={`Datos de la ${e.name}`}>
      <Stack>
        <TextInput type="date" label="Fecha" required value={f.escalation_date} onChange={(x) => setF({ ...f, escalation_date: x.currentTarget.value })} maw={200} />
        <Textarea label="Notas" autosize minRows={3} maxLength={2000} value={f.notes} onChange={(x) => setF({ ...f, notes: x.currentTarget.value })} />
        {error && <Alert color="red">{error}</Alert>}
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button loading={busy} disabled={!f.escalation_date} onClick={save}>Guardar</Button></Group>
      </Stack>
    </Modal>
  );
}
