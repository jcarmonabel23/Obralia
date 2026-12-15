import { useState } from 'react';
import { useParams } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { ActionIcon, Alert, Badge, Button, Divider, Grid, Group, List, Loader, Menu, Modal, Paper, SegmentedControl, Stack, Table, Text, Textarea, TextInput, Title, Tooltip } from '@mantine/core';
import { IconAlertTriangle, IconArrowBackUp, IconCheck, IconChevronDown, IconDownload, IconFlag, IconInfoCircle, IconLock, IconPencil, IconSend, IconTrash } from '@tabler/icons-react';
import { ApiError, del, download, notifyError, notifyOk, post, put } from '@/api/client';
import type { ClosingDetail } from '@/api/types';
import { date, dateTime, num, today } from '@/lib/format';
import { ESC_METHODS, useClosing, useRefreshValuations, VAL_STATUS } from '@/lib/valuations';
import { useCan, useSession } from '@/store/session';
import { ReturnModal } from './ChangeOrderPage';
import { ValHeader } from './ValShell';

const signed = (v: string | number | undefined) => `${Number(v) > 0 ? '+' : ''}${num(v, 2)}`;

/** Cierre de una obra: cuadro de cierre, liquidación y acta de terminación. Sin cierre, una vista previa con lo aprobado. */
export function ClosingPage() {
  const { id = '' } = useParams();
  const can = useCan();
  const me = useSession((s) => s.session?.user.id);
  const q = useClosing(id);
  const refresh = useRefreshValuations(id);
  const qc = useQueryClient();
  const [busy, setBusy] = useState<string | null>(null);
  const [problem, setProblem] = useState<{ message: string; items: string[] } | null>(null);
  const [modal, setModal] = useState<'data' | 'return' | 'delete' | null>(null);
  const [onlyPending, setOnlyPending] = useState('all');

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Obra no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: d } = q.data;
  const c = d.closing;
  const s = d.summary;
  const cur = p.currency_code === 'USD' ? 'US$' : 'Bs.';
  const editable = c?.status === 'DRAFT' && can('CLS_CLOSING', 'edit');
  const mine = c && me && (me === c.created_by || me === c.submitted_by);
  const balance = Number(s.balance);

  const run = async (key: string, fn: () => Promise<unknown>, ok: string) => {
    setBusy(key);
    setProblem(null);
    try {
      const r = await fn();
      if (r) qc.setQueryData(['valuations', id, 'closing'], r);
      await refresh();
      notifyOk(ok);
    } catch (e) {
      const items = e instanceof ApiError ? (e.details as { items?: string[] } | undefined)?.items : undefined;
      if (e instanceof ApiError && Array.isArray(items)) setProblem({ message: e.message, items }); else notifyError(e);
    } finally { setBusy(null); }
  };
  const save = async (doc: string, format: string) => {
    setBusy('download');
    try { await download(`/closings/${id}/export`, { doc, format }); } catch (e) { notifyError(e, 'No se pudo descargar'); } finally { setBusy(null); }
  };
  const rows = onlyPending === 'pending'
    ? d.rows.filter((r, i, l) => (r.row_type === 'ITEM' ? Number(r.pending) !== 0 : l.slice(i + 1).find((x) => x.row_type === 'CHAPTER' || Number(x.pending) !== 0)?.row_type === 'ITEM'))
    : d.rows;

  return (
    <>
      <ValHeader project={p} current="CLS_CLOSING" actions={<>
        {!c && can('CLS_CLOSING', 'add_new') && (
          <Tooltip label={d.createHint} disabled={!d.createHint}>
            <Button leftSection={<IconFlag size={16} />} disabled={!d.canCreate} onClick={() => setModal('data')}>Iniciar cierre</Button>
          </Tooltip>
        )}
        {editable && <Button variant="default" leftSection={<IconPencil size={16} />} onClick={() => setModal('data')}>Datos del cierre</Button>}
        {editable && <Button leftSection={<IconSend size={16} />} loading={busy === 'submit'} onClick={() => run('submit', () => post(`/closings/${id}/submit`), 'Cierre enviado a aprobación.')}>Enviar a aprobación</Button>}
        {c?.status === 'SUBMITTED' && (can('CLS_CLOSING', 'approve') || (can('CLS_CLOSING', 'edit') && me === c.submitted_by)) && (
          <Button variant="default" leftSection={<IconArrowBackUp size={16} />} onClick={() => setModal('return')}>Devolver a borrador</Button>
        )}
        {c?.status === 'SUBMITTED' && can('CLS_CLOSING', 'approve') && (
          <Tooltip label="Quien elabora o envía el cierre no lo aprueba" disabled={!mine}>
            <Button color="teal" leftSection={<IconCheck size={16} />} loading={busy === 'approve'} disabled={!!mine}
              onClick={() => run('approve', () => post(`/closings/${id}/approve`), 'Cierre aprobado: la obra queda terminada.')}>Aprobar cierre</Button>
          </Tooltip>
        )}
        {c?.status === 'DRAFT' && can('CLS_CLOSING', 'delete') && (
          <ActionIcon variant="default" size="lg" aria-label="Eliminar cierre" onClick={() => setModal('delete')}><IconTrash size={16} /></ActionIcon>
        )}
        {can('CLS_CLOSING', 'download') && (
          <Menu position="bottom-end">
            <Menu.Target><Button variant="default" leftSection={<IconDownload size={16} />} rightSection={<IconChevronDown size={14} />} loading={busy === 'download'}>Descargar</Button></Menu.Target>
            <Menu.Dropdown>
              <Menu.Item onClick={() => save('table', 'pdf')}>Cuadro de cierre (PDF)</Menu.Item>
              <Menu.Item onClick={() => save('table', 'xlsx')}>Cuadro de cierre (Excel)</Menu.Item>
              <Menu.Item disabled={!c} onClick={() => save('act', 'pdf')}>Acta de terminación (PDF)</Menu.Item>
            </Menu.Dropdown>
          </Menu>
        )}
      </>} />

      {c ? (
        <>
          <Group gap="xs" mb={4} wrap="wrap">
            <Title order={4}>Cierre de obra</Title>
            <Badge color={VAL_STATUS[c.status].color}>{c.status === 'APPROVED' ? 'Aprobado' : c.status === 'SUBMITTED' ? 'Por aprobar' : 'Borrador'}</Badge>
            <Text size="sm" c="dimmed">
              Terminación {date(c.completion_date)}{c.acceptance_date && ` · recepción provisional ${date(c.acceptance_date)}`} · acta del {date(c.closing_date)}
            </Text>
          </Group>
          <Text size="xs" c="dimmed" mb="sm">
            {[c.people.createdBy && `Elaborado por ${c.people.createdBy}`, c.people.submittedBy && `enviado por ${c.people.submittedBy} el ${dateTime(c.submitted_at)}`,
              c.people.approvedBy && `aprobado por ${c.people.approvedBy} el ${dateTime(c.approved_at)}`].filter(Boolean).join(' · ')}
          </Text>
          {c.observations && <Text size="sm" mb="sm"><b>Observaciones:</b> {c.observations}</Text>}
          {c.return_reason && c.status === 'DRAFT' && <Alert color="orange" mb="sm" title="Devuelto a borrador">{c.return_reason}</Alert>}
          {c.status === 'APPROVED' && (
            <Alert color="teal" mb="sm" icon={<IconLock size={16} />}>
              Obra cerrada: el cuadro y la liquidación quedaron congelados al aprobar y la obra ya no admite valuaciones, mediciones, actas ni reconsideraciones.
            </Alert>
          )}
        </>
      ) : (
        <Alert color="blue" mb="sm" icon={<IconInfoCircle size={16} />}>
          Vista previa con lo aprobado hasta hoy. Al iniciar el cierre se registran las fechas de terminación y recepción; al aprobarlo, la obra queda cerrada.
        </Alert>
      )}
      {problem && (
        <Alert color="red" mb="sm" icon={<IconAlertTriangle size={16} />} title={problem.message} withCloseButton onClose={() => setProblem(null)}>
          <List size="sm">{problem.items.slice(0, 12).map((x) => <List.Item key={x}>{x}</List.Item>)}</List>
        </Alert>
      )}
      {!problem && c?.status !== 'APPROVED' && d.checks.map((x) => (
        <Alert key={x.code} color={x.level === 'error' ? 'red' : 'yellow'} mb="sm" icon={<IconAlertTriangle size={16} />} title={x.message}>
          {x.items.length > 0 && <Text size="sm">{x.items.slice(0, 10).join(' · ')}{x.items.length > 10 && ` y ${x.items.length - 10} más`}</Text>}
        </Alert>
      ))}

      <Grid gutter="md">
        <Grid.Col span={{ base: 12, xl: 8 }}>
          <Paper withBorder radius="md" p="sm">
            <Group justify="space-between" mb="xs">
              <Title order={5}>Cuadro de cierre</Title>
              <SegmentedControl size="xs" value={onlyPending} onChange={setOnlyPending} data={[{ value: 'all', label: 'Todas' }, { value: 'pending', label: 'Con pendiente' }]} />
            </Group>
            <Table.ScrollContainer minWidth={900}>
              <Table fz="xs" striped>
                <Table.Thead><Table.Tr>
                  <Table.Th w={44}>Nº</Table.Th><Table.Th>Partida</Table.Th><Table.Th className="num">Precio</Table.Th><Table.Th className="num">Contratado</Table.Th>
                  <Table.Th className="num">Valuado</Table.Th><Table.Th className="num">Pendiente</Table.Th><Table.Th className="num">Monto contratado</Table.Th>
                  <Table.Th className="num">Monto valuado</Table.Th><Table.Th className="num">No ejecutado</Table.Th>
                </Table.Tr></Table.Thead>
                <Table.Tbody>
                  {rows.map((r) => r.row_type === 'CHAPTER' ? (
                    <Table.Tr key={r.id} bg="var(--mantine-color-default-hover)"><Table.Td fw={600}>{r.number}</Table.Td><Table.Td colSpan={8} fw={600}>{r.description}</Table.Td></Table.Tr>
                  ) : (
                    <Table.Tr key={r.id}>
                      <Table.Td>{r.number}</Table.Td>
                      <Table.Td>{r.description}<Text size="xs" c="dimmed">{r.unit_code}{Number(r.changes) !== 0 && ` · original ${num(r.original, 2)}, modificación ${signed(r.changes)}`}{r.origin === 'EXTRA' && ' · obra extra'}</Text></Table.Td>
                      <Table.Td className="num">{num(r.unit_price, 2)}</Table.Td>
                      <Table.Td className="num">{num(r.contracted, 2)}</Table.Td>
                      <Table.Td className="num">{num(r.valued, 2)}</Table.Td>
                      <Table.Td className="num" c={Number(r.pending) > 0 ? 'orange' : undefined}>{Number(r.pending) ? num(r.pending, 2) : ''}</Table.Td>
                      <Table.Td className="num">{num(r.contracted_amount, 2)}</Table.Td>
                      <Table.Td className="num">{num(r.valued_amount, 2)}</Table.Td>
                      <Table.Td className="num" c={Number(r.pending_amount) > 0 ? 'orange' : undefined}>{Number(r.pending_amount) ? num(r.pending_amount, 2) : ''}</Table.Td>
                    </Table.Tr>
                  ))}
                </Table.Tbody>
                <Table.Tfoot><Table.Tr>
                  <Table.Th colSpan={6}>Total</Table.Th><Table.Th className="num">{num(s.contract, 2)}</Table.Th>
                  <Table.Th className="num">{num(s.valued, 2)}</Table.Th><Table.Th className="num">{num(s.unexecuted, 2)}</Table.Th>
                </Table.Tr></Table.Tfoot>
              </Table>
            </Table.ScrollContainer>
            <Text size="xs" c="dimmed" mt="xs">Contratado = original ± actas aprobadas. Valuado = valuaciones aprobadas. Montos en {cur}, sin IVA.</Text>
          </Paper>
        </Grid.Col>

        <Grid.Col span={{ base: 12, xl: 4 }}>
          <Paper withBorder radius="md" p="sm" mb="md">
            <Title order={5} mb="xs">Liquidación ({cur}, sin IVA)</Title>
            <Stack gap={4}>
              <Row label="Contrato original" value={num(s.original, 2)} />
              <Row label="Aumentos" value={num(s.increases, 2)} />
              <Row label="Disminuciones" value={num(s.decreases, 2)} />
              <Row label="Obras extras" value={num(s.extras, 2)} />
              <Row label="Contrato modificado" value={num(s.contract, 2)} bold />
              <Divider my={4} />
              <Row label={`Valuado (${num(s.executionPct, 2)} %)`} value={num(s.valued, 2)} />
              <Row label="Obra no ejecutada" value={num(s.unexecuted, 2)} />
              <Row label="Reconsideraciones aprobadas" value={num(s.escalations, 2)} />
              <Row label="Total reconocido" value={num(s.recognized, 2)} bold />
              <Divider my={4} />
              <Row label="Anticipo recibido" value={num(s.advanceReceived, 2)} />
              <Row label="Anticipo amortizado" value={num(s.advanceAmortized, 2)} />
              <Row label="Anticipo por amortizar" value={num(s.advancePending, 2)} />
              {s.retentions.map((r) => <Row key={r.name} label={`${r.name} (acumulada)`} value={num(r.amount, 2)} />)}
              <Divider my={4} />
              <Row label="Saldo de la liquidación" value={signed(s.balance)} bold />
            </Stack>
            <Text size="xs" c="dimmed" mt="xs">
              {balance > 0 ? 'A favor del contratista.' : balance < 0 ? 'A favor del propietario.' : 'Sin saldo.'} Saldo = reconsideraciones aprobadas − anticipo por amortizar.
              {d.equivalent && ` Equivale a ${num(d.equivalent.balance, 2)} ${d.equivalent.currency === 'VES' ? 'Bs.' : 'US$'} con la tasa de ${num(d.equivalent.rate, 4)} del ${date(d.equivalent.date)}${d.equivalent.estimated ? ' (estimado)' : ''}.`}
            </Text>
          </Paper>
          <Paper withBorder radius="md" p="sm">
            <Title order={5} mb="xs">Documentos aprobados</Title>
            <Stack gap={4}>
              {d.valuationsList.map((v) => <Row key={v.id} label={`${v.name}${v.is_final ? ' (final)' : ''} · ${date(v.period_end)}`} value={num(v.gross, 2)} />)}
              {d.escalationsList.map((e) => <Row key={e.id} label={`${e.name} · ${ESC_METHODS[e.method].short}`} value={signed(e.variation)} />)}
              {d.valuationsList.length === 0 && <Text size="sm" c="dimmed">Sin valuaciones aprobadas.</Text>}
            </Stack>
          </Paper>
        </Grid.Col>
      </Grid>

      <DataModal opened={modal === 'data'} d={d} projectId={id} onClose={() => setModal(null)} onDone={refresh} />
      <ReturnModal opened={modal === 'return'} needReason={!!me && me !== c?.submitted_by} onClose={() => setModal(null)}
        onConfirm={(reason) => run('return', () => post(`/closings/${id}/return`, { reason }), 'Devuelto a borrador.').then(() => setModal(null))} />
      <Modal opened={modal === 'delete'} onClose={() => setModal(null)} title="Eliminar el cierre">
        <Text size="sm">Se borran las fechas y observaciones del cierre. Las valuaciones y demás documentos no cambian.</Text>
        <Group justify="flex-end" mt="md"><Button variant="default" onClick={() => setModal(null)}>Cancelar</Button>
          <Button color="red" loading={busy === 'delete'} onClick={() => run('delete', () => del(`/closings/${id}`).then(() => null), 'Cierre eliminado.').then(() => setModal(null))}>Eliminar</Button></Group>
      </Modal>
    </>
  );
}

