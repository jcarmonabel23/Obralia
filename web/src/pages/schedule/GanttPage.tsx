import { useMemo, useState } from 'react';
import { useParams } from 'react-router-dom';
import {
  ActionIcon, Alert, Badge, Button, Checkbox, Group, Loader, Menu, Modal, NumberInput, Paper, Radio, ScrollArea, SegmentedControl, Select, Stack, Switch, Table, Text, TextInput, Tooltip,
} from '@mantine/core';
import { modals } from '@mantine/modals';
import { IconCalendarCog, IconChevronDown, IconDownload, IconLink, IconPlus, IconStack2, IconTrash } from '@tabler/icons-react';
import { ApiError, del, download, notifyError, notifyOk, post, put } from '@/api/client';
import type { Baseline, DepType, Gantt, GanttRow, ScheduleProject } from '@/api/types';
import { date, num } from '@/lib/format';
import { dayNumber, isoFromDay, monthName, predText, useGantt, useRefreshSchedule, WEEKDAYS } from '@/lib/schedule';
import { useCan } from '@/store/session';
import { ScheduleHeader } from './ScheduleShell';

type Zoom = 'DAY' | 'WEEK' | 'MONTH';
const PX: Record<Zoom, number> = { DAY: 26, WEEK: 6, MONTH: 1.6 };
const ROW = 30;
const LEFT = [{ w: 52, label: 'Nº' }, { w: 280, label: 'Partida' }, { w: 52, label: 'Días', num: true }, { w: 84, label: 'Inicio' }, { w: 84, label: 'Fin' }, { w: 52, label: 'Holg.', num: true }, { w: 92, label: 'Predec.' }];
const LEFT_W = LEFT.reduce((a, c) => a + c.w, 0);

