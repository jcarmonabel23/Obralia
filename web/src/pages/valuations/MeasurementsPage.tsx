import { useMemo, useState } from 'react';
import { useParams } from 'react-router-dom';
import { ActionIcon, Alert, Badge, Button, Checkbox, Group, Loader, Menu, Modal, NumberInput, Paper, SegmentedControl, Select, Stack, Table, Text, TextInput, Tooltip } from '@mantine/core';
import { IconCheck, IconChevronDown, IconDownload, IconPencil, IconPlus, IconTrash, IconX } from '@tabler/icons-react';
import { ApiError, del, download, notifyError, notifyOk, post, put } from '@/api/client';
import type { MeasurementRow, MeasurementSummaryRow } from '@/api/types';
import { date, num, today } from '@/lib/format';
import { useMeasurements, useRefreshValuations } from '@/lib/valuations';
import { useCan, useSession } from '@/store/session';
import { ValHeader } from './ValShell';

/** Mediciones de una obra: cómputos por partida, su aprobación y el resumen contra lo presupuestado. */
export function MeasurementsPage() {
  const { id = '' } = useParams();
  const can = useCan();
  const me = useSession((s) => s.session?.user.id);
  const q = useMeasurements(id);
  const refresh = useRefreshValuations(id);
  const [tab, setTab] = useState('list');
  const [item, setItem] = useState<string | null>(null);
  const [status, setStatus] = useState('all');
  const [selected, setSelected] = useState<string[]>([]);
  const [editing, setEditing] = useState<MeasurementRow | 'new' | null>(null);
  const [busy, setBusy] = useState<string | null>(null);

  const items = useMemo(() => (q.data?.data.summary ?? []).filter((r) => r.row_type === 'ITEM'), [q.data]);
  const rows = useMemo(() => (q.data?.data.rows ?? []).filter((m) => (!item || m.budget_item_id === item) && (status === 'all' || m.status === status)), [q.data, item, status]);
  const number = useMemo(() => Object.fromEntries(items.map((r) => [r.id, r.number])), [items]);

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Obra no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: d } = q.data;
  const approver = can('PRJ_MEASUREMENTS', 'approve');
  const sel = rows.filter((m) => selected.includes(m.id));
  const toApprove = sel.filter((m) => m.status === 'DRAFT');
  const toUnapprove = sel.filter((m) => m.status === 'APPROVED' && (!m.valuation_id || m.valuation_status === 'DRAFT'));
  const ownSelected = toApprove.some((m) => m.created_by === me);
  const act = async (key: string, url: string, ids: string[], ok: string) => {
    setBusy(key);
    try { await post(url, { ids }); await refresh(); setSelected([]); notifyOk(ok); } catch (e) { notifyError(e); } finally { setBusy(null); }
  };
  const save = async (format: string) => {
    setBusy('download');
    try { await download(`/measurements/${id}/export`, { format, budget_item_id: item, status: status === 'all' ? null : status }); } catch (e) { notifyError(e, 'No se pudo descargar'); } finally { setBusy(null); }
  };
  const remove = async (m: MeasurementRow) => {
    try { await del(`/measurements/${id}/${m.id}`); await refresh(); notifyOk('Medición eliminada.'); } catch (e) { notifyError(e); }
  };

  return (
    <>
      <ValHeader project={p} current="PRJ_MEASUREMENTS" actions={<>
        {can('PRJ_MEASUREMENTS', 'add_new') && <Button leftSection={<IconPlus size={16} />} onClick={() => setEditing('new')}>Nueva medición</Button>}
        {can('PRJ_MEASUREMENTS', 'download') && (
          <Menu position="bottom-end">
            <Menu.Target><Button variant="default" leftSection={<IconDownload size={16} />} rightSection={<IconChevronDown size={14} />} loading={busy === 'download'}>Descargar</Button></Menu.Target>
            <Menu.Dropdown><Menu.Item onClick={() => save('pdf')}>PDF</Menu.Item><Menu.Item onClick={() => save('xlsx')}>Excel</Menu.Item></Menu.Dropdown>
          </Menu>
        )}
      </>} />
      <SegmentedControl size="xs" mb="sm" value={tab} onChange={setTab} data={[{ value: 'list', label: `Mediciones (${d.rows.length})` }, { value: 'summary', label: 'Resumen por partida' }]} />

      {tab === 'list' ? (
        <>
          <Group mb="xs" justify="space-between" wrap="wrap">
            <Group gap="xs">
              <Select size="xs" w={360} placeholder="Todas las partidas" clearable searchable value={item} onChange={setItem}
                data={items.map((r) => ({ value: r.id, label: `${r.number} · ${r.description.slice(0, 80)}` }))} />
              <SegmentedControl size="xs" value={status} onChange={setStatus} data={[{ value: 'all', label: 'Todas' }, { value: 'DRAFT', label: 'Por aprobar' }, { value: 'APPROVED', label: 'Aprobadas' }]} />
            </Group>
            {approver && sel.length > 0 && (
              <Group gap="xs">
                <Text size="sm" c="dimmed">{sel.length} seleccionada(s)</Text>
                <Tooltip label="No puede aprobar mediciones que usted cargó" disabled={!ownSelected}>
                  <Button size="xs" color="teal" leftSection={<IconCheck size={14} />} disabled={!toApprove.length || ownSelected} loading={busy === 'approve'}
                    onClick={() => act('approve', `/measurements/${id}/approve`, toApprove.map((m) => m.id), `${toApprove.length} medición(es) aprobada(s).`)}>Aprobar ({toApprove.length})</Button>
                </Tooltip>
                <Button size="xs" variant="default" leftSection={<IconX size={14} />} disabled={!toUnapprove.length} loading={busy === 'unapprove'}
                  onClick={() => act('unapprove', `/measurements/${id}/unapprove`, toUnapprove.map((m) => m.id), 'Aprobación quitada.')}>Quitar aprobación ({toUnapprove.length})</Button>
              </Group>
            )}
          </Group>
          <Paper withBorder radius="md">
            <Table.ScrollContainer minWidth={980}>
              <Table striped fz="sm">
                <Table.Thead><Table.Tr>
                  {approver && <Table.Th w={36}><Checkbox aria-label="Seleccionar todas" checked={rows.length > 0 && sel.length === rows.length}
                    indeterminate={sel.length > 0 && sel.length < rows.length} onChange={(e) => setSelected(e.currentTarget.checked ? rows.map((m) => m.id) : [])} /></Table.Th>}
                  <Table.Th>Fecha</Table.Th><Table.Th>Partida</Table.Th><Table.Th>Descripción</Table.Th><Table.Th className="num">Largo</Table.Th><Table.Th className="num">Ancho</Table.Th>
                  <Table.Th className="num">Alto</Table.Th><Table.Th className="num">Veces</Table.Th><Table.Th className="num">Cantidad</Table.Th><Table.Th>Estado</Table.Th><Table.Th w={70} />
                </Table.Tr></Table.Thead>
                <Table.Tbody>
                  {rows.map((m) => (
                    <Table.Tr key={m.id}>
                      {approver && <Table.Td><Checkbox aria-label="Seleccionar" checked={selected.includes(m.id)}
                        onChange={(e) => setSelected((s) => (e.currentTarget.checked ? [...s, m.id] : s.filter((x) => x !== m.id)))} /></Table.Td>}
                      <Table.Td>{date(m.measured_on)}</Table.Td>
                      <Table.Td maw={280}><Tooltip label={m.item_description} multiline w={420} openDelay={400}>
                        <Text size="xs" lineClamp={2}><b className="mono">{number[m.budget_item_id]}</b> {m.item_description}</Text></Tooltip></Table.Td>
                      <Table.Td>{m.description ?? ''}<Text size="xs" c="dimmed">{m.created_by_name}</Text></Table.Td>
                      <Table.Td className="num">{m.length !== null ? num(m.length, 2) : ''}</Table.Td>
                      <Table.Td className="num">{m.width !== null ? num(m.width, 2) : ''}</Table.Td>
                      <Table.Td className="num">{m.height !== null ? num(m.height, 2) : ''}</Table.Td>
                      <Table.Td className="num">{Number(m.times) !== 1 ? num(m.times, 2) : ''}</Table.Td>
                      <Table.Td className="num" fw={600} c={Number(m.quantity) < 0 ? 'red' : undefined}>{num(m.quantity, 2)} <Text span size="xs" c="dimmed">{m.unit_code}</Text></Table.Td>
                      <Table.Td>
                        <Badge color={m.status === 'APPROVED' ? 'teal' : 'yellow'} variant="light">{m.status === 'APPROVED' ? 'Aprobada' : 'Por aprobar'}</Badge>
                        {m.valuation_number && <Text size="xs" c="dimmed">En {m.valuation_label ?? `Val. Nº ${m.valuation_number}`}</Text>}
                      </Table.Td>
                      <Table.Td><Group gap={2} justify="flex-end" wrap="nowrap">
                        {m.status === 'DRAFT' && can('PRJ_MEASUREMENTS', 'edit') && <ActionIcon variant="subtle" aria-label="Editar" onClick={() => setEditing(m)}><IconPencil size={14} /></ActionIcon>}
                        {m.status === 'DRAFT' && can('PRJ_MEASUREMENTS', 'delete') && <ActionIcon variant="subtle" color="red" aria-label="Eliminar" onClick={() => remove(m)}><IconTrash size={14} /></ActionIcon>}
                      </Group></Table.Td>
                    </Table.Tr>
                  ))}
                  {rows.length === 0 && <Table.Tr><Table.Td colSpan={11}><Text c="dimmed" ta="center" size="sm" p="md">Sin mediciones con ese filtro.</Text></Table.Td></Table.Tr>}
                </Table.Tbody>
              </Table>
            </Table.ScrollContainer>
          </Paper>
          <Text size="xs" c="dimmed" mt="xs">Cantidad = largo × ancho × alto (las dimensiones cargadas) × veces. Una cantidad negativa descuenta (vanos, por ejemplo). Solo las aprobadas pasan a una valuación, y las aprueba otra persona.</Text>
        </>
      ) : <Summary rows={d.summary} onPick={(r) => { setItem(r.id); setTab('list'); }} />}

      <MeasurementModal row={editing} items={items} projectId={id} defaultItem={item} onClose={() => setEditing(null)} onDone={refresh} />
    </>
  );
}

