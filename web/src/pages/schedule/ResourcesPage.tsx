import { useState } from 'react';
import { useParams } from 'react-router-dom';
import { Alert, Button, Group, Loader, Menu, Paper, SegmentedControl, Table, Text, Title } from '@mantine/core';
import { IconChevronDown, IconDownload } from '@tabler/icons-react';
import { download, notifyError } from '@/api/client';
import type { PeriodUnit } from '@/api/types';
import { ColumnChart } from '@/components/charts/Charts';
import { num } from '@/lib/format';
import { periodLabel, useResources } from '@/lib/schedule';
import { useCan } from '@/store/session';
import { ScheduleHeader } from './ScheduleShell';

const TYPES = { LABOR: 'Mano de obra', EQUIPMENT: 'Equipos' } as const;
type ResType = keyof typeof TYPES;

/** Histograma de personal y equipos: cuántos coinciden en obra en cada período. */
export function ResourcesPage() {
  const id = useParams().id!;
  const can = useCan();
  const [unit, setUnit] = useState<PeriodUnit>('WEEK');
  const [type, setType] = useState<ResType>('LABOR');
  const [pick, setPick] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const q = useResources(id, unit);

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Obra no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: r } = q.data;
  const rows = r.rows.filter((x) => x.input_type === type);
  const chosen = rows.find((x) => x.id === pick) ?? null;
  const h = chosen ?? r.totals[type];
  const points = r.periods.map((x) => ({ label: periodLabel(x.key, unit), long: periodLabel(x.key, unit, true) }));
  const save = async (format: string) => {
    setBusy(true);
    try { await download(`/schedule/${id}/resources/export`, { format, unit }); } catch (e) { notifyError(e, 'No se pudo descargar'); } finally { setBusy(false); }
  };

  return (
    <>
      <ScheduleHeader project={p} summary={r.summary} current="SCH_RESOURCES" actions={can('SCH_RESOURCES', 'download') && (
        <Menu position="bottom-end">
          <Menu.Target><Button variant="default" leftSection={<IconDownload size={16} />} rightSection={<IconChevronDown size={14} />} loading={busy}>Descargar</Button></Menu.Target>
          <Menu.Dropdown><Menu.Item onClick={() => save('pdf')}>PDF</Menu.Item><Menu.Item onClick={() => save('xlsx')}>Excel</Menu.Item></Menu.Dropdown>
        </Menu>
      )} />
      {r.summary.tasks === 0 ? <Paper withBorder p="xl" radius="md"><Text c="dimmed" ta="center">El presupuesto no tiene partidas.</Text></Paper> : (
        <>
          <Group mb="sm">
            <SegmentedControl size="xs" value={type} onChange={(v) => { setType(v as ResType); setPick(null); }} data={Object.entries(TYPES).map(([value, label]) => ({ value, label }))} />
            <SegmentedControl size="xs" value={unit} onChange={(v) => setUnit(v as PeriodUnit)} data={[{ value: 'WEEK', label: 'Por semana' }, { value: 'MONTH', label: 'Por mes' }]} />
          </Group>
          <Paper withBorder radius="md" p="md" mb="md">
            <Group justify="space-between" mb={4} wrap="wrap">
              <Title order={5}>{chosen ? `${chosen.code} · ${chosen.description}` : `${TYPES[type]}: total en obra`}</Title>
              <Group gap="lg">
                <Text size="sm" c="dimmed">Máximo simultáneo: <b>{num(h.peak, 1)}</b></Text>
                <Text size="sm" c="dimmed">{type === 'LABOR' ? 'Días-hombre' : 'Días-equipo'}: <b>{num(h.days, 1)}</b></Text>
                {chosen && <Button size="xs" variant="subtle" onClick={() => setPick(null)}>Ver el total</Button>}
              </Group>
            </Group>
            {h.days === 0 ? <Text c="dimmed" ta="center" p="lg">La obra no usa {TYPES[type].toLowerCase()}.</Text> : (
              <ColumnChart points={points} values={h.values.map((v) => v.peak)} name="Máximo simultáneo" height={240} fmt={(v) => num(v, 1)}
                detail={(i) => [[type === 'LABOR' ? 'Días-hombre' : 'Días-equipo', num(h.values[i].days, 1)], ['Días laborables', String(r.periods[i].workDays)]]} />
            )}
          </Paper>
          <Paper withBorder radius="md">
            <Table.ScrollContainer minWidth={560}>
              <Table striped highlightOnHover fz="sm">
                <Table.Thead><Table.Tr><Table.Th w={130}>Código</Table.Th><Table.Th>{TYPES[type]}</Table.Th><Table.Th className="num" w={150}>{type === 'LABOR' ? 'Días-hombre' : 'Días-equipo'}</Table.Th><Table.Th className="num" w={150}>Máximo simultáneo</Table.Th></Table.Tr></Table.Thead>
                <Table.Tbody>
                  {rows.map((x) => (
                    <Table.Tr key={x.id} className="clickable-row" onClick={() => setPick(x.id)} bg={x.id === pick ? 'var(--mantine-color-default-hover)' : undefined}>
                      <Table.Td className="mono">{x.code}</Table.Td><Table.Td>{x.description}</Table.Td><Table.Td className="num">{num(x.days, 2)}</Table.Td><Table.Td className="num">{num(x.peak, 2)}</Table.Td>
                    </Table.Tr>
                  ))}
                </Table.Tbody>
              </Table>
            </Table.ScrollContainer>
            {rows.length === 0 && <Text c="dimmed" ta="center" p="lg">Sin {TYPES[type].toLowerCase()} en los análisis.</Text>}
          </Paper>
          <Text size="xs" c="dimmed" mt="xs">
            Haga clic en un recurso para ver su histograma. Máximo simultáneo: los que coinciden en un mismo día del período. Los días suman lo mismo que la explosión de insumos del presupuesto.
          </Text>
        </>
      )}
    </>
  );
}
