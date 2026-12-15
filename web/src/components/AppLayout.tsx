import { useEffect, useMemo, useRef } from 'react';
import { NavLink as RouterLink, Outlet, useLocation, useNavigate } from 'react-router-dom';
import {
  AppShell, Badge, Burger, Group, Menu, NavLink, ScrollArea, SegmentedControl, Select, Text, Tooltip, UnstyledButton, Avatar, Box, ActionIcon, useMantineColorScheme,
  Indicator,
} from '@mantine/core';
import { useDisclosure } from '@mantine/hooks';
import { IconBell, IconChevronDown, IconLogout, IconUserCircle, IconMoon, IconSun, IconBuildingFactory2 } from '@tabler/icons-react';
import { useAlerts } from '@/lib/dashboard';
import { api, notifyError, post } from '@/api/client';
import type { SessionPayload } from '@/api/types';
import { useSession } from '@/store/session';
import { queryClient } from '@/lib/queryClient';
import { num, RATE_LABEL, useLatestRates, date } from '@/lib/format';
import { ModuleIcon } from './icons';

export function AppLayout() {
  const [opened, { toggle, close }] = useDisclosure();
  const { session, setSession, currency, rateType, setPrefs } = useSession();
  const navigate = useNavigate();
  const loc = useLocation();
  const rates = useLatestRates().data?.data;
  const { colorScheme, toggleColorScheme } = useMantineColorScheme();
  useIdleLogout(session?.idleTimeout ?? 1800);
  useEffect(close, [loc.pathname, close]);

  const tree = useMemo(() => {
    const mods = session?.modules ?? [];
    return mods.filter((m) => !m.parentCode).map((p) => ({ ...p, children: mods.filter((c) => c.parentCode === p.code) }));
  }, [session?.modules]);

  if (!session) return null;
  const company = session.activeCompany;

  const switchCompany = async (id: string | null) => {
    if (!id || id === company?.id) return;
    try {
      const s = await post<SessionPayload>('/auth/switch-company', { companyId: id, makeDefault: false });
      queryClient.clear();
      setSession(s);
      navigate('/');
    } catch (e) { notifyError(e, 'No se pudo cambiar de empresa'); }
  };
  const logout = async () => {
    try { await api('POST', '/auth/logout', { noRetry: true }); } catch { /* ya cerrada */ }
    queryClient.clear();
    setSession(null, null);
    navigate('/ingresar');
  };
  const isActive = (route: string) => (route === '/' ? loc.pathname === '/' : loc.pathname.startsWith(route));

  return (
    <AppShell header={{ height: 60 }} navbar={{ width: 260, breakpoint: 'sm', collapsed: { mobile: !opened } }} padding="md">
      <AppShell.Header px="md">
        <Group h="100%" justify="space-between" wrap="nowrap">
          <Group gap="sm" wrap="nowrap">
            <Burger opened={opened} onClick={toggle} hiddenFrom="sm" size="sm" />
            <Group gap={6} wrap="nowrap" visibleFrom="xs">
              <Box w={30} h={30} bg="ocre.7" style={{ borderRadius: 8, display: 'grid', placeItems: 'center', color: 'white' }}>
                <IconBuildingFactory2 size={18} />
              </Box>
              <Text fw={700} size="lg">Obralia</Text>
            </Group>
            <Select
              aria-label="Empresa activa"
              w={{ base: 170, sm: 280 }}
              data={session.companies.map((c) => ({ value: c.id, label: c.name }))}
              value={company?.id ?? null}
              onChange={switchCompany}
              allowDeselect={false}
              searchable={session.companies.length > 6}
              leftSection={<Box w={10} h={10} style={{ borderRadius: 10, background: company?.brandColor ?? 'var(--mantine-color-ocre-7)' }} />}
              comboboxProps={{ withinPortal: true }}
            />
          </Group>
          <Group gap="sm" wrap="nowrap">
            <Group gap={6} visibleFrom="md" wrap="nowrap">
              {(['BCV', 'PARALLEL'] as const).map((t) => (
                <Tooltip key={t} label={rates?.[t] ? `Fecha valor ${date(rates[t]!.date)} · fuente ${rates[t]!.source}` : 'Sin tasa registrada'}>
                  <Badge variant={rateType === t ? 'filled' : 'light'} color={t === 'BCV' ? 'ocre' : 'piedra'} size="lg" style={{ cursor: 'pointer', textTransform: 'none' }} onClick={() => setPrefs({ rateType: t })}>
                    {RATE_LABEL[t]}: {rates?.[t] ? `Bs. ${num(rates[t]!.rate, 2)}` : '—'}
                  </Badge>
                </Tooltip>
              ))}
            </Group>
            <SegmentedControl size="xs" value={currency} onChange={(v) => setPrefs({ currency: v as 'USD' | 'VES' })} data={[{ value: 'USD', label: 'US$' }, { value: 'VES', label: 'Bs.' }]} aria-label="Moneda de visualización" />
            {!!session.permissions.DASHBOARD && <AlertBell to={session.permissions.DSH_ALERTS ? '/tablero/alertas' : '/'} />}
            <ActionIcon variant="subtle" color="gray" onClick={toggleColorScheme} aria-label="Cambiar tema" visibleFrom="xs">
              {colorScheme === 'dark' ? <IconSun size={18} /> : <IconMoon size={18} />}
            </ActionIcon>
            <Menu position="bottom-end" width={240}>
              <Menu.Target>
                <UnstyledButton>
                  <Group gap={6} wrap="nowrap">
                    <Avatar size="sm" color="ocre" radius="xl">{session.user.name.slice(0, 1)}</Avatar>
                    <Box visibleFrom="lg"><Text size="sm" fw={500} lh={1.1}>{session.user.name}</Text><Text size="xs" c="dimmed">{session.user.position ?? session.user.email}</Text></Box>
                    <IconChevronDown size={14} />
                  </Group>
                </UnstyledButton>
              </Menu.Target>
              <Menu.Dropdown>
                <Menu.Label>{session.user.email}</Menu.Label>
                {session.isCompanyAdmin && <Menu.Item disabled>Administrador de {company?.name}</Menu.Item>}
                <Menu.Item leftSection={<IconUserCircle size={16} />} onClick={() => navigate('/mi-cuenta')}>Mi cuenta y sesiones</Menu.Item>
                <Menu.Divider />
                <Menu.Item color="red" leftSection={<IconLogout size={16} />} onClick={logout}>Cerrar sesión</Menu.Item>
              </Menu.Dropdown>
            </Menu>
          </Group>
        </Group>
      </AppShell.Header>

      <AppShell.Navbar p="xs">
        <AppShell.Section grow component={ScrollArea}>
          {tree.map((p) =>
            p.children.length === 0 ? (
              <NavLink key={p.code} component={RouterLink} to={p.isOffline ? `/modulo/${p.code}` : p.route} label={p.name}
                leftSection={<ModuleIcon name={p.icon} />} active={!p.isOffline && isActive(p.route)}
                rightSection={p.isOffline ? <Badge size="xs" color="gray">Próx.</Badge> : null} c={p.isOffline ? 'dimmed' : undefined} />
            ) : (
              <NavLink key={p.code} label={p.name} leftSection={<ModuleIcon name={p.icon} />} defaultOpened={loc.pathname.startsWith(p.route) || p.children.some((c) => isActive(c.route))} childrenOffset={18}>
                {p.children.map((c) => (
                  <NavLink key={c.code} component={RouterLink} to={c.isOffline ? `/modulo/${c.code}` : c.route} label={c.name}
                    leftSection={<ModuleIcon name={c.icon} size={16} />} active={isActive(c.route)} />
                ))}
              </NavLink>
            ),
          )}
        </AppShell.Section>
        <AppShell.Section>
          <Text size="xs" c="dimmed" ta="center" py={6}>{company?.rif} · Obralia 0.11</Text>
        </AppShell.Section>
      </AppShell.Navbar>

      <AppShell.Main className="obralia-main">
        <Outlet />
      </AppShell.Main>
    </AppShell>
  );
}