function Summary({ rows, onPick }: { rows: MeasurementSummaryRow[]; onPick: (r: MeasurementSummaryRow) => void }) {
  return (
    <Paper withBorder radius="md">
      <Table.ScrollContainer minWidth={860}>
        <Table striped highlightOnHover fz="sm">
          <Table.Thead><Table.Tr>
            <Table.Th w={50}>Nº</Table.Th><Table.Th>Partida</Table.Th><Table.Th>Und.</Table.Th><Table.Th className="num">Presupuestado</Table.Th><Table.Th className="num">Medido (aprobado)</Table.Th>
            <Table.Th className="num">% medido</Table.Th><Table.Th className="num">Por aprobar</Table.Th><Table.Th className="num">Valuado</Table.Th>
          </Table.Tr></Table.Thead>
          <Table.Tbody>
            {rows.map((r) => r.row_type === 'CHAPTER' ? (
              <Table.Tr key={r.id}><Table.Td className="mono" fw={600}>{r.number}</Table.Td><Table.Td colSpan={7} fw={600}>{r.description}</Table.Td></Table.Tr>
            ) : (
              <Table.Tr key={r.id} style={{ cursor: r.count ? 'pointer' : undefined }} onClick={() => r.count && onPick(r)}>
                <Table.Td className="mono">{r.number}</Table.Td>
                <Table.Td><Text size="sm" lineClamp={1}>{r.description}</Text></Table.Td>
                <Table.Td>{r.unit_code}</Table.Td>
                <Table.Td className="num">{num(r.budget, 2)}</Table.Td>
                <Table.Td className="num">{Number(r.approved) ? num(r.approved, 2) : ''}</Table.Td>
                <Table.Td className="num" c={Number(r.pct) > 100 ? 'red' : undefined}>{Number(r.approved) && r.pct !== null ? `${num(r.pct, 1)} %` : ''}</Table.Td>
                <Table.Td className="num">{Number(r.draft) ? num(r.draft, 2) : ''}</Table.Td>
                <Table.Td className="num">{Number(r.valued) ? num(r.valued, 2) : ''}</Table.Td>
              </Table.Tr>
            ))}
          </Table.Tbody>
        </Table>
      </Table.ScrollContainer>
    </Paper>
  );
}

