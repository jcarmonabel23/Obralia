import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Anchor, Badge, Button, Card, Group, Menu, NumberInput, Paper, Progress, SegmentedControl, SimpleGrid, Stack, Table, Text, TextInput, ThemeIcon, Title, Tooltip } from '@mantine/core';
import { IconAlertTriangle, IconBell, IconBooks, IconBox, IconBuildingSkyscraper, IconChevronDown, IconClock, IconDownload, IconListDetails, IconSearch, IconTool, IconUsers, IconUsersGroup } from '@tabler/icons-react';
import { download, get, notifyError } from '@/api/client';
import type { Currency, LatestRates } from '@/api/types';
import { useCan, useSession } from '@/store/session';
import { date, money, num, RATE_LABEL, SYMBOL } from '@/lib/format';
import { STATUS } from '@/lib/projects';
import { LEVEL, useAlerts, usePortfolio, type PortfolioRow } from '@/lib/dashboard';
import { ModuleIcon } from '@/components/icons';

interface Dash {
  company: { name: string; rif: string; code: string };
  rates: LatestRates;
  projects: number | null;
  prices: { priceBooks: number; materials: number; equipment: number; labor: number; items: number } | null;
  users: number | null;
}

const pct = (v: string | null | undefined) => (v == null ? '—' : `${num(v, 1)} %`);

export function DashboardPage() {
  const session = useSession((s) => s.session)!;
  const can = useCan();
  const d = useQuery({ queryKey: ['dashboard', session.activeCompany?.id], queryFn: () => get<Dash>('/dashboard') });
  const showPortfolio = can('DSH_INDICATORS', 'view');
  const portfolio = usePortfolio(showPortfolio);
  const alerts = useAlerts();
  const data = d.data;
  const upcoming = session.modules.filter((m) => m.isOffline && !m.parentCode);
  const stats = data ? [
    ...(data.projects != null ? [{ label: 'Obras', value: data.projects, icon: IconBuildingSkyscraper, to: session.permissions.PRJ_PROJECTS ? '/obras/listado' : '/obras/presupuestos' }] : []),
    ...(data.prices ? [
    { label: 'Bases de precios', value: data.prices.priceBooks, icon: IconBooks, to: '/precios/bases' },
    { label: 'Partidas (APU)', value: data.prices.items, icon: IconListDetails, to: '/precios/partidas' },
    { label: 'Materiales', value: data.prices.materials, icon: IconBox, to: '/precios/insumos' },
    { label: 'Equipos', value: data.prices.equipment, icon: IconTool, to: '/precios/insumos' },
    { label: 'Mano de obra', value: data.prices.labor, icon: IconUsersGroup, to: '/precios/insumos' },
    ] : []),
    ...(data.users != null ? [{ label: 'Usuarios', value: data.users, icon: IconUsers, to: '/seguridad/usuarios' }] : []),
  ] : [];
  const top = alerts.data?.alerts.slice(0, 5) ?? [];
  const totalAlerts = alerts.data?.alerts.length ?? 0;

  return (
    <Stack>
      <div>
        <Title order={2}>Hola, {session.user.name.split(' ')[0]}</Title>
        <Text c="dimmed">{data?.company.name ?? session.activeCompany?.name} · RIF {session.activeCompany?.rif}</Text>
      </div>

      {top.length > 0 && (
        <Card withBorder radius="md">
          <Group justify="space-between" mb="xs">
            <Group gap="xs"><IconBell size={18} /><Text fw={600}>Alertas</Text>
              {(['critical', 'warning', 'info'] as const).map((l) => alerts.data!.counts[l] > 0 && <Badge key={l} color={LEVEL[l].color} variant="light">{alerts.data!.counts[l]} {LEVEL[l].plural.toLowerCase()}</Badge>)}
            </Group>
            {can('DSH_ALERTS') && <Anchor component={Link} to="/tablero/alertas" size="sm">{totalAlerts > top.length ? `Ver las ${totalAlerts}` : 'Ver todas'}</Anchor>}
          </Group>
          <Stack gap={6}>
            {top.map((a, i) => (
              <Group key={i} gap="sm" wrap="nowrap" align="flex-start">
                <Badge color={LEVEL[a.level].color} variant="dot" miw={124} style={{ flexShrink: 0 }}>{LEVEL[a.level].label}</Badge>
                <Text size="sm" style={{ flex: 1 }}>
                  <Anchor component={Link} to={a.link} fw={600} size="sm">{a.title}</Anchor>
                  {a.project && <Text span size="sm" c="dimmed"> · {a.project.code}</Text>}
                  {a.message && <Text span size="sm"> — {a.message}</Text>}
                </Text>
              </Group>
            ))}
          </Stack>
        </Card>
      )}

      {showPortfolio && portfolio.data && <Indicators data={portfolio.data} canDownload={can('DSH_INDICATORS', 'download')} />}

      <SimpleGrid cols={{ base: 1, sm: 2, lg: 3 }}>
        {(['BCV', 'PARALLEL'] as const).map((t) => {
          const r = data?.rates?.[t];
          return (
            <Card key={t} withBorder radius="md">
              <Group justify="space-between"><Text fw={600}>Tasa {RATE_LABEL[t]}</Text>{r && <Badge color={t === 'BCV' ? 'ocre' : 'piedra'}>{r.source}</Badge>}</Group>
              <Text fz={30} fw={700} mt={4}>{r ? `Bs. ${num(r.rate, 4)}` : '—'}</Text>
              <Text size="sm" c="dimmed">{r ? `por 1 US$ · fecha valor ${date(r.date)}` : d.isLoading ? 'Cargando…' : 'Sin tasa registrada'}</Text>
            </Card>
          );
        })}
        <Converter rates={data?.rates} />
      </SimpleGrid>

      <SimpleGrid cols={{ base: 2, sm: 3, lg: 6 }}>
        {stats.map((s) => (
          <Paper key={s.label} withBorder p="md" radius="md" component={Link} to={s.to} style={{ textDecoration: 'none', color: 'inherit' }}>
            <Group justify="space-between" align="flex-start">
              <div><Text size="xs" c="dimmed" tt="uppercase" fw={600}>{s.label}</Text><Text fz={24} fw={700}>{num(s.value, 0)}</Text></div>
              <ThemeIcon variant="light" radius="md"><s.icon size={18} /></ThemeIcon>
            </Group>
          </Paper>
        ))}
      </SimpleGrid>

      {upcoming.length > 0 && (
        <Card withBorder radius="md">
          <Text fw={600} mb="xs">Próximos módulos</Text>
          <SimpleGrid cols={{ base: 1, sm: 2, lg: 3 }}>
            {upcoming.map((m) => (
              <Group key={m.code} gap="sm" wrap="nowrap">
                <ThemeIcon variant="light" color="gray"><ModuleIcon name={m.icon} /></ThemeIcon>
                <div><Text size="sm" fw={500}>{m.name}</Text><Text size="xs" c="dimmed">{m.offlineMessage}</Text></div>
              </Group>
            ))}
          </SimpleGrid>
        </Card>
      )}
    </Stack>
  );
}

