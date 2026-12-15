import { useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { Alert, Badge, Button, Group, Loader, Modal, Paper, SimpleGrid, Stack, Table, Text, Textarea, TextInput } from '@mantine/core';
import { IconInfoCircle, IconPlus } from '@tabler/icons-react';
import { ApiError, notifyOk, post } from '@/api/client';
import { date, money, num, today } from '@/lib/format';
import { useChangeOrders, useRefreshValuations, VAL_STATUS } from '@/lib/valuations';
import { useCan } from '@/store/session';
import { Stat, ValHeader } from './ValShell';

/** Actas de modificación de una obra y cómo queda su contrato. */
export function ChangeOrdersPage() {
  const { id = '' } = useParams();
  const nav = useNavigate();
  const can = useCan();
  const q = useChangeOrders(id);
  const [creating, setCreating] = useState(false);

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Obra no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: d } = q.data;
  const cur = p.currency_code;
  const c = d.contract;
  const open = d.orders.find((o) => o.status !== 'APPROVED');
  const signed = (v: string) => `${Number(v) > 0 ? '+' : ''}${num(v, 2)}`;

  return (
    <>
      <ValHeader project={p} current="VAL_CHANGES" actions={can('VAL_CHANGES', 'add_new') && (
        <Button leftSection={<IconPlus size={16} />} disabled={!d.canCreate} onClick={() => setCreating(true)}>Nueva acta</Button>
      )} />
      {!p.is_protected && (
        <Alert color="orange" icon={<IconInfoCircle size={16} />} mb="sm">
          El presupuesto no está protegido. Protéjalo para tramitar modificaciones: el presupuesto protegido es el contrato original.
        </Alert>
      )}
      {open && can('VAL_CHANGES', 'add_new') && (
        <Text size="sm" c="dimmed" mb="xs">El {open.name} {open.status === 'DRAFT' ? 'está en borrador' : 'espera aprobación'}: hasta aprobarla no se crea otra.</Text>
      )}

      <Paper withBorder radius="md" p="sm" mb="md">
        <SimpleGrid cols={{ base: 2, sm: 3, lg: 6 }}>
          <Stat label="Contrato original" value={money(c.original, cur)} />
          <Stat label="Aumentos" value={money(c.increases, cur)} />
          <Stat label="Disminuciones" value={money(c.decreases, cur)} />
          <Stat label="Obras extras" value={money(c.extras, cur)} />
          <Stat label="Contrato modificado" value={money(c.subtotal, cur)} hint={`Con IVA: ${money(c.total, cur)}`} />
          <Stat label="Variación" value={`${signed(c.variationPct)} %`} hint={`${signed(c.changes)} en ${c.orders} acta(s) aprobada(s)`} />
        </SimpleGrid>
      </Paper>

      <Paper withBorder radius="md">
        {d.orders.length === 0 ? (
          <Text c="dimmed" ta="center" p="xl">Aún no hay actas de modificación.</Text>
        ) : (
          <Table.ScrollContainer minWidth={820}>
            <Table striped highlightOnHover fz="sm">
              <Table.Thead><Table.Tr>
                <Table.Th>Acta</Table.Th><Table.Th>Fecha</Table.Th><Table.Th>Estado</Table.Th><Table.Th className="num">Aumentos</Table.Th>
                <Table.Th className="num">Disminuciones</Table.Th><Table.Th className="num">Obras extras</Table.Th><Table.Th className="num">Variación</Table.Th>
              </Table.Tr></Table.Thead>
              <Table.Tbody>
                {d.orders.map((o) => (
                  <Table.Tr key={o.id} style={{ cursor: 'pointer' }} onClick={() => nav(`/valuaciones/modificaciones/${id}/${o.id}`)}>
                    <Table.Td><Text size="sm" fw={500}>{o.name}</Text><Text size="xs" c="dimmed" lineClamp={1}>{o.title}</Text></Table.Td>
                    <Table.Td>{date(o.order_date)}</Table.Td>
                    <Table.Td><Badge color={VAL_STATUS[o.status].color}>{VAL_STATUS[o.status].label}</Badge></Table.Td>
                    <Table.Td className="num">{num(o.increases, 2)}</Table.Td>
                    <Table.Td className="num">{num(o.decreases, 2)}</Table.Td>
                    <Table.Td className="num">{num(o.extras, 2)}</Table.Td>
                    <Table.Td className="num" fw={600}>{signed(o.net)}</Table.Td>
                  </Table.Tr>
                ))}
              </Table.Tbody>
            </Table>
          </Table.ScrollContainer>
        )}
      </Paper>
      <Text size="xs" c="dimmed" mt="xs">
        Montos en {cur === 'USD' ? 'US$' : 'Bs.'}, sin IVA. El presupuesto protegido no cambia: valuaciones y mediciones usan el contrato modificado por las actas aprobadas.
      </Text>
      <CreateModal opened={creating} projectId={id} onClose={() => setCreating(false)} onCreated={(cid) => nav(`/valuaciones/modificaciones/${id}/${cid}`)} />
    </>
  );
}

function CreateModal({ opened, projectId, onClose, onCreated }: { opened: boolean; projectId: string; onClose: () => void; onCreated: (id: string) => void }) {
  const refresh = useRefreshValuations(projectId);
  const [title, setTitle] = useState('');
  const [day, setDay] = useState(today());
  const [reason, setReason] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const save = async () => {
    setBusy(true);
    setError(null);
    try {
      const r = await post<{ data: { id: string; number: number } }>(`/change-orders/${projectId}`, { title: title.trim(), order_date: day, reason: reason.trim() || null });
      await refresh();
      notifyOk(`Acta Nº ${r.data.number} creada.`);
      setTitle('');
      setReason('');
      onClose();
      onCreated(r.data.id);
    } catch (e) { setError(e instanceof ApiError ? e.message : 'No se pudo crear.'); } finally { setBusy(false); }
  };
  return (
    <Modal opened={opened} onClose={onClose} title="Nueva acta de modificación" size="lg">
      <Stack>
        <Group grow align="flex-start">
          <TextInput label="Título" required maxLength={200} placeholder="Ej.: Ajustes de fundaciones" value={title} onChange={(e) => setTitle(e.currentTarget.value)} />
          <TextInput type="date" label="Fecha" required value={day} onChange={(e) => setDay(e.currentTarget.value)} maw={180} />
        </Group>
        <Textarea label="Justificación" description="Por qué se modifica la obra (instrucción, cambio de proyecto…)" autosize minRows={3} maxLength={4000}
          value={reason} onChange={(e) => setReason(e.currentTarget.value)} />
        <Text size="xs" c="dimmed">Después se cargan los aumentos y disminuciones de las partidas y las obras extras.</Text>
        {error && <Alert color="red">{error}</Alert>}
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button loading={busy} disabled={!title.trim() || !day} onClick={save}>Crear</Button></Group>
      </Stack>
    </Modal>
  );
}
