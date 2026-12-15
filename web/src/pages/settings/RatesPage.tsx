import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ActionIcon, Badge, Button, Card, Group, Modal, NumberInput, SegmentedControl, Select, SimpleGrid, Stack, Tabs, Text, TextInput, Tooltip } from '@mantine/core';
import { IconCheck, IconCloudDownload, IconPlus, IconX } from '@tabler/icons-react';
import { ApiError, get, notifyError, notifyOk, post } from '@/api/client';
import type { Page, RateType } from '@/api/types';
import { DataTable } from '@/components/DataTable';
import { PageHeader } from '@/components/PageHeader';
import { date, dateTime, num, RATE_LABEL, useLatestRates } from '@/lib/format';
import { useCan, useSession } from '@/store/session';

interface Rate { id: string; date: string; type: RateType; rate: string; source: string; status: 'PENDING' | 'APPROVED' | 'REJECTED'; notes: string | null; createdBy: string | null; createdById: string | null; approvedBy: string | null; approvedAt: string | null; createdAt: string }
const STATUS = { PENDING: ['Pendiente', 'yellow'], APPROVED: ['Aprobada', 'teal'], REJECTED: ['Rechazada', 'gray'] } as const;

export function RatesPage() {
  const can = useCan();
  const me = useSession((s) => s.session?.user.id);
  const qc = useQueryClient();
  const latest = useLatestRates();
  const [type, setType] = useState<string>('');
  const [status, setStatus] = useState<string | null>(null);
  const [page, setPage] = useState(1);
  const [open, setOpen] = useState(false);
  const [fetching, setFetching] = useState(false);
  const params = { type, status, page, perPage: 25 };
  const list = useQuery({ queryKey: ['/settings/rates', params], queryFn: () => get<Page<Rate>>('/settings/rates', params), placeholderData: (p) => p });
  const runs = useQuery({ queryKey: ['rate-runs'], queryFn: () => get<{ data: { id: number; provider: string; ok: boolean; message: string | null; created_at: string }[] }>('/settings/rates/runs'), enabled: can('SET_CURRENCIES', 'view') });
  const refresh = () => { qc.invalidateQueries({ queryKey: ['/settings/rates'] }); qc.invalidateQueries({ queryKey: ['rates'] }); qc.invalidateQueries({ queryKey: ['rate-runs'] }); };

  const fetchNow = async () => {
    setFetching(true);
    try {
      const r = await post<{ saved: { type: RateType; rate: string; date: string }[]; errors: string[] }>('/settings/rates/fetch');
      r.saved.forEach((s) => notifyOk(`${RATE_LABEL[s.type]} ${date(s.date)}: Bs. ${num(s.rate, 4)}`));
      r.errors.forEach((e) => notifyError(new ApiError(502, 'FETCH', e), 'Fuente no disponible'));
      if (!r.saved.length && !r.errors.length) notifyOk('Sin cambios: las tasas ya estaban registradas.');
      refresh();
    } catch (e) { notifyError(e); } finally { setFetching(false); }
  };
  const act = async (r: Rate, action: 'approve' | 'reject') => {
    try { await post(`/settings/rates/${r.id}/${action}`); notifyOk(action === 'approve' ? 'Tasa aprobada.' : 'Tasa rechazada.'); refresh(); } catch (e) { notifyError(e); }
  };

  return (
    <Stack>
      <PageHeader title="Monedas y tasas de cambio" subtitle="Bolívares por 1 US$. Las tasas son comunes a todas las empresas; las automáticas vienen del BCV y DolarApi (paralela), las manuales requieren aprobación de otro usuario."
        actions={<>
          {can('SET_CURRENCIES', 'configure') && <Button variant="light" leftSection={<IconCloudDownload size={16} />} loading={fetching} onClick={fetchNow}>Consultar ahora</Button>}
          {can('SET_CURRENCIES', 'add_new') && <Button leftSection={<IconPlus size={16} />} onClick={() => setOpen(true)}>Tasa manual</Button>}
        </>} />
      <SimpleGrid cols={{ base: 1, sm: 2 }}>
        {(['BCV', 'PARALLEL'] as const).map((t) => {
          const r = latest.data?.data[t];
          return (
            <Card key={t} withBorder radius="md">
              <Text fw={600}>Vigente {RATE_LABEL[t]}</Text>
              <Text fz={28} fw={700}>{r ? `Bs. ${num(r.rate, 4)}` : '—'}</Text>
              <Text size="sm" c="dimmed">{r ? `Fecha valor ${date(r.date)} · ${r.source}` : 'Sin tasa'}</Text>
            </Card>
          );
        })}
      </SimpleGrid>
      <Tabs defaultValue="rates">
        <Tabs.List><Tabs.Tab value="rates">Histórico</Tabs.Tab><Tabs.Tab value="runs">Consultas automáticas</Tabs.Tab></Tabs.List>
        <Tabs.Panel value="rates" pt="sm">
          <Group mb="sm" gap="sm">
            <SegmentedControl value={type} onChange={(v) => { setType(v); setPage(1); }} data={[{ value: '', label: 'Todas' }, { value: 'BCV', label: 'BCV' }, { value: 'PARALLEL', label: 'Paralela' }]} />
            <Select placeholder="Estado" clearable w={160} value={status} onChange={(v) => { setStatus(v); setPage(1); }} data={[{ value: 'PENDING', label: 'Pendientes' }, { value: 'APPROVED', label: 'Aprobadas' }, { value: 'REJECTED', label: 'Rechazadas' }]} />
          </Group>
          <DataTable<Rate>
            rows={list.data?.data} meta={list.data?.meta} onPage={setPage} loading={list.isLoading}
            columns={[
              { key: 'date', label: 'Fecha valor', width: 110, render: (r) => date(r.date) },
              { key: 'type', label: 'Tipo', width: 90, render: (r) => <Badge color={r.type === 'BCV' ? 'ocre' : 'piedra'}>{RATE_LABEL[r.type]}</Badge> },
              { key: 'rate', label: 'Bs. por US$', numeric: true, render: (r) => num(r.rate, 4) },
              { key: 'source', label: 'Fuente', width: 100 },
              { key: 'status', label: 'Estado', width: 110, render: (r) => <Badge color={STATUS[r.status][1]}>{STATUS[r.status][0]}</Badge> },
              { key: 'createdBy', label: 'Registrada por', visibleFrom: 'md', render: (r) => <Text size="xs">{r.createdBy ?? 'Automática'}{r.notes ? ` · ${r.notes}` : ''}</Text> },
              { key: 'approvedBy', label: 'Aprobada', visibleFrom: 'lg', render: (r) => <Text size="xs">{r.approvedBy ?? ''} {dateTime(r.approvedAt)}</Text> },
              { key: '_a', label: '', width: 80, render: (r) => r.status === 'PENDING' && can('SET_CURRENCIES', 'approve') && (
                <Group gap={4} wrap="nowrap">
                  <Tooltip label={r.createdById === me ? 'Debe aprobarla otro usuario' : 'Aprobar'}><ActionIcon color="teal" variant="light" disabled={r.createdById === me} onClick={() => act(r, 'approve')} aria-label="Aprobar"><IconCheck size={16} /></ActionIcon></Tooltip>
                  <Tooltip label="Rechazar"><ActionIcon color="red" variant="light" onClick={() => act(r, 'reject')} aria-label="Rechazar"><IconX size={16} /></ActionIcon></Tooltip>
                </Group>
              ) },
            ]}
          />
        </Tabs.Panel>
        <Tabs.Panel value="runs" pt="sm">
          <DataTable
            rows={runs.data?.data} loading={runs.isLoading}
            columns={[
              { key: 'created_at', label: 'Fecha', width: 160, render: (r) => dateTime(r.created_at) },
              { key: 'provider', label: 'Fuente', width: 110 },
              { key: 'ok', label: 'Resultado', width: 100, render: (r) => <Badge color={r.ok ? 'teal' : 'red'}>{r.ok ? 'OK' : 'Error'}</Badge> },
              { key: 'message', label: 'Detalle', render: (r) => <Text size="xs">{r.message ?? ''}</Text> },
            ]}
          />
        </Tabs.Panel>
      </Tabs>
      <ManualRate opened={open} onClose={() => setOpen(false)} onDone={refresh} />
    </Stack>
  );
}