/** Programa de obra: Gantt con ruta crítica, precedencias, calendario y líneas base. */
export function GanttPage() {
  const id = useParams().id!;
  const can = useCan();
  const q = useGantt(id);
  const refresh = useRefreshSchedule(id);
  const [zoom, setZoom] = useState<Zoom>('WEEK');
  const [arrows, setArrows] = useState(true);
  const [onlyCritical, setOnlyCritical] = useState(false);
  const [task, setTask] = useState<GanttRow | null>(null);
  const [modal, setModal] = useState<'calendar' | 'sequence' | 'baselines' | null>(null);
  const [busy, setBusy] = useState(false);

  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">Obra no encontrada o fuera de su alcance.</Alert>;
  const { project: p, data: g } = q.data;
  const edit = can('SCH_GANTT', 'edit');
  const save = async (format: string) => {
    setBusy(true);
    try { await download(`/schedule/${id}/gantt/export`, { format }); } catch (e) { notifyError(e, 'No se pudo descargar'); } finally { setBusy(false); }
  };

  return (
    <>
      <ScheduleHeader project={p} summary={g.summary} current="SCH_GANTT" actions={<>
        {edit && <Button variant="default" leftSection={<IconCalendarCog size={16} />} onClick={() => setModal('calendar')}>Calendario</Button>}
        {edit && <Button variant="default" leftSection={<IconLink size={16} />} onClick={() => setModal('sequence')}>Encadenar</Button>}
        <Button variant="default" leftSection={<IconStack2 size={16} />} onClick={() => setModal('baselines')}>Líneas base</Button>
        {can('SCH_GANTT', 'download') && (
          <Menu position="bottom-end">
            <Menu.Target><Button variant="default" leftSection={<IconDownload size={16} />} rightSection={<IconChevronDown size={14} />} loading={busy}>Descargar</Button></Menu.Target>
            <Menu.Dropdown><Menu.Item onClick={() => save('pdf')}>PDF</Menu.Item><Menu.Item onClick={() => save('xlsx')}>Excel</Menu.Item></Menu.Dropdown>
          </Menu>
        )}
      </>} />

      {g.summary.tasks === 0 ? (
        <Paper withBorder p="xl" radius="md"><Text c="dimmed" ta="center">El presupuesto no tiene partidas. Agréguelas en el presupuesto de la obra y aparecerán aquí.</Text></Paper>
      ) : (
        <>
          <Group mb="xs" gap="md">
            <SegmentedControl size="xs" value={zoom} onChange={(v) => setZoom(v as Zoom)} data={[{ value: 'DAY', label: 'Días' }, { value: 'WEEK', label: 'Semanas' }, { value: 'MONTH', label: 'Meses' }]} />
            <Switch size="xs" label="Precedencias" checked={arrows} onChange={(e) => setArrows(e.currentTarget.checked)} />
            <Switch size="xs" label="Solo ruta crítica" checked={onlyCritical} onChange={(e) => setOnlyCritical(e.currentTarget.checked)} />
            <Group gap="sm" ml="auto">
              <Legend color="var(--viz-2)" label="Ruta crítica" /><Legend color="var(--viz-1)" label="Con holgura" />
              {g.summary.baseline && <Legend color="var(--viz-base)" label={`Línea base: ${g.summary.baseline.name}`} thin />}
            </Group>
          </Group>
          {g.summary.dependencies === 0 && (
            <Alert color="blue" variant="light" py="xs" mb="xs">
              Sin precedencias, todas las partidas empiezan el primer día. {edit ? 'Use «Encadenar» para ordenarlas en secuencia o abra cada partida para indicar de cuál depende.' : ''}
            </Alert>
          )}
          <Chart g={g} zoom={zoom} arrows={arrows} onlyCritical={onlyCritical} onOpen={setTask} />
          <Text size="xs" c="dimmed" mt="xs">
            Duración = cantidad ÷ (rendimiento × cuadrillas), en días laborables. FC: fin-comienzo (con % de avance de la predecesora); CC: comienzo-comienzo; +n: días de desfase.
            {edit ? ' Haga clic en una partida para ajustarla.' : ''}
          </Text>
        </>
      )}

      <TaskModal row={task} rows={g.rows} projectId={id} edit={edit} onClose={() => setTask(null)} onDone={refresh} />
      <CalendarModal open={modal === 'calendar'} project={p} g={g} onClose={() => setModal(null)} onDone={refresh} />
      <SequenceModal open={modal === 'sequence'} projectId={id} hasDeps={g.summary.dependencies > 0} onClose={() => setModal(null)} onDone={refresh} />
      <BaselinesModal open={modal === 'baselines'} projectId={id} list={g.baselines} onClose={() => setModal(null)} onDone={refresh} />
    </>
  );
}

function Legend({ color, label, thin }: { color: string; label: string; thin?: boolean }) {
  return <Group gap={6} wrap="nowrap"><div style={{ width: 16, height: thin ? 4 : 10, borderRadius: 3, background: color }} /><Text size="xs">{label}</Text></Group>;
}

// --- Gráfico -------------------------------------------------------------------------------------

