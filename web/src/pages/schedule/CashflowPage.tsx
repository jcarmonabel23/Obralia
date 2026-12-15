import { useState } from 'react';
import { useParams } from 'react-router-dom';
import { Alert, Button, Group, Loader, Menu, Paper, SegmentedControl, SimpleGrid, Table, Text, Title } from '@mantine/core';
import { IconChevronDown, IconDownload } from '@tabler/icons-react';
import { download, notifyError } from '@/api/client';
import type { PeriodUnit } from '@/api/types';
import { ColumnChart, LineChart, type LineSeries } from '@/components/charts/Charts';
import { money, num, SYMBOL } from '@/lib/format';
import { periodLabel, useCashflow } from '@/lib/schedule';
import { useCan } from '@/store/session';
import { ScheduleHeader } from './ScheduleShell';

const compact = (v: number) => (v >= 1e9 ? `${num(v / 1e9, 1)} mil M` : v >= 1e6 ? `${num(v / 1e6, 1)} M` : v >= 1e4 ? `${num(v / 1e3, 0)} mil` : num(v, 0));

/** Desembolsos programados por período y curva S, frente a la línea base activa. */
export function CashflowPage() {
  const id = useParams().id!;
  const can = useCan();
  const [unit, setUnit] = useState<PeriodUnit>('MONTH');
  const [view, setView] = useState('periods');
  const [busy, setBusy] = useState(false);
  const q = useCashflow(id, unit);

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Obra no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: c } = q.data;
  const cur = p.currency_code;
  const b = c.baseline;
  const points = c.periods.map((x) => ({ label: periodLabel(x.key, unit), long: periodLabel(x.key, unit, true) }));
  const series: LineSeries[] = [{ name: 'Programado', values: c.periods.map((x) => Number(x.cumulativePct)), color: 'var(--viz-2)' }];
  if (b) series.push({ name: `Línea base: ${b.name}`, values: c.periods.map((x) => Number(x.baseCumulativePct)), color: 'var(--viz-1)' });
  const a = c.actual;
  if (a) series.push({ name: 'Valuado (real)', values: c.periods.map((x) => (x.actualCumulativePct === undefined ? null : Number(x.actualCumulativePct))), color: 'var(--viz-3)' });
  const save = async (format: string) => {
    setBusy(true);
    try { await download(`/schedule/${id}/cashflow/export`, { format, unit }); } catch (e) { notifyError(e, 'No se pudo descargar'); } finally { setBusy(false); }
  };

  return (
    <>
      <ScheduleHeader project={p} summary={c.summary} current="SCH_CASHFLOW" actions={can('SCH_CASHFLOW', 'download') && (
        <Menu position="bottom-end">
          <Menu.Target><Button variant="default" leftSection={<IconDownload size={16} />} rightSection={<IconChevronDown size={14} />} loading={busy}>Descargar</Button></Menu.Target>
          <Menu.Dropdown><Menu.Item onClick={() => save('pdf')}>PDF</Menu.Item><Menu.Item onClick={() => save('xlsx')}>Excel (por partida)</Menu.Item></Menu.Dropdown>
        </Menu>
      )} />
      {c.summary.tasks === 0 ? <Paper withBorder p="xl" radius="md"><Text c="dimmed" ta="center">El presupuesto no tiene partidas.</Text></Paper> : (
        <>
          <Group mb="sm">
            <SegmentedControl size="xs" value={unit} onChange={(v) => setUnit(v as PeriodUnit)} data={[{ value: 'MONTH', label: 'Por mes' }, { value: 'WEEK', label: 'Por semana' }]} />
            <Text size="sm" c="dimmed">Total sin IVA: <b>{money(c.total, cur)}</b>{b && b.currency !== cur ? ` · la línea base está en ${SYMBOL[b.currency]}` : ''}</Text>
          </Group>
          <SimpleGrid cols={{ base: 1, lg: 2 }} mb="md">
            <Paper withBorder radius="md" p="md">
              <Title order={5} mb={4}>Curva S: avance financiero acumulado</Title>
              <LineChart points={points} series={series} fmt={(v) => `${num(v, v % 1 ? 1 : 0)} %`} max={100} />
            </Paper>
            <Paper withBorder radius="md" p="md">
              <Title order={5} mb={4}>Desembolso por {unit === 'MONTH' ? 'mes' : 'semana'} ({SYMBOL[cur]})</Title>
              <ColumnChart points={points} values={c.periods.map((x) => Number(x.amount))} name="Desembolso" color="var(--viz-2)" height={260}
                fmt={(v) => money(v, cur)} axisFmt={compact} detail={(i) => [['% del total', `${num(c.periods[i].pct, 2)} %`], ['Acumulado', money(c.periods[i].cumulative, cur)]]} />
            </Paper>
          </SimpleGrid>

          <SegmentedControl size="xs" mb="xs" value={view} onChange={setView} data={[{ value: 'periods', label: 'Por período' }, { value: 'items', label: 'Por partida' }]} />
          <Paper withBorder radius="md">
            {view === 'periods' ? (
              <Table.ScrollContainer minWidth={640}>
                <Table striped fz="sm">
                  <Table.Thead><Table.Tr>
                    <Table.Th>{unit === 'MONTH' ? 'Mes' : 'Semana'}</Table.Th><Table.Th className="num">Desembolso</Table.Th><Table.Th className="num">%</Table.Th>
                    <Table.Th className="num">Acumulado</Table.Th><Table.Th className="num">% acumulado</Table.Th>
                    {b && <><Table.Th className="num">% línea base</Table.Th><Table.Th className="num">Diferencia</Table.Th></>}
                    {a && <><Table.Th className="num">Valuado acumulado</Table.Th><Table.Th className="num">% valuado</Table.Th></>}
                  </Table.Tr></Table.Thead>
                  <Table.Tbody>
                    {c.periods.map((x, i) => {
                      const diff = b ? Number(x.cumulativePct) - Number(x.baseCumulativePct) : 0;
                      return (
                        <Table.Tr key={x.key}>
                          <Table.Td>{points[i].long}</Table.Td><Table.Td className="num">{num(x.amount, 2)}</Table.Td><Table.Td className="num">{num(x.pct, 2)}</Table.Td>
                          <Table.Td className="num">{num(x.cumulative, 2)}</Table.Td><Table.Td className="num">{num(x.cumulativePct, 2)} %</Table.Td>
                          {b && <><Table.Td className="num">{num(x.baseCumulativePct, 2)} %</Table.Td><Table.Td className="num">{diff > 0 ? '+' : ''}{num(diff, 2)}</Table.Td></>}
                          {a && <><Table.Td className="num">{x.actualCumulative !== undefined ? num(x.actualCumulative, 2) : ''}</Table.Td>
                            <Table.Td className="num">{x.actualCumulativePct !== undefined ? `${num(x.actualCumulativePct, 2)} %` : ''}</Table.Td></>}
                        </Table.Tr>
                      );
                    })}
                  </Table.Tbody>
                </Table>
              </Table.ScrollContainer>
            ) : (
              <Table.ScrollContainer minWidth={400 + c.periods.length * 110}>
                <Table fz="xs" striped>
                  <Table.Thead><Table.Tr>
                    <Table.Th w={50}>Nº</Table.Th><Table.Th miw={240}>Partida</Table.Th><Table.Th className="num">Total</Table.Th>
                    {points.map((pt) => <Table.Th key={pt.long} className="num">{pt.label}</Table.Th>)}
                  </Table.Tr></Table.Thead>
                  <Table.Tbody>
                    {c.rows.map((r) => (
                      <Table.Tr key={r.id} fw={r.row_type === 'CHAPTER' ? 600 : undefined}>
                        <Table.Td className="mono">{r.number}</Table.Td><Table.Td>{r.description.slice(0, 90)}</Table.Td><Table.Td className="num">{num(r.total, 2)}</Table.Td>
                        {c.periods.map((x) => <Table.Td key={x.key} className="num">{r.amounts[x.key] ? num(r.amounts[x.key], 2) : ''}</Table.Td>)}
                      </Table.Tr>
                    ))}
                  </Table.Tbody>
                </Table>
              </Table.ScrollContainer>
            )}
          </Paper>
          <Text size="xs" c="dimmed" mt="xs">Montos sin IVA en {SYMBOL[cur]}, repartidos por igual entre los días laborables de cada partida.{a ? ` Valuado (real): lo aprobado en valuaciones, ${num(a.pct, 2)} % del contrato, en el período donde termina cada una.` : ' El avance real aparece al aprobar valuaciones.'}</Text>
        </>
      )}
    </>
  );
}
