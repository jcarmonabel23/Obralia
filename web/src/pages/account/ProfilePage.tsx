import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Badge, Button, Grid, Paper, Stack, Text, Title } from '@mantine/core';
import { modals } from '@mantine/modals';
import { api, del, get, notifyError, notifyOk } from '@/api/client';
import { DataTable } from '@/components/DataTable';
import { PageHeader } from '@/components/PageHeader';
import { dateTime } from '@/lib/format';
import { queryClient } from '@/lib/queryClient';
import { useSession } from '@/store/session';
import { ChangePasswordForm } from '../auth/ChangePasswordPage';

interface Sess { id: string; ip: string | null; userAgent: string | null; company: string | null; createdAt: string; lastActivityAt: string; current: boolean }

export function ProfilePage() {
  const { session, setSession } = useSession();
  const qc = useQueryClient();
  const s = useQuery({ queryKey: ['my-sessions'], queryFn: () => get<{ data: Sess[] }>('/auth/sessions') });
  const revoke = async (id: string) => { try { await del(`/auth/sessions/${id}`); notifyOk('Sesión cerrada.'); qc.invalidateQueries({ queryKey: ['my-sessions'] }); } catch (e) { notifyError(e); } };
  const logoutAll = () => modals.openConfirmModal({
    title: 'Cerrar todas las sesiones', children: 'Se cerrarán todas sus sesiones, incluida esta.', labels: { confirm: 'Cerrar todas', cancel: 'Cancelar' }, confirmProps: { color: 'red' },
    onConfirm: async () => { try { await api('POST', '/auth/logout-all', { noRetry: true }); } catch { /* */ } queryClient.clear(); setSession(null, null); },
  });
  if (!session) return null;
  return (
    <>
      <PageHeader title="Mi cuenta" subtitle={`${session.user.name} · ${session.user.email}`} />
      <Grid>
        <Grid.Col span={{ base: 12, md: 5 }}>
          <Paper withBorder p="md" radius="md"><Title order={5} mb="sm">Cambiar contraseña</Title><ChangePasswordForm /></Paper>
        </Grid.Col>
        <Grid.Col span={{ base: 12, md: 7 }}>
          <Stack>
            <Paper withBorder p="md" radius="md">
              <Title order={5} mb="xs">Mis empresas</Title>
              {session.companies.map((c) => <Text key={c.id} size="sm">{c.name} {c.isCompanyAdmin && <Badge size="xs">Administrador</Badge>} {c.isDefault && <Badge size="xs" color="gray">Por defecto</Badge>}</Text>)}
            </Paper>
            <DataTable<Sess>
              rows={s.data?.data} loading={s.isLoading}
              columns={[
                { key: 'createdAt', label: 'Inicio', render: (r) => <>{dateTime(r.createdAt)} {r.current && <Badge size="xs">Actual</Badge>}</> },
                { key: 'lastActivityAt', label: 'Última actividad', render: (r) => dateTime(r.lastActivityAt) },
                { key: 'ip', label: 'IP' },
                { key: 'userAgent', label: 'Navegador', visibleFrom: 'lg', render: (r) => <Text size="xs" lineClamp={1}>{r.userAgent}</Text> },
                { key: '_a', label: '', render: (r) => !r.current && <Button size="xs" variant="subtle" color="red" onClick={() => revoke(r.id)}>Cerrar</Button> },
              ]}
            />
            <Button variant="light" color="red" onClick={logoutAll} w="fit-content">Cerrar todas mis sesiones</Button>
          </Stack>
        </Grid.Col>
      </Grid>
    </>
  );
}