type Form = { budget_item_id: string | null; measured_on: string; description: string; length: number | string; width: number | string; height: number | string; times: number | string; quantity: number | string };

function MeasurementModal({ row, items, projectId, defaultItem, onClose, onDone }: {
  row: MeasurementRow | 'new' | null; items: MeasurementSummaryRow[]; projectId: string; defaultItem: string | null; onClose: () => void; onDone: () => Promise<unknown>;
}) {
  const empty: Form = { budget_item_id: defaultItem, measured_on: today(), description: '', length: '', width: '', height: '', times: 1, quantity: '' };
  const [f, setF] = useState<Form>(empty);
  const [opened, setOpened] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const key = row === 'new' ? 'new' : row?.id ?? null;
  if (key && opened !== key) {
    setOpened(key);
    const n = (v: string | null) => (v === null ? '' : Number(v));
    setF(row && row !== 'new' ? {
      budget_item_id: row.budget_item_id, measured_on: row.measured_on, description: row.description ?? '', length: n(row.length), width: n(row.width), height: n(row.height),
      times: Number(row.times), quantity: row.length === null && row.width === null && row.height === null ? Number(row.quantity) / Number(row.times) : '',
    } : empty);
    setError(null);
  }
  if (!key && opened) setOpened(null);
  const dims = [f.length, f.width, f.height].filter((x) => x !== '' && x !== null);
  const base = dims.length ? dims.reduce<number>((a, x) => a * Number(x), 1) : f.quantity === '' ? null : Number(f.quantity);
  const total = base === null ? null : base * (Number(f.times) || 0);
  const it = items.find((r) => r.id === f.budget_item_id);
  const save = async (again: boolean) => {
    setBusy(true);
    setError(null);
    const v = (x: number | string) => (x === '' ? null : Number(x));
    const body = { ...f, description: f.description.trim() || null, length: v(f.length), width: v(f.width), height: v(f.height), times: v(f.times) ?? 1, quantity: dims.length ? null : v(f.quantity) };
    try {
      if (row === 'new') await post(`/measurements/${projectId}`, body); else await put(`/measurements/${projectId}/${row!.id}`, body);
      await onDone();
      notifyOk('Medición guardada.');
      if (again) setF({ ...f, description: '', length: '', width: '', height: '', times: 1, quantity: '' }); else onClose();
    } catch (e) { setError(e instanceof ApiError ? e.message : 'No se pudo guardar.'); } finally { setBusy(false); }
  };
  const dim = (label: string, k: 'length' | 'width' | 'height') => (
    <NumberInput label={label} value={f[k]} onChange={(x) => setF({ ...f, [k]: x, quantity: '' })} decimalScale={4} decimalSeparator="," hideControls />
  );
  return (
    <Modal opened={!!row} onClose={onClose} size="lg" title={row === 'new' ? 'Nueva medición' : 'Editar medición'}>
      <Stack>
        <Select label="Partida" required searchable value={f.budget_item_id} onChange={(x) => setF({ ...f, budget_item_id: x })}
          data={items.map((r) => ({ value: r.id, label: `${r.number} · ${r.description.slice(0, 90)}` }))} comboboxProps={{ withinPortal: true }} />
        {it && <Text size="xs" c="dimmed">Presupuestado {num(it.budget, 2)} {it.unit_code} · medido y aprobado {num(it.approved, 2)} · por aprobar {num(it.draft, 2)}</Text>}
        <Group grow>
          <TextInput type="date" label="Fecha" required value={f.measured_on} onChange={(e) => setF({ ...f, measured_on: e.currentTarget.value })} />
          <TextInput label="Descripción" placeholder="Eje, nivel, ambiente…" maxLength={300} value={f.description} onChange={(e) => setF({ ...f, description: e.currentTarget.value })} />
        </Group>
        <Group grow>{dim('Largo', 'length')}{dim('Ancho', 'width')}{dim('Alto', 'height')}
          <NumberInput label="Veces" description="Negativo descuenta" value={f.times} onChange={(x) => setF({ ...f, times: x })} decimalScale={4} decimalSeparator="," hideControls />
        </Group>
        <NumberInput label="O la cantidad directa" description="Si no usa dimensiones" disabled={dims.length > 0} value={f.quantity} onChange={(x) => setF({ ...f, quantity: x })}
          decimalScale={4} decimalSeparator="," hideControls w={220} />
        <Text size="sm">Cantidad: <b>{total === null ? '—' : num(total, 4)}</b> {it?.unit_code}</Text>
        {error && <Alert color="red">{error}</Alert>}
        <Group justify="flex-end">
          <Button variant="default" onClick={onClose}>Cancelar</Button>
          {row === 'new' && <Button variant="light" loading={busy} disabled={!f.budget_item_id || !total} onClick={() => save(true)}>Guardar y otra</Button>}
          <Button loading={busy} disabled={!f.budget_item_id || !total} onClick={() => save(false)}>Guardar</Button>
        </Group>
      </Stack>
    </Modal>
  );
}