function Chart({ g, zoom, arrows, onlyCritical, onOpen }: { g: Gantt; zoom: Zoom; arrows: boolean; onlyCritical: boolean; onOpen: (r: GanttRow) => void }) {
  const s = g.summary;
  const rows = useMemo(() => (onlyCritical ? g.rows.filter((r) => r.row_type === 'ITEM' && r.critical) : g.rows), [g.rows, onlyCritical]);
  const ends = [s.finish, s.deadline, s.baseline?.finish, ...g.rows.map((r) => r.baseline?.finish)].filter(Boolean) as string[];
  const first = dayNumber(s.start);
  // El eje empieza el lunes de la semana de inicio y llega a lo último que haya que mostrar.
  const origin = first - ((new Date(first * 86_400_000).getUTCDay() + 6) % 7);
  const last = Math.max(first, ...ends.map(dayNumber)) + 7;
  const px = zoom === 'DAY' && last - origin > 730 ? PX.WEEK : PX[zoom];
  const width = Math.ceil((last - origin + 1) * px);
  const x = (iso: string) => (dayNumber(iso) - origin) * px;
  const index = new Map(rows.map((r, i) => [r.id, i]));
  const work = new Set(s.workWeek);
  const holidays = new Set(s.holidays);

  // Meses (fila superior) y días o semanas (fila inferior).
  const months: { x: number; w: number; label: string }[] = [];
  const ticks: { x: number; label: string; off?: boolean }[] = [];
  for (let d = origin; d <= last; d++) {
    const dt = new Date(d * 86_400_000);
    const m = dt.getUTCMonth();
    if (!months.length || dt.getUTCDate() === 1) months.push({ x: (d - origin) * px, w: 0, label: `${monthName(m)} ${String(dt.getUTCFullYear()).slice(2)}` });
    months[months.length - 1].w += px;
    const dow = ((dt.getUTCDay() + 6) % 7) + 1;
    if (px >= PX.DAY) ticks.push({ x: (d - origin) * px, label: String(dt.getUTCDate()), off: !work.has(dow) || holidays.has(isoFromDay(d)) });
    else if (px >= PX.WEEK && dow === 1) ticks.push({ x: (d - origin) * px, label: String(dt.getUTCDate()) });
  }

  const tip = (r: GanttRow) => (
    <Stack gap={0}>
      <Text size="xs" fw={600}>{r.number} · {r.description.slice(0, 80)}</Text>
      <Text size="xs">{date(r.start)} – {date(r.finish)} · {r.days} día(s) laborable(s)</Text>
      <Text size="xs">{r.critical ? 'Ruta crítica' : `Holgura: ${r.float} día(s)`} · {num(r.crews, 2)} cuadrilla(s)</Text>
      {r.baseline && <Text size="xs">Línea base: {date(r.baseline.start)} – {date(r.baseline.finish)}{r.baseline.delay ? ` (${r.baseline.delay > 0 ? '+' : ''}${r.baseline.delay} d)` : ''}</Text>}
    </Stack>
  );

  // Precedencias: de la predecesora (su fin, o su inicio en CC) al inicio de la sucesora.
  const links = arrows ? rows.flatMap((r, i) => (r.predecessors ?? []).flatMap((d) => {
    const j = index.get(d.id);
    const from = j === undefined ? null : rows[j];
    if (!from?.start || !r.start) return [];
    const x1 = d.type === 'SS' ? x(from.start) : x(from.finish!) + (from.days ? px : 0);
    const x2 = x(r.start);
    const y1 = j! * ROW + ROW / 2;
    const y2 = i * ROW + ROW / 2;
    const bend = Math.max(x1 + 4, Math.min(x2 - 4, x1 + 8));
    return [{ key: `${d.id}-${r.id}`, d: `M${x1},${y1} H${bend} V${y2} H${x2 - 1}`, critical: !!(r.critical && from.critical) }];
  })) : [];

  return (
    <Paper withBorder radius="md" style={{ overflow: 'hidden' }}>
      <ScrollArea h="min(70vh, 900px)" type="auto">
        <div className="gantt" style={{ width: LEFT_W + width }}>
          <div className="gantt-head">
            <div className="gantt-row" style={{ height: 44 }}>
              <div className="gantt-left" style={{ width: LEFT_W, alignItems: 'flex-end', paddingBottom: 6 }}>
                {LEFT.map((c) => <div key={c.label} style={{ width: c.w, textAlign: c.num ? 'right' : undefined }}>{c.label}</div>)}
              </div>
              <div style={{ position: 'relative', width }}>
                {months.map((m) => (
                  <div key={m.x} style={{ position: 'absolute', left: m.x, width: m.w, top: 2, height: 20, borderLeft: '1px solid var(--viz-grid)', paddingLeft: 4, fontSize: 12, fontWeight: 600, overflow: 'hidden', whiteSpace: 'nowrap' }}>
                    {m.w > 34 ? m.label : ''}
                  </div>
                ))}
                {ticks.map((t) => (
                  <div key={t.x} style={{ position: 'absolute', left: t.x, top: 24, width: px >= PX.DAY ? px : 7 * px, textAlign: px >= PX.DAY ? 'center' : 'left', paddingLeft: px >= PX.DAY ? 0 : 3,
                    fontSize: 11, color: t.off ? 'var(--mantine-color-red-6)' : 'var(--mantine-color-dimmed)', borderLeft: '1px solid var(--viz-grid)' }}>{t.label}</div>
                ))}
              </div>
            </div>
          </div>

          <div style={{ position: 'relative' }}>
            {/* Fines de semana y feriados (solo en la vista por días) y el plazo del contrato. */}
            <div style={{ position: 'absolute', left: LEFT_W, top: 0, width, height: rows.length * ROW, pointerEvents: 'none' }}>
              {ticks.filter((t) => t.off).map((t) => <div key={t.x} style={{ position: 'absolute', left: t.x, width: px, top: 0, bottom: 0, background: 'var(--gantt-weekend)' }} />)}
              {s.deadline && (
                <div style={{ position: 'absolute', left: x(s.deadline) + px, top: 0, bottom: 0, borderLeft: '1.5px dashed var(--mantine-color-dimmed)' }}>
                  <Text size="xs" c="dimmed" style={{ position: 'absolute', top: 2, left: 4, whiteSpace: 'nowrap', background: 'var(--mantine-color-body)', padding: '0 3px' }}>Plazo {date(s.deadline)}</Text>
                </div>
              )}
            </div>
            {rows.map((r) => (
              <div key={r.id} className={`gantt-row${r.row_type === 'CHAPTER' ? ' gantt-chapter' : ''}`} style={{ cursor: r.row_type === 'ITEM' ? 'pointer' : undefined }}
                onClick={() => r.row_type === 'ITEM' && onOpen(r)}>
                <div className="gantt-left" style={{ width: LEFT_W }}>
                  <div style={{ width: LEFT[0].w }} className="mono">{r.number}</div>
                  <div style={{ width: LEFT[1].w }} title={r.description}>{r.description}</div>
                  <div style={{ width: LEFT[2].w }} className="num">{r.row_type === 'ITEM' ? <>{r.days}{r.duration_days !== null ? '*' : ''}</> : ''}</div>
                  <div style={{ width: LEFT[3].w }}>{date(r.start)}</div>
                  <div style={{ width: LEFT[4].w }}>{date(r.finish)}</div>
                  <div style={{ width: LEFT[5].w }} className="num">{r.row_type === 'ITEM' ? (r.critical ? <Text span size="xs" fw={700} c="ocre.7">0 · crít.</Text> : r.float) : ''}</div>
                  <div style={{ width: LEFT[6].w }} className="mono" title={predText(r.predecessors)}>{predText(r.predecessors)}</div>
                </div>
                <div style={{ position: 'relative', width }}>
                  {r.row_type === 'CHAPTER' && r.start && <div className="gantt-sum" style={{ left: x(r.start), width: x(r.finish!) - x(r.start) + px }} />}
                  {r.row_type === 'ITEM' && r.baseline && <div className="gantt-base" style={{ left: x(r.baseline.start), width: Math.max(3, x(r.baseline.finish) - x(r.baseline.start) + px) }} />}
                  {r.row_type === 'ITEM' && r.start && (
                    <Tooltip label={tip(r)} withinPortal multiline w={320} openDelay={120}>
                      {r.days === 0
                        ? <div className="gantt-milestone" style={{ left: x(r.start) - 6 }} />
                        : <div className={`gantt-bar${r.critical ? ' crit' : ''}`} style={{ left: x(r.start), width: Math.max(3, x(r.finish!) - x(r.start) + px) }} />}
                    </Tooltip>
                  )}
                </div>
              </div>
            ))}
            {links.length > 0 && (
              <svg style={{ position: 'absolute', left: LEFT_W, top: 0, pointerEvents: 'none', overflow: 'visible' }} width={width} height={rows.length * ROW} aria-hidden>
                <defs>
                  <marker id="arr" viewBox="0 0 6 6" refX="5" refY="3" markerWidth="6" markerHeight="6" orient="auto"><path d="M0,0 L6,3 L0,6 z" fill="var(--mantine-color-dimmed)" /></marker>
                  <marker id="arr-c" viewBox="0 0 6 6" refX="5" refY="3" markerWidth="6" markerHeight="6" orient="auto"><path d="M0,0 L6,3 L0,6 z" fill="var(--viz-2)" /></marker>
                </defs>
                {links.map((l) => <path key={l.key} d={l.d} fill="none" stroke={l.critical ? 'var(--viz-2)' : 'var(--mantine-color-dimmed)'} strokeWidth={1} opacity={0.8} markerEnd={`url(#${l.critical ? 'arr-c' : 'arr'})`} />)}
              </svg>
            )}
          </div>
        </div>
      </ScrollArea>
    </Paper>
  );
}