/** Cierra la sesión tras el tiempo de inactividad definido por la API. */
function useIdleLogout(seconds: number) {
  const timer = useRef<number>();
  const setSession = useSession((s) => s.setSession);
  useEffect(() => {
    const reset = () => {
      window.clearTimeout(timer.current);
      timer.current = window.setTimeout(async () => {
        try { await api('POST', '/auth/logout', { noRetry: true }); } catch { /* */ }
        queryClient.clear();
        setSession(null, null);
      }, seconds * 1000);
    };
    const events = ['mousedown', 'keydown', 'touchstart', 'scroll'];
    events.forEach((e) => window.addEventListener(e, reset, { passive: true }));
    reset();
    return () => { window.clearTimeout(timer.current); events.forEach((e) => window.removeEventListener(e, reset)); };
  }, [seconds, setSession]);
}

/** Campana con el número de alertas; en rojo si alguna es crítica. */
function AlertBell({ to }: { to: string }) {
  const q = useAlerts();
  const navigate = useNavigate();
  const n = q.data?.alerts.length ?? 0;
  const critical = (q.data?.counts.critical ?? 0) > 0;
  return (
    <Tooltip label={n ? `${n} alerta${n === 1 ? '' : 's'}` : 'Sin alertas'}>
      <Indicator disabled={!n} label={n > 99 ? '99+' : n} size={16} color={critical ? 'red' : 'orange'} offset={4}>
        <ActionIcon variant="subtle" color="gray" onClick={() => navigate(to)} aria-label={`Alertas: ${n}`}><IconBell size={18} /></ActionIcon>
      </Indicator>
    </Tooltip>
  );
}
