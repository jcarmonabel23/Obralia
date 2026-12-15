import { useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { Alert, Badge, Button, Checkbox, Group, Loader, Modal, Paper, Progress, SimpleGrid, Stack, Table, Text, TextInput } from '@mantine/core';
import { IconInfoCircle, IconPlus } from '@tabler/icons-react';
import { ApiError, notifyOk, post } from '@/api/client';
import { date, money, num } from '@/lib/format';
import { useRefreshValuations, useValuations, VAL_STATUS } from '@/lib/valuations';
import { useCan } from '@/store/session';
import { Stat, ValHeader } from './ValShell';

/** Valuaciones de una obra: avance acumulado, anticipo y la lista de valuaciones. */
export function ValuationsPage() {
  const { id = '' } = useParams();
  const nav = useNavigate();
  const can = useCan();
  const q = useValuations(id);
  const [creating, setCreating] = useState(false);

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Obra no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: d } = q.data;
  const cur = p.currency_code;
  const open = d.valuations.find((v) => v.status !== 'APPROVED');
  const final = d.valuations.some((v) => v.is_final);

  return (
    <>
      <ValHeader project={p} current="VAL_VALUATIONS" actions={can('VAL_VALUATIONS', 'add_new') && (
        <Button leftSection={<IconPlus size={16} />} disabled={!d.canCreate} onClick={() => setCreating(true)}>Nueva valuación</Button>
      )} />
      {!p.is_protected && (
        <Alert color="orange" icon={<IconInfoCircle size={16} />} mb="sm">
          El presupuesto no está protegido. Protéjalo (en el presupuesto, quien tenga «Configurar») para poder valuar: los precios de la valuación son los del presupuesto.
        </Alert>
      )}
      {open && can('VAL_VALUATIONS', 'add_new') && (
        <Text size="sm" c="dimmed" mb="xs">La {open.title} {open.status === 'DRAFT' ? 'está en borrador' : 'espera aprobación'}: hasta aprobarla no se crea otra.</Text>
      )}
      {final && <Text size="sm" c="dimmed" mb="xs">La obra ya tiene su valuación final.</Text>}

      <Paper withBorder radius="md" p="sm" mb="md">
        <SimpleGrid cols={{ base: 2, sm: 4 }}>
          <Stat label="Contrato sin IVA" value={money(d.contract.subtotal, cur)}
            hint={Number(d.contract.changes) ? `Original ${money(d.contract.original, cur)} · modificaciones ${money(d.contract.changes, cur)}` : `Con IVA: ${money(d.contract.total, cur)}`} />
          <Stat label="Valuado (aprobado)" value={money(d.contract.valued, cur)} hint={`${num(d.contract.valuedPct, 2)} % del contrato`} />
          <Stat label="Por valuar" value={money(d.contract.remaining, cur)} />
          <Stat label={`Anticipo (${num(d.advance.pct, 2)} %)`} value={`${money(d.advance.balance, cur)} por amortizar`}
            hint={`Recibido ${money(d.advance.received, cur)} · amortizado ${money(d.advance.amortized, cur)}`} />
        </SimpleGrid>
        <Progress mt="sm" value={Math.min(100, Number(d.contract.valuedPct))} size="sm" aria-label="Avance financiero aprobado" />
      </Paper>

      <Paper withBorder radius="md">
        {d.valuations.length === 0 ? (
          <Text c="dimmed" ta="center" p="xl">Aún no hay valuaciones.</Text>
        ) : (
          <Table.ScrollContainer minWidth={760}>
            <Table striped highlightOnHover fz="sm">
              <Table.Thead><Table.Tr>
                <Table.Th>Valuación</Table.Th><Table.Th>Período</Table.Th><Table.Th>Fecha</Table.Th><Table.Th>Estado</Table.Th>
                <Table.Th className="num">Monto valuado</Table.Th><Table.Th className="num">Amortización</Table.Th><Table.Th className="num">A pagar</Table.Th>
              </Table.Tr></Table.Thead>
              <Table.Tbody>
                {d.valuations.map((v) => (
                  <Table.Tr key={v.id} style={{ cursor: 'pointer' }} onClick={() => nav(`/valuaciones/listado/${id}/${v.id}`)}>
                    <Table.Td><Text size="sm" fw={500}>{v.title}</Text>{v.is_final && <Badge size="xs" variant="outline">Final</Badge>}</Table.Td>
                    <Table.Td>{date(v.period_start)} – {date(v.period_end)}</Table.Td>
                    <Table.Td>{date(v.valuation_date)}</Table.Td>
                    <Table.Td><Badge color={VAL_STATUS[v.status].color}>{VAL_STATUS[v.status].label}</Badge></Table.Td>
                    <Table.Td className="num">{num(v.gross, 2)}</Table.Td>
                    <Table.Td className="num">{num(v.amortization, 2)}</Table.Td>
                    <Table.Td className="num" fw={600}>{num(v.payable, 2)}</Table.Td>
                  </Table.Tr>
                ))}
              </Table.Tbody>
            </Table>
          </Table.ScrollContainer>
        )}
      </Paper>
      <Text size="xs" c="dimmed" mt="xs">Montos en {cur === 'USD' ? 'US$' : 'Bs.'}. «A pagar» = neto + IVA − retenciones.</Text>
      <CreateModal opened={creating} projectId={id} onClose={() => setCreating(false)} onCreated={(vid) => nav(`/valuaciones/listado/${id}/${vid}`)} />
    </>
  );
}

function CreateModal({ opened, projectId, onClose, onCreated }: { opened: boolean; projectId: string; onClose: () => void; onCreated: (id: string) => void }) {
  const refresh = useRefreshValuations(projectId);
  const [start, setStart] = useState('');
  const [end, setEnd] = useState('');
  const [label, setLabel] = useState('');
  const [final, setFinal] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const save = async () => {
    setBusy(true);
    setError(null);
    try {
      const r = await post<{ data: { id: string; number: number } }>(`/valuations/${projectId}`, {
        period_start: start || null, period_end: end || null, label: label.trim() || null, is_final: final,
      });
      await refresh();
      notifyOk(`Valuación Nº ${r.data.number} creada.`);
      onClose();
      onCreated(r.data.id);
    } catch (e) { setError(e instanceof ApiError ? e.message : 'No se pudo crear.'); } finally { setBusy(false); }
  };
  return (
    <Modal opened={opened} onClose={onClose} title="Nueva valuación">
      <Stack>
        <Group grow>
          <TextInput type="date" label="Desde" description="Vacío: el día siguiente a la anterior" value={start} onChange={(e) => setStart(e.currentTarget.value)} />
          <TextInput type="date" label="Hasta" description="Vacío: hoy" value={end} onChange={(e) => setEnd(e.currentTarget.value)} />
        </Group>
        <TextInput label="Texto alterno (opcional)" description="Se imprime en lugar del número, p. ej. «Val. Última»" maxLength={40} value={label} onChange={(e) => setLabel(e.currentTarget.value)} />
        <Checkbox label="Valuación final: amortiza todo el saldo del anticipo" checked={final} onChange={(e) => setFinal(e.currentTarget.checked)} />
        <Text size="xs" c="dimmed">Se copian las retenciones de la obra y el % de anticipo. Las cantidades se cargan después, a mano o desde las mediciones aprobadas.</Text>
        {error && <Alert color="red">{error}</Alert>}
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button loading={busy} onClick={save}>Crear</Button></Group>
      </Stack>
    </Modal>
  );
}