/** Indicadores de la cartera: montos por moneda, conteos y la tabla de obras con su avance. */
function Indicators({ data, canDownload }: { data: NonNullable<ReturnType<typeof usePortfolio>['data']>; canDownload: boolean }) {
  const can = useCan();
  const { summary: s, projects, behindPoints } = data;
  const [q, setQ] = useState('');
  const [filter, setFilter] = useState('active');
  const [busy, setBusy] = useState(false);
  const rows = useMemo(() => projects.filter((r) => {
    const t = q.trim().toLowerCase();
    if (t && !`${r.code} ${r.name} ${r.client_name ?? ''}`.toLowerCase().includes(t)) return false;
    if (filter === 'active') return r.status === 'IN_PROGRESS' || r.status === 'SUSPENDED';
    if (filter === 'attention') return r.behind || r.overdue || r.pending > 0;
    return true;
  }), [projects, q, filter]);
  const save = async (format: string) => {
    setBusy(true);
    try { await download('/dashboard/portfolio/export', { format }); } catch (e) { notifyError(e, 'No se pudo descargar'); } finally { setBusy(false); }
  };
  const link = (r: PortfolioRow) => (can('VAL_VALUATIONS', 'view') ? `/valuaciones/listado/${r.id}` : `/obras/presupuestos/${r.id}`);
  const active = (s.byStatus.IN_PROGRESS ?? 0) + (s.byStatus.SUSPENDED ?? 0);

  return (
    <Card withBorder radius="md">
      <Group justify="space-between" mb="sm">
        <Text fw={600}>Cartera de obras</Text>
        {canDownload && (
          <Menu position="bottom-end">
            <Menu.Target><Button size="xs" variant="default" leftSection={<IconDownload size={14} />} rightSection={<IconChevronDown size={12} />} loading={busy}>Descargar</Button></Menu.Target>
            <Menu.Dropdown><Menu.Item onClick={() => save('pdf')}>PDF</Menu.Item><Menu.Item onClick={() => save('xlsx')}>Excel</Menu.Item></Menu.Dropdown>
          </Menu>
        )}
      </Group>
      <SimpleGrid cols={{ base: 2, sm: 4 }} mb="md">
        <Kpi label="Obras en ejecución" value={num(active, 0)} hint={`${s.projects} en total`} />
        <Kpi label="Atrasadas" value={num(s.behind, 0)} hint={`más de ${behindPoints} puntos bajo lo programado`} icon={s.behind > 0 ? <IconAlertTriangle size={16} color="var(--mantine-color-orange-6)" /> : undefined} />
        <Kpi label="Plazo vencido" value={num(s.overdue, 0)} hint="sin cerrar" icon={s.overdue > 0 ? <IconClock size={16} color="var(--mantine-color-red-6)" /> : undefined} />
        <Kpi label="Documentos en trámite" value={num(s.pending, 0)} hint="enviados a aprobación" />
      </SimpleGrid>
      <SimpleGrid cols={{ base: 1, sm: Object.keys(s.currencies).length > 1 ? 2 : 1 }} mb="md">
        {(Object.entries(s.currencies) as [Currency, NonNullable<typeof s.currencies.USD>][]).map(([cur, m]) => (
          <Paper key={cur} withBorder radius="md" p="sm">
            <Group justify="space-between" mb={4}><Text size="sm" fw={600}>Obras en {SYMBOL[cur]} ({m.projects})</Text><Text size="sm" c="dimmed">sin IVA</Text></Group>
            <SimpleGrid cols={{ base: 2, md: 4 }} spacing="xs">
              <Figure label="Contratado" value={money(m.contract, cur)} />
              <Figure label="Valuado" value={money(m.valued, cur)} />
              <Figure label="Por valuar" value={money(m.toValue, cur)} />
              <Figure label="Reconsideraciones" value={money(m.escalations, cur)} />
            </SimpleGrid>
            <Progress value={Number(m.financialPct ?? 0)} mt="sm" size="sm" aria-label="Avance financiero" />
            <Text size="xs" c="dimmed" mt={4}>Avance financiero de la cartera: {pct(m.financialPct)}</Text>
          </Paper>
        ))}
      </SimpleGrid>

      <Group justify="space-between" mb="xs">
        <SegmentedControl size="xs" value={filter} onChange={setFilter} data={[{ value: 'active', label: 'En ejecución' }, { value: 'attention', label: 'Requieren atención' }, { value: 'all', label: 'Todas' }]} />
        <TextInput size="xs" w={240} placeholder="Buscar obra…" leftSection={<IconSearch size={14} />} value={q} onChange={(e) => setQ(e.currentTarget.value)} />
      </Group>
      <Table.ScrollContainer minWidth={900}>
        <Table fz="sm" highlightOnHover>
          <Table.Thead><Table.Tr>
            <Table.Th>Obra</Table.Th><Table.Th>Estado</Table.Th><Table.Th className="num">Contrato modificado</Table.Th><Table.Th className="num">Valuado</Table.Th>
            <Table.Th w={190}>Avance real / programado</Table.Th><Table.Th className="num">Desvío</Table.Th><Table.Th>Plazo</Table.Th><Table.Th>Última valuación</Table.Th><Table.Th className="num">En trámite</Table.Th>
          </Table.Tr></Table.Thead>
          <Table.Tbody>
            {rows.map((r) => (
              <Table.Tr key={r.id}>
                <Table.Td><Anchor component={Link} to={link(r)} size="sm" fw={600}>{r.code}</Anchor><Text size="xs" c="dimmed" lineClamp={1}>{r.name}</Text></Table.Td>
                <Table.Td><Badge variant="light" color={STATUS[r.status].color}>{STATUS[r.status].label}</Badge>{r.closed && <Text size="xs" c="dimmed">cerrada</Text>}</Table.Td>
                <Table.Td className="num">{money(r.contract, r.currency_code)}</Table.Td>
                <Table.Td className="num">{money(r.valued, r.currency_code)}</Table.Td>
                <Table.Td>
                  <Tooltip label={`Real ${pct(r.actualPct)} · programado ${pct(r.programmedPct)} (sobre el presupuesto original)`}>
                    <div>
                      <Progress.Root size="md">
                        <Progress.Section value={Math.min(100, Number(r.actualPct ?? 0))} color={r.behind ? 'orange' : 'teal'} />
                      </Progress.Root>
                      {r.programmedPct != null && (
                        <div style={{ position: 'relative', height: 0 }}>
                          <div style={{ position: 'absolute', left: `calc(${Math.min(100, Number(r.programmedPct))}% - 1px)`, top: -12, width: 2, height: 12, background: 'var(--mantine-color-text)' }} />
                        </div>
                      )}
                      <Text size="xs" c="dimmed" mt={2}>{pct(r.actualPct)}{r.programmedPct != null && ` de ${pct(r.programmedPct)}`}</Text>
                    </div>
                  </Tooltip>
                </Table.Td>
                <Table.Td className="num" c={r.behind ? 'orange.7' : undefined} fw={r.behind ? 600 : undefined}>{r.deviation == null ? '—' : `${Number(r.deviation) > 0 ? '+' : ''}${num(r.deviation, 1)}`}</Table.Td>
                <Table.Td>{r.end_date ? <Text size="sm" c={r.overdue ? 'red.7' : undefined} fw={r.overdue ? 600 : undefined}>{date(r.end_date)}{r.overdue && ' · vencido'}</Text> : '—'}</Table.Td>
                <Table.Td>{date(r.lastValuation) || '—'}</Table.Td>
                <Table.Td className="num">{r.pending || ''}</Table.Td>
              </Table.Tr>
            ))}
            {rows.length === 0 && <Table.Tr><Table.Td colSpan={9}><Text size="sm" c="dimmed" ta="center" py="sm">No hay obras con este filtro.</Text></Table.Td></Table.Tr>}
          </Table.Tbody>
        </Table>
      </Table.ScrollContainer>
      <Text size="xs" c="dimmed" mt="xs">Montos sin IVA en la moneda de cada obra. La raya marca lo programado a hoy según la curva S del cronograma; el desvío es real menos programado, en puntos.</Text>
    </Card>
  );
}