function Row({ label, value, bold }: { label: string; value: string; bold?: boolean }) {
  return <Group justify="space-between" gap="xs" wrap="nowrap"><Text size="sm" fw={bold ? 700 : 400}>{label}</Text><Text size="sm" fw={bold ? 700 : 400}>{value}</Text></Group>;
}

function DataModal({ opened, d, projectId, onClose, onDone }: { opened: boolean; d: ClosingDetail; projectId: string; onClose: () => void; onDone: () => Promise<unknown> }) {
  const c = d.closing;
  const [f, setF] = useState({ closing_date: '', completion_date: '', acceptance_date: '', observations: '', notes: '' });
  const [loaded, setLoaded] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  if (opened && !loaded) {
    setLoaded(true);
    setF({ closing_date: c?.closing_date ?? today(), completion_date: c?.completion_date ?? today(), acceptance_date: c?.acceptance_date ?? '',
      observations: c?.observations ?? '', notes: c?.notes ?? '' });
    setError(null);
  }
  if (!opened && loaded) setLoaded(false);
  const save = async () => {
    setBusy(true);
    setError(null);
    try {
      const body = { ...f, acceptance_date: f.acceptance_date || null, observations: f.observations.trim() || null, notes: f.notes.trim() || null };
      await (c ? put(`/closings/${projectId}`, body) : post(`/closings/${projectId}`, body));
      await onDone();
      notifyOk(c ? 'Cierre actualizado.' : 'Cierre iniciado.');
      onClose();
    } catch (e) { setError(e instanceof ApiError ? e.message : 'No se pudo guardar.'); } finally { setBusy(false); }
  };
  return (
    <Modal opened={opened} onClose={onClose} size="lg" title={c ? 'Datos del cierre' : 'Iniciar el cierre de la obra'}>
      <Stack>
        <Group grow align="flex-start">
          <TextInput type="date" label="Terminación de la obra" required value={f.completion_date} onChange={(e) => setF({ ...f, completion_date: e.currentTarget.value })} />
          <TextInput type="date" label="Recepción provisional" value={f.acceptance_date} onChange={(e) => setF({ ...f, acceptance_date: e.currentTarget.value })} />
          <TextInput type="date" label="Fecha del acta" required value={f.closing_date} onChange={(e) => setF({ ...f, closing_date: e.currentTarget.value })} />
        </Group>
        <Textarea label="Observaciones del acta" description="Pendientes, garantías, condiciones de la recepción…" autosize minRows={3} maxLength={4000}
          value={f.observations} onChange={(e) => setF({ ...f, observations: e.currentTarget.value })} />
        <Textarea label="Notas internas" autosize minRows={2} maxLength={2000} value={f.notes} onChange={(e) => setF({ ...f, notes: e.currentTarget.value })} />
        {!c && <Text size="xs" c="dimmed">Para enviarlo a aprobación no puede haber valuaciones, actas ni reconsideraciones abiertas.</Text>}
        {error && <Alert color="red">{error}</Alert>}
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button>
          <Button loading={busy} disabled={!f.completion_date || !f.closing_date} onClick={save}>{c ? 'Guardar' : 'Iniciar cierre'}</Button></Group>
      </Stack>
    </Modal>
  );
}
