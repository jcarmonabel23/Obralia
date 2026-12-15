import { useState } from 'react';
import { useParams } from 'react-router-dom';
import { ActionIcon, Alert, Button, Group, Loader, Modal, NumberInput, Paper, SimpleGrid, Stack, Table, Text, TextInput, Title } from '@mantine/core';
import { IconPencil, IconPlus, IconTrash } from '@tabler/icons-react';
import { ApiError, del, notifyError, notifyOk, post, put } from '@/api/client';
import type { AdvanceRow, Deduction } from '@/api/types';
import { date, money, num, SYMBOL, today } from '@/lib/format';
import { useAdvances, useDeductions, useRefreshValuations } from '@/lib/valuations';
import { useCan } from '@/store/session';
import { DeductionsEditor } from './ValuationPage';
import { Stat, ValHeader } from './ValShell';

/** Anticipo de la obra: % que se amortiza en cada valuación y pagos recibidos. */
export function AdvancesPage() {
  const { id = '' } = useParams();
  const can = useCan();
  const q = useAdvances(id);
  const refresh = useRefreshValuations(id);
  const [pct, setPct] = useState<number | string | null>(null);
  const [editing, setEditing] = useState<AdvanceRow | 'new' | null>(null);
  const [busy, setBusy] = useState(false);

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Obra no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: d } = q.data;
  const cur = p.currency_code;
  const s = d.status;
  const savePct = async () => {
    setBusy(true);
    try { await put(`/valuations/${id}/advances/terms`, { advance_pct: Number(pct) || 0 }); await refresh(); setPct(null); notifyOk('Porcentaje de anticipo guardado.'); }
    catch (e) { notifyError(e); } finally { setBusy(false); }
  };
  const remove = async (r: AdvanceRow) => {
    try { await del(`/valuations/${id}/advances/${r.id}`); await refresh(); notifyOk('Anticipo eliminado.'); } catch (e) { notifyError(e); }
  };

  return (
    <>
      <ValHeader project={p} current="VAL_ADVANCES" actions={can('VAL_ADVANCES', 'add_new') && (
        <Button leftSection={<IconPlus size={16} />} onClick={() => setEditing('new')}>Registrar anticipo</Button>
      )} />
      <Paper withBorder radius="md" p="sm" mb="md">
        <SimpleGrid cols={{ base: 2, sm: 4 }}>
          <Stat label="Anticipo pactado" value={money(s.agreed, cur)} hint={`${num(s.pct, 2)} % del contrato sin IVA`} />
          <Stat label="Recibido" value={money(s.received, cur)} />
          <Stat label="Amortizado (valuaciones aprobadas)" value={money(s.amortized, cur)} />
          <Stat label="Saldo por amortizar" value={money(s.balance, cur)} />
        </SimpleGrid>
      </Paper>
      <Paper withBorder radius="md" p="sm" mb="md">
        <Group align="flex-end" gap="sm">
          <NumberInput label="Anticipo contractual %" description="Cada valuación amortiza este % de su monto, sin pasar del saldo; la final amortiza todo el saldo."
            w={420} value={pct ?? Number(s.pct)} onChange={setPct} min={0} max={100} decimalScale={4} decimalSeparator="," disabled={!can('VAL_ADVANCES', 'edit')} />
          {pct !== null && <Button loading={busy} onClick={savePct}>Guardar</Button>}
        </Group>
        <Text size="xs" c="dimmed" mt={6}>El cambio se aplica a las valuaciones aún no aprobadas; las aprobadas no cambian.</Text>
      </Paper>
      <Paper withBorder radius="md">
        {d.rows.length === 0 ? <Text c="dimmed" ta="center" p="xl">No hay anticipos registrados.</Text> : (
          <Table striped fz="sm">
            <Table.Thead><Table.Tr><Table.Th>Fecha</Table.Th><Table.Th>Referencia</Table.Th><Table.Th>Notas</Table.Th><Table.Th className="num">Monto ({SYMBOL[cur]})</Table.Th><Table.Th w={80} /></Table.Tr></Table.Thead>
            <Table.Tbody>
              {d.rows.map((r) => (
                <Table.Tr key={r.id}>
                  <Table.Td>{date(r.received_on)}</Table.Td><Table.Td>{r.reference ?? '—'}</Table.Td><Table.Td>{r.notes ?? ''}</Table.Td>
                  <Table.Td className="num">{num(r.amount, 2)}</Table.Td>
                  <Table.Td><Group gap={4} justify="flex-end">
                    {can('VAL_ADVANCES', 'edit') && <ActionIcon variant="subtle" aria-label="Editar" onClick={() => setEditing(r)}><IconPencil size={14} /></ActionIcon>}
                    {can('VAL_ADVANCES', 'delete') && <ActionIcon variant="subtle" color="red" aria-label="Eliminar" onClick={() => remove(r)}><IconTrash size={14} /></ActionIcon>}
                  </Group></Table.Td>
                </Table.Tr>
              ))}
            </Table.Tbody>
          </Table>
        )}
      </Paper>
      <Text size="xs" c="dimmed" mt="xs">Montos en la moneda del contrato y sin IVA. Un anticipo cuenta para las valuaciones con fecha igual o posterior a su recepción.</Text>
      <AdvanceModal row={editing} projectId={id} cur={cur} onClose={() => setEditing(null)} onDone={refresh} />
    </>
  );
}