function Kpi({ label, value, hint, icon }: { label: string; value: string; hint: string; icon?: React.ReactNode }) {
  return (
    <Paper withBorder radius="md" p="sm">
      <Group justify="space-between" gap={4}><Text size="xs" c="dimmed" tt="uppercase" fw={600}>{label}</Text>{icon}</Group>
      <Text fz={24} fw={700}>{value}</Text>
      <Text size="xs" c="dimmed">{hint}</Text>
    </Paper>
  );
}

function Figure({ label, value }: { label: string; value: string }) {
  return <div><Text size="xs" c="dimmed">{label}</Text><Text fw={600}>{value}</Text></div>;
}

function Converter({ rates }: { rates?: LatestRates }) {
  const [amount, setAmount] = useState<number | string>(100);
  const [dir, setDir] = useState<'USD' | 'VES'>('USD');
  const [type, setType] = useState<'BCV' | 'PARALLEL'>('BCV');
  const r = rates?.[type]?.rate ? Number(rates[type]!.rate) : null;
  const n = Number(amount) || 0;
  const res = r ? (dir === 'USD' ? n * r : n / r) : null;
  return (
    <Card withBorder radius="md">
      <Text fw={600} mb={6}>Conversor</Text>
      <Group gap="xs" mb="xs">
        <SegmentedControl size="xs" value={dir} onChange={(v) => setDir(v as 'USD' | 'VES')} data={[{ value: 'USD', label: 'US$ → Bs.' }, { value: 'VES', label: 'Bs. → US$' }]} />
        <SegmentedControl size="xs" value={type} onChange={(v) => setType(v as 'BCV' | 'PARALLEL')} data={[{ value: 'BCV', label: 'BCV' }, { value: 'PARALLEL', label: 'Paralela' }]} />
      </Group>
      <NumberInput value={amount} onChange={setAmount} thousandSeparator="." decimalSeparator="," decimalScale={2} min={0} aria-label="Monto" />
      <Text fz={22} fw={700} mt={6}>{res === null ? 'Sin tasa' : money(res, dir === 'USD' ? 'VES' : 'USD')}</Text>
    </Card>
  );
}