// --- Partida -------------------------------------------------------------------------------------

interface PredForm { id: string | null; type: DepType; pct: number; lag: number }

function TaskModal({ row, rows, projectId, edit, onClose, onDone }: { row: GanttRow | null; rows: GanttRow[]; projectId: string; edit: boolean; onClose: () => void; onDone: () => Promise<unknown> }) {
  const [crews, setCrews] = useState<number | string>(1);
  const [fixed, setFixed] = useState<number | string>('');
  const [minStart, setMinStart] = useState('');
  const [preds, setPreds] = useState<PredForm[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [opened, setOpened] = useState<string | null>(null);
  if (row && opened !== row.id) {
    setOpened(row.id);
    setCrews(Number(row.crews));
    setFixed(row.duration_days ?? '');
    setMinStart(row.min_start ?? '');
    setPreds((row.predecessors ?? []).map((d) => ({ id: d.id, type: d.type, pct: Number(d.pct), lag: d.lag })));
    setError(null);
  }
  if (!row && opened) setOpened(null);
  const options = rows.filter((r) => r.row_type === 'ITEM' && r.id !== row?.id).map((r) => ({ value: r.id, label: `${r.number} · ${r.description.slice(0, 90)}` }));
  const auto = row ? Math.ceil(Number(row.quantity) / (Number(row.yield) * (Number(crews) || 1))) : 0;
  const setPred = (i: number, v: Partial<PredForm>) => setPreds((l) => l.map((x, j) => (j === i ? { ...x, ...v } : x)));
  const save = async () => {
    setBusy(true);
    setError(null);
    try {
      await put(`/schedule/${projectId}/tasks/${row!.id}`, {
        crews: Number(crews) || 1, duration_days: fixed === '' ? null : Number(fixed), min_start: minStart || null,
        predecessors: preds.filter((d) => d.id).map((d) => ({ id: d.id, type: d.type, pct: d.type === 'FS' ? d.pct : null, lag: d.lag || 0 })),
      });
      await onDone();
      notifyOk('Programa actualizado.');
      onClose();
    } catch (e) { setError(e instanceof ApiError ? e.message : 'No se pudo guardar.'); } finally { setBusy(false); }
  };

  return (
    <Modal opened={!!row} onClose={onClose} size="xl" title={row ? `Partida ${row.number}` : ''}>
      {row && (
        <Stack>
          <Text size="sm">{row.description}</Text>
          <Group gap="lg">
            <Text size="sm" c="dimmed">Cantidad: <b>{num(row.quantity, 2)} {row.unit_code}</b></Text>
            <Text size="sm" c="dimmed">Rendimiento: <b>{num(row.yield, 2)} por día</b></Text>
            <Text size="sm" c="dimmed">Programada: <b>{date(row.start)} – {date(row.finish)}</b></Text>
          </Group>
          <Group grow align="flex-start">
            <NumberInput label="Cuadrillas" description={`Duración calculada: ${auto} día(s)`} value={crews} onChange={setCrews} min={0.01} max={1000} decimalScale={2} decimalSeparator="," disabled={!edit} />
            <NumberInput label="Duración fija (días laborables)" description="Vacío = la calculada. 0 = hito" value={fixed} onChange={setFixed} min={0} max={3650} allowDecimal={false} disabled={!edit} />
            <TextInput label="No empezar antes de" type="date" value={minStart} onChange={(e) => setMinStart(e.currentTarget.value)} disabled={!edit} />
          </Group>
          <div>
            <Group justify="space-between" mb={4}>
              <Text size="sm" fw={600}>Predecesoras</Text>
              {edit && <Button size="xs" variant="light" leftSection={<IconPlus size={14} />} onClick={() => setPreds((l) => [...l, { id: null, type: 'FS', pct: 100, lag: 0 }])}>Agregar</Button>}
            </Group>
            {preds.length === 0 ? <Text size="sm" c="dimmed">Ninguna: empieza el primer día de la obra (o en la fecha indicada).</Text> : (
              <Table withRowBorders={false} verticalSpacing={4}>
                <Table.Thead><Table.Tr><Table.Th>Partida</Table.Th><Table.Th w={190}>Relación</Table.Th><Table.Th w={110}>% ejecutado</Table.Th><Table.Th w={100}>Desfase</Table.Th><Table.Th w={36} /></Table.Tr></Table.Thead>
                <Table.Tbody>
                  {preds.map((d, i) => (
                    <Table.Tr key={i}>
                      <Table.Td><Select data={options} value={d.id} onChange={(v) => setPred(i, { id: v })} searchable placeholder="Elegir partida…" disabled={!edit} comboboxProps={{ withinPortal: true }} /></Table.Td>
                      <Table.Td><Select data={[{ value: 'FS', label: 'FC: fin-comienzo' }, { value: 'SS', label: 'CC: comienzo-comienzo' }]} value={d.type} onChange={(v) => setPred(i, { type: (v ?? 'FS') as DepType })} allowDeselect={false} disabled={!edit} comboboxProps={{ withinPortal: true }} /></Table.Td>
                      <Table.Td><NumberInput value={d.type === 'FS' ? d.pct : ''} onChange={(v) => setPred(i, { pct: Number(v) || 100 })} min={1} max={100} suffix=" %" disabled={!edit || d.type !== 'FS'} /></Table.Td>
                      <Table.Td><NumberInput value={d.lag} onChange={(v) => setPred(i, { lag: Number(v) || 0 })} min={-365} max={365} allowDecimal={false} suffix=" d" disabled={!edit} /></Table.Td>
                      <Table.Td>{edit && <ActionIcon variant="subtle" color="red" onClick={() => setPreds((l) => l.filter((_, j) => j !== i))} aria-label="Quitar"><IconTrash size={16} /></ActionIcon>}</Table.Td>
                    </Table.Tr>
                  ))}
                </Table.Tbody>
              </Table>
            )}
            <Text size="xs" c="dimmed" mt={4}>Fin-comienzo al 60 %: empieza cuando la predecesora lleva el 60 % de sus días. El desfase va en días laborables; negativo adelanta.</Text>
          </div>
          {error && <Alert color="red" py="xs">{error}</Alert>}
          <Group justify="flex-end"><Button variant="default" onClick={onClose}>{edit ? 'Cancelar' : 'Cerrar'}</Button>{edit && <Button onClick={save} loading={busy}>Guardar</Button>}</Group>
        </Stack>
      )}
    </Modal>
  );
}

// --- Calendario, encadenar y líneas base ---------------------------------------------------------

function CalendarModal({ open, project, g, onClose, onDone }: { open: boolean; project: ScheduleProject; g: Gantt; onClose: () => void; onDone: () => Promise<unknown> }) {
  const [start, setStart] = useState('');
  const [days, setDays] = useState<number | string>('');
  const [week, setWeek] = useState<string[]>([]);
  const [holidays, setHolidays] = useState<string[]>([]);
  const [newDay, setNewDay] = useState('');
  const [busy, setBusy] = useState(false);
  const [loaded, setLoaded] = useState(false);
  if (open && !loaded) {
    setLoaded(true);
    setStart(project.start_date ?? g.summary.start);
    setDays(project.duration_days ?? '');
    setWeek(g.summary.workWeek.map(String));
    setHolidays(g.summary.holidays);
  }
  if (!open && loaded) setLoaded(false);
  const save = async () => {
    setBusy(true);
    try {
      await put(`/schedule/${project.id}/settings`, { start_date: start, duration_days: days === '' ? null : Number(days), work_week: week.map(Number), holidays });
      await onDone();
      notifyOk('Calendario guardado.');
      onClose();
    } catch (e) { notifyError(e); } finally { setBusy(false); }
  };
  return (
    <Modal opened={open} onClose={onClose} title="Calendario de la obra" size="lg">
      <Stack>
        <Group grow>
          <TextInput label="Fecha de inicio" type="date" value={start} onChange={(e) => setStart(e.currentTarget.value)} required />
          <NumberInput label="Plazo del contrato (días continuos)" value={days} onChange={setDays} min={1} max={10000} allowDecimal={false} />
        </Group>
        <Checkbox.Group label="Días laborables" value={week} onChange={setWeek}>
          <Group mt={6}>{WEEKDAYS.map(([v, l]) => <Checkbox key={v} value={v} label={l} />)}</Group>
        </Checkbox.Group>
        <div>
          <Text size="sm" fw={500} mb={4}>Feriados y días no laborables</Text>
          <Group gap="xs" mb="xs">
            <TextInput type="date" value={newDay} onChange={(e) => setNewDay(e.currentTarget.value)} />
            <Button variant="light" disabled={!newDay || holidays.includes(newDay)} onClick={() => { setHolidays((h) => [...h, newDay].sort()); setNewDay(''); }}>Agregar</Button>
          </Group>
          <Group gap={6}>
            {holidays.length === 0 && <Text size="sm" c="dimmed">Ninguno.</Text>}
            {holidays.map((h) => (
              <Badge key={h} variant="light" color="gray" rightSection={<ActionIcon size="xs" variant="transparent" onClick={() => setHolidays((l) => l.filter((x) => x !== h))} aria-label={`Quitar ${date(h)}`}><IconTrash size={12} /></ActionIcon>}>{date(h)}</Badge>
            ))}
          </Group>
        </div>
        <Text size="xs" c="dimmed">La fecha de inicio y el plazo son los mismos de los datos de la obra.</Text>
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button onClick={save} loading={busy} disabled={!start || week.length === 0}>Guardar</Button></Group>
      </Stack>
    </Modal>
  );
}

function SequenceModal({ open, projectId, hasDeps, onClose, onDone }: { open: boolean; projectId: string; hasDeps: boolean; onClose: () => void; onDone: () => Promise<unknown> }) {
  const [scope, setScope] = useState('ALL');
  const [pct, setPct] = useState<number | string>(100);
  const [busy, setBusy] = useState(false);
  const run = async () => {
    setBusy(true);
    try {
      const r = await post<{ dependencies: number }>(`/schedule/${projectId}/sequence`, { scope, pct: Number(pct) || 100 });
      await onDone();
      notifyOk(`${r.dependencies} precedencia(s) creada(s).`);
      onClose();
    } catch (e) { notifyError(e); } finally { setBusy(false); }
  };
  return (
    <Modal opened={open} onClose={onClose} title="Encadenar partidas">
      <Stack>
        <Text size="sm">Cada partida empieza después de la anterior, en el orden del presupuesto.</Text>
        <Radio.Group value={scope} onChange={setScope}>
          <Stack gap="xs">
            <Radio value="ALL" label="Toda la obra en una sola secuencia" />
            <Radio value="CHAPTER" label="Cada capítulo por su lado (los capítulos empiezan juntos)" />
          </Stack>
        </Radio.Group>
        <NumberInput label="Empezar cuando la anterior lleve" value={pct} onChange={setPct} min={1} max={100} suffix=" %" description="100 % = cuando termine. Un valor menor solapa las partidas." />
        {hasDeps && <Alert color="orange" py="xs">Se reemplazan todas las precedencias que tiene el programa.</Alert>}
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button onClick={run} loading={busy}>Encadenar</Button></Group>
      </Stack>
    </Modal>
  );
}

function BaselinesModal({ open, projectId, list, onClose, onDone }: { open: boolean; projectId: string; list: Baseline[]; onClose: () => void; onDone: () => Promise<unknown> }) {
  const can = useCan();
  const [name, setName] = useState('');
  const [busy, setBusy] = useState(false);
  const run = async (fn: () => Promise<unknown>, ok: string) => {
    setBusy(true);
    try { await fn(); await onDone(); notifyOk(ok); } catch (e) { notifyError(e); } finally { setBusy(false); }
  };
  const active = list.find((b) => b.is_active)?.id ?? '';
  return (
    <Modal opened={open} onClose={onClose} title="Líneas base" size="lg">
      <Stack>
        <Text size="sm" c="dimmed">Una línea base guarda las fechas y montos del programa de hoy para compararlos después. No cambia aunque cambie el presupuesto.</Text>
        {can('SCH_GANTT', 'add_new') && (
          <Group align="flex-end">
            <TextInput label="Guardar el programa actual como" placeholder="Programa del contrato" value={name} onChange={(e) => setName(e.currentTarget.value)} style={{ flex: 1 }} maxLength={100} />
            <Button loading={busy} disabled={!name.trim()} onClick={() => run(() => post(`/schedule/${projectId}/baselines`, { name }), 'Línea base guardada y activa.').then(() => setName(''))}>Guardar</Button>
          </Group>
        )}
        {list.length === 0 ? <Text size="sm" c="dimmed">La obra no tiene líneas base.</Text> : (
          <Radio.Group value={active} onChange={(v) => can('SCH_GANTT', 'add_new') && run(() => put(`/schedule/${projectId}/baselines/active`, { id: v || null }), 'Comparando con la línea base elegida.')}>
            <Table verticalSpacing={6}>
              <Table.Thead><Table.Tr><Table.Th w={70}>Comparar</Table.Th><Table.Th>Nombre</Table.Th><Table.Th>Inicio</Table.Th><Table.Th>Fin</Table.Th><Table.Th w={40} /></Table.Tr></Table.Thead>
              <Table.Tbody>
                <Table.Tr><Table.Td><Radio value="" aria-label="Ninguna" disabled={!can('SCH_GANTT', 'add_new')} /></Table.Td><Table.Td c="dimmed" colSpan={4}>Ninguna</Table.Td></Table.Tr>
                {list.map((b) => (
                  <Table.Tr key={b.id}>
                    <Table.Td><Radio value={b.id} aria-label={b.name} disabled={!can('SCH_GANTT', 'add_new')} /></Table.Td>
                    <Table.Td>{b.name}</Table.Td><Table.Td>{date(b.start_date)}</Table.Td><Table.Td>{date(b.finish_date)}</Table.Td>
                    <Table.Td>{can('SCH_GANTT', 'delete') && (
                      <ActionIcon variant="subtle" color="red" aria-label={`Eliminar ${b.name}`} onClick={() => modals.openConfirmModal({
                        title: 'Eliminar línea base', children: <Text size="sm">¿Eliminar «{b.name}»? No se puede recuperar.</Text>,
                        labels: { confirm: 'Eliminar', cancel: 'Cancelar' }, confirmProps: { color: 'red' },
                        onConfirm: () => run(() => del(`/schedule/${projectId}/baselines/${b.id}`), 'Línea base eliminada.'),
                      })}><IconTrash size={16} /></ActionIcon>
                    )}</Table.Td>
                  </Table.Tr>
                ))}
              </Table.Tbody>
            </Table>
          </Radio.Group>
        )}
      </Stack>
    </Modal>
  );
}