function ManualRate({ opened, onClose, onDone }: { opened: boolean; onClose: () => void; onDone: () => void }) {
  const [d, setD] = useState(new Date().toISOString().slice(0, 10));
  const [type, setType] = useState<RateType>('PARALLEL');
  const [rate, setRate] = useState<number | string>('');
  const [notes, setNotes] = useState('');
  const [errors, setErrors] = useState<Record<string, string>>({});
  const save = async () => {
    try {
      await post('/settings/rates', { date: d, type, rate: Number(rate), notes: notes || null });
      notifyOk('Tasa registrada. Queda pendiente de aprobación por otro usuario.');
      setRate(''); setNotes(''); onClose(); onDone();
    } catch (e) { if (e instanceof ApiError) setErrors(e.fieldErrors); notifyError(e); }
  };
  return (
    <Modal opened={opened} onClose={onClose} title="Registrar tasa manual">
      <Stack>
        <TextInput type="date" label="Fecha valor" value={d} onChange={(e) => setD(e.currentTarget.value)} error={errors.date} />
        <SegmentedControl value={type} onChange={(v) => setType(v as RateType)} data={[{ value: 'BCV', label: 'BCV' }, { value: 'PARALLEL', label: 'Paralela' }]} />
        <NumberInput label="Bolívares por 1 US$" value={rate} onChange={setRate} decimalScale={8} decimalSeparator="," thousandSeparator="." min={0} error={errors.rate} />
        <TextInput label="Observación / fuente" value={notes} onChange={(e) => setNotes(e.currentTarget.value)} />
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button onClick={save} disabled={!rate}>Registrar</Button></Group>
      </Stack>
    </Modal>
  );
}
