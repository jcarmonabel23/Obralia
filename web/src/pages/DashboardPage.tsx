import { useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { Badge, Card, Group, NumberInput, Paper, SegmentedControl, SimpleGrid, Stack, Text, ThemeIcon, Title } from '@mantine/core';
import { IconBooks, IconBuildingSkyscraper, IconBox, IconTool, IconUsers, IconUsersGroup, IconListDetails } from '@tabler/icons-react';
import { useState } from 'react';
import { get } from '@/api/client';
import type { LatestRates } from '@/api/types';
import { useSession } from '@/store/session';
import { date, money, num, RATE_LABEL } from '@/lib/format';
import { ModuleIcon } from '@/components/icons';

interface Dash {
  company: { name: string; rif: string; code: string };
  rates: LatestRates;
  projects: number | null;
  prices: { priceBooks: number; materials: number; equipment: number; labor: number; items: number } | null;
  users: number | null;
}

export function DashboardPage() {
  const session = useSession((s) => s.session)!;
  const d = useQuery({ queryKey: ['dashboard', session.activeCompany?.id], queryFn: () => get<Dash>('/dashboard') });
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

  return (
    <Stack>
      <div>
        <Title order={2}>Hola, {session.user.name.split(' ')[0]}</Title>
        <Text c="dimmed">{data?.company.name ?? session.activeCompany?.name} · RIF {session.activeCompany?.rif}</Text>
      </div>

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