function AdvanceModal({ row, projectId, cur, onClose, onDone }: { row: AdvanceRow | 'new' | null; projectId: string; cur: 'USD' | 'VES'; onClose: () => void; onDone: () => Promise<unknown> }) {
  const [f, setF] = useState({ received_on: '', reference: '', amount: '' as number | string, notes: '' });
  const [opened, setOpened] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const key = row === 'new' ? 'new' : row?.id ?? null;
  if (key && opened !== key) {
    setOpened(key);
    setF(row && row !== 'new' ? { received_on: row.received_on, reference: row.reference ?? '', amount: Number(row.amount), notes: row.notes ?? '' }
      : { received_on: today(), reference: '', amount: '', notes: '' });
    setError(null);
  }
  if (!key && opened) setOpened(null);
  const save = async () => {
    setBusy(true);
    setError(null);
    const body = { ...f, reference: f.reference.trim() || null, notes: f.notes.trim() || null, amount: Number(f.amount) };
    try {
      if (row === 'new') await post(`/valuations/${projectId}/advances`, body); else await put(`/valuations/${projectId}/advances/${row!.id}`, body);
      await onDone();
      notifyOk('Anticipo guardado.');
      onClose();
    } catch (e) { setError(e instanceof ApiError ? e.message : 'No se pudo guardar.'); } finally { setBusy(false); }
  };
  return (
    <Modal opened={!!row} onClose={onClose} title={row === 'new' ? 'Registrar anticipo' : 'Editar anticipo'}>
      <Stack>
        <Group grow>
          <TextInput type="date" label="Recibido el" required value={f.received_on} onChange={(e) => setF({ ...f, received_on: e.currentTarget.value })} />
          <NumberInput label={`Monto (${SYMBOL[cur]}, sin IVA)`} required min={0.01} decimalScale={2} decimalSeparator="," thousandSeparator="." value={f.amount} onChange={(x) => setF({ ...f, amount: x })} />
        </Group>
        <TextInput label="Referencia" placeholder="Nº de transferencia o cheque" maxLength={60} value={f.reference} onChange={(e) => setF({ ...f, reference: e.currentTarget.value })} />
        <TextInput label="Notas" maxLength={1000} value={f.notes} onChange={(e) => setF({ ...f, notes: e.currentTarget.value })} />
        {error && <Alert color="red">{error}</Alert>}
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button loading={busy} disabled={!f.received_on || !Number(f.amount)} onClick={save}>Guardar</Button></Group>
      </Stack>
    </Modal>
  );
}

/** Retenciones de la obra: se copian a cada valuación nueva. */
export function DeductionsPage() {
  const { id = '' } = useParams();
  const can = useCan();
  const q = useDeductions(id);
  const refresh = useRefreshValuations(id);
  const [rows, setRows] = useState<Deduction[] | null>(null);
  const [busy, setBusy] = useState(false);

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Obra no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: d } = q.data;
  const edit = can('VAL_DEDUCTIONS', 'edit');
  const current = rows ?? d.rows.map((x) => ({ ...x, pct: String(Number(x.pct)) }));
  const update = (f: (l: Deduction[]) => Deduction[]) => setRows(f(current));
  const save = async () => {
    setBusy(true);
    try {
      await put(`/valuations/${id}/deductions`, { rows: current.filter((x) => x.name.trim()).map((x) => ({ ...x, pct: Number(x.pct) || 0 })) });
      await refresh();
      setRows(null);
      notifyOk('Retenciones guardadas.');
    } catch (e) { notifyError(e); } finally { setBusy(false); }
  };
  return (
    <>
      <ValHeader project={p} current="VAL_DEDUCTIONS" />
      <Paper withBorder radius="md" p="md" maw={860}>
        <Title order={5} mb={4}>Retenciones de la carátula</Title>
        <Text size="sm" c="dimmed" mb="sm">Se copian a cada valuación nueva, donde se pueden ajustar mientras está en borrador. Cambiar esta lista no toca las valuaciones ya creadas.</Text>
        <DeductionsEditor rows={current} set={(i, x) => update((l) => l.map((y, j) => (j === i ? { ...y, ...x } : y)))} setRows={update} disabled={!edit} />
        {edit && rows && (
          <Group justify="flex-end" mt="md"><Button variant="default" onClick={() => setRows(null)}>Descartar</Button><Button loading={busy} onClick={save}>Guardar</Button></Group>
        )}
      </Paper>
    </>
  );
}
