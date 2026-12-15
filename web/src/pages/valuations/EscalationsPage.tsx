import { useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { Alert, Badge, Button, Group, Loader, Modal, Paper, Radio, Select, SimpleGrid, Stack, Table, Text, Textarea, TextInput } from '@mantine/core';
import { IconInfoCircle, IconPlus } from '@tabler/icons-react';
import { ApiError, notifyOk, post } from '@/api/client';
import type { EscalationMethod, EscalationsOverview } from '@/api/types';
import { date, money, num, today } from '@/lib/format';
import { ESC_METHODS, useEscalations, useRefreshValuations, VAL_STATUS } from '@/lib/valuations';
import { useCan } from '@/store/session';
import { Stat, ValHeader } from './ValShell';

const signed = (v: string) => `${Number(v) > 0 ? '+' : ''}${num(v, 2)}`;

/** Reconsideraciones de precios de una obra: una por valuación aprobada y método. */
export function EscalationsPage() {
  const { id = '' } = useParams();
  const nav = useNavigate();
  const can = useCan();
  const q = useEscalations(id);
  const [creating, setCreating] = useState(false);

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Obra no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: d } = q.data;
  const cur = p.currency_code;
  const free = d.valuations.some((v) => d.methods.some((m) => !v.escalations[m]));

  return (
    <>
      <ValHeader project={p} current="ESC_ESCALATIONS" actions={can('ESC_ESCALATIONS', 'add_new') && (
        <Button leftSection={<IconPlus size={16} />} disabled={!free} onClick={() => setCreating(true)}>Nueva reconsideración</Button>
      )} />
      {d.valuations.length === 0 && (
        <Alert color="blue" icon={<IconInfoCircle size={16} />} mb="sm">
          La obra aún no tiene valuaciones aprobadas. Solo se reconsidera el precio de lo ya valuado.
        </Alert>
      )}

      <Paper withBorder radius="md" p="sm" mb="md">
        <SimpleGrid cols={{ base: 2, sm: 4 }}>
          <Stat label="Reconsiderado (aprobado)" value={money(d.totals.approved, cur)} />
          <Stat label="En trámite" value={money(d.totals.pending, cur)} />
          <Stat label="Valuaciones aprobadas" value={d.valuations.length} />
          <Stat label="Métodos disponibles" value={d.methods.map((m) => ESC_METHODS[m].short).join(' · ')}
            hint={cur === 'USD' ? 'El diferencial cambiario aplica a contratos en Bs.' : undefined} />
        </SimpleGrid>
      </Paper>

      <Paper withBorder radius="md">
        {d.escalations.length === 0 ? (
          <Text c="dimmed" ta="center" p="xl">Aún no hay reconsideraciones.</Text>
        ) : (
          <Table.ScrollContainer minWidth={860}>
            <Table striped highlightOnHover fz="sm">
              <Table.Thead><Table.Tr>
                <Table.Th>Reconsideración</Table.Th><Table.Th>Método</Table.Th><Table.Th>Valuación</Table.Th><Table.Th>Fecha</Table.Th><Table.Th>Estado</Table.Th>
                <Table.Th className="num">Valuado</Table.Th><Table.Th className="num">A reconocer</Table.Th>
              </Table.Tr></Table.Thead>
              <Table.Tbody>
                {d.escalations.map((e) => (
                  <Table.Tr key={e.id} style={{ cursor: 'pointer' }} onClick={() => nav(`/reconsideraciones/listado/${id}/${e.id}`)}>
                    <Table.Td fw={500}>{e.name}</Table.Td>
                    <Table.Td>{ESC_METHODS[e.method].label}</Table.Td>
                    <Table.Td>{e.valuation?.name}<Text size="xs" c="dimmed">{date(e.valuation?.period_start)} al {date(e.valuation?.period_end)}</Text></Table.Td>
                    <Table.Td>{date(e.escalation_date)}</Table.Td>
                    <Table.Td><Badge color={VAL_STATUS[e.status].color}>{VAL_STATUS[e.status].label}</Badge></Table.Td>
                    <Table.Td className="num">{num(e.valued, 2)}</Table.Td>
                    <Table.Td className="num" fw={600}>{signed(e.variation)}</Table.Td>
                  </Table.Tr>
                ))}
              </Table.Tbody>
            </Table>
          </Table.ScrollContainer>
        )}
      </Paper>
      <Text size="xs" c="dimmed" mt="xs">
        Montos en {cur === 'USD' ? 'US$' : 'Bs.'}, sin IVA. A lo reconocido se le descuenta la parte cubierta por el anticipo amortizado en cada valuación.
      </Text>
      <CreateModal opened={creating} projectId={id} d={d} onClose={() => setCreating(false)} onCreated={(eid) => nav(`/reconsideraciones/listado/${id}/${eid}`)} />
    </>
  );
}

function CreateModal({ opened, projectId, d, onClose, onCreated }: {
  opened: boolean; projectId: string; d: EscalationsOverview; onClose: () => void; onCreated: (id: string) => void;
}) {
  const refresh = useRefreshValuations(projectId);
  const [vid, setVid] = useState<string | null>(null);
  const [method, setMethod] = useState<EscalationMethod | null>(null);
  const [day, setDay] = useState(today());
  const [notes, setNotes] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const val = d.valuations.find((v) => v.id === vid);
  const save = async () => {
    setBusy(true);
    setError(null);
    try {
      const r = await post<{ data: { id: string; number: number } }>(`/escalations/${projectId}`, { valuation_id: vid, method, escalation_date: day, notes: notes.trim() || null });
      await refresh();
      notifyOk(`Reconsideración Nº ${r.data.number} creada.`);
      setVid(null);
      setMethod(null);
      setNotes('');
      onClose();
      onCreated(r.data.id);
    } catch (e) { setError(e instanceof ApiError ? e.message : 'No se pudo crear.'); } finally { setBusy(false); }
  };
  return (
    <Modal opened={opened} onClose={onClose} title="Nueva reconsideración de precios" size="lg">
      <Stack>
        <Group grow align="flex-start">
          <Select label="Valuación aprobada" required placeholder="Elija la valuación" value={vid} onChange={(v) => { setVid(v); setMethod(null); }}
            data={d.valuations.filter((v) => d.methods.some((m) => !v.escalations[m]))
              .map((v) => ({ value: v.id, label: `${v.name} · ${date(v.period_start)} al ${date(v.period_end)} · ${num(v.gross, 2)}` }))} />
          <TextInput type="date" label="Fecha" required value={day} onChange={(e) => setDay(e.currentTarget.value)} maw={180} />
        </Group>
        <Radio.Group label="Método" required value={method} onChange={(m) => setMethod(m as EscalationMethod)}>
          <Stack gap="xs" mt={6}>
            {d.methods.map((m) => (
              <Radio key={m} value={m} disabled={!val || !!val.escalations[m]} label={ESC_METHODS[m].label}
                description={val?.escalations[m] ? 'Esta valuación ya tiene una reconsideración por este método.' : ESC_METHODS[m].help} />
            ))}
          </Stack>
        </Radio.Group>
        <Textarea label="Notas" autosize minRows={2} maxLength={2000} value={notes} onChange={(e) => setNotes(e.currentTarget.value)} />
        <Text size="xs" c="dimmed">Se calcula al crearla con los datos de la obra; después puede ajustar meses, tasas o precios.</Text>
        {error && <Alert color="red">{error}</Alert>}
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button loading={busy} disabled={!vid || !method || !day} onClick={save}>Crear</Button></Group>
      </Stack>
    </Modal>
  );
}
