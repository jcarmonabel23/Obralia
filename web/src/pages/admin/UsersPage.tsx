import { useEffect, useMemo, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  Alert, Badge, Button, Chip, Drawer, Group, Loader, Modal, MultiSelect, Paper, Select, Stack, Switch, Table, Tabs, Text, TextInput,
} from '@mantine/core';
import { useDebouncedValue } from '@mantine/hooks';
import { modals } from '@mantine/modals';
import { IconLock, IconLockOpen, IconLogout, IconPlus, IconSearch, IconUserMinus, IconKey } from '@tabler/icons-react';
import { ApiError, del, get, notifyError, notifyOk, post, put } from '@/api/client';
import { DataTable } from '@/components/DataTable';
import { Fields, type Field } from '@/components/Fields';
import { PageHeader } from '@/components/PageHeader';
import { dateTime } from '@/lib/format';
import { useCan, useSession } from '@/store/session';

interface UserRow { id: string; name: string; email: string; position: string | null; phone: string | null; idNumber: string | null; isPlatformAdmin: boolean; isActive: boolean; isCompanyAdmin: boolean; membershipActive: boolean; mustChangePassword: boolean; locked: boolean; lastLoginAt: string | null }
interface UserDetail extends UserRow { modules: { moduleCode: string; roleIds: string[]; permissions: string[] }[]; otherCompanies: string[] }
interface Catalog {
  modules: { code: string; parent_code: string | null; name: string; scope: string; permissions: string[]; is_offline: boolean }[];
  roles: { id: string; code: string; name: string; description: string | null; permissions: string[] }[];
  permissions: { slug: string; name: string }[];
}

const userFields: Field[] = [
  { name: 'name', label: 'Nombre completo', required: true },
  { name: 'email', label: 'Correo', type: 'email', required: true, disabledOnEdit: true },
  { name: 'position', label: 'Cargo' },
  { name: 'phone', label: 'Teléfono' },
  { name: 'idNumber', label: 'Cédula' },
  { name: 'isCompanyAdmin', label: 'Administrador de esta empresa', type: 'switch', description: 'Todos los permisos de la empresa (las tasas globales solo en consulta).' },
];

export function UsersPage() {
  const company = useSession((s) => s.session?.activeCompany);
  const can = useCan();
  const qc = useQueryClient();
  const [q, setQ] = useState('');
  const [dq] = useDebouncedValue(q, 300);
  const [sel, setSel] = useState<string | null>(null);
  const [creating, setCreating] = useState(false);
  const list = useQuery({ queryKey: ['/admin/users', dq, company?.id], queryFn: () => get<{ data: UserRow[] }>('/admin/users', { q: dq }) });

  return (
    <>
      <PageHeader title="Usuarios y permisos" subtitle={<>Usuarios con acceso a <b>{company?.name}</b>. Los permisos se asignan por empresa: un mismo usuario puede tener roles distintos en otra constructora.</>}
        actions={can('ADM_USERS', 'add_new') && <Button leftSection={<IconPlus size={16} />} onClick={() => setCreating(true)}>Agregar usuario</Button>} />
      <TextInput mb="sm" leftSection={<IconSearch size={16} />} placeholder="Buscar por nombre, correo o cargo" value={q} onChange={(e) => setQ(e.currentTarget.value)} w={{ base: '100%', sm: 360 }} />
      <DataTable<UserRow>
        rows={list.data?.data} loading={list.isLoading} onRowClick={(r) => setSel(r.id)}
        columns={[
          { key: 'name', label: 'Nombre', render: (u) => <><Text size="sm" fw={500}>{u.name}</Text><Text size="xs" c="dimmed">{u.email}</Text></> },
          { key: 'position', label: 'Cargo', visibleFrom: 'md' },
          { key: 'role', label: 'Perfil', render: (u) => u.isPlatformAdmin ? <Badge color="grape">Admin. plataforma</Badge> : u.isCompanyAdmin ? <Badge>Admin. empresa</Badge> : <Badge color="gray">Por módulos</Badge> },
          { key: 'status', label: 'Estado', render: (u) => (
            <Group gap={4}>
              {!u.isActive || !u.membershipActive ? <Badge color="gray">Inactivo</Badge> : <Badge color="teal">Activo</Badge>}
              {u.locked && <Badge color="red" leftSection={<IconLock size={10} />}>Bloqueado</Badge>}
              {u.mustChangePassword && <Badge color="yellow">Cambio de clave</Badge>}
            </Group>
          ) },
          { key: 'lastLoginAt', label: 'Último ingreso', visibleFrom: 'lg', render: (u) => dateTime(u.lastLoginAt) },
        ]}
      />
      <Drawer opened={!!sel} onClose={() => setSel(null)} position="right" size="xl" title="Usuario">
        {sel && <UserEditor id={sel} onClose={() => setSel(null)} />}
      </Drawer>
      <CreateUser opened={creating} onClose={() => setCreating(false)} onCreated={(id) => { qc.invalidateQueries({ queryKey: ['/admin/users'] }); setSel(id); }} />
    </>
  );
}

function CreateUser({ opened, onClose, onCreated }: { opened: boolean; onClose: () => void; onCreated: (id: string) => void }) {
  const [v, setV] = useState<Record<string, any>>({});
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  useEffect(() => { if (opened) { setV({ isCompanyAdmin: false }); setErrors({}); } }, [opened]);
  const save = async () => {
    setBusy(true);
    try {
      const r = await post<{ data: { id: string; addedExisting: boolean } }>('/admin/users', v);
      notifyOk(r.data.addedExisting ? 'El usuario ya existía en Obralia: se agregó a esta empresa.' : 'Usuario creado. Recibirá una contraseña temporal por correo.');
      onClose(); onCreated(r.data.id);
    } catch (e) { if (e instanceof ApiError) setErrors(e.fieldErrors); notifyError(e); } finally { setBusy(false); }
  };
  return (
    <Modal opened={opened} onClose={onClose} title="Agregar usuario a la empresa" size="lg">
      <Text size="sm" c="dimmed" mb="sm">Si el correo ya tiene cuenta en Obralia (por otra empresa), se le da acceso a esta sin cambiar su contraseña.</Text>
      <Fields fields={userFields} values={v} errors={errors} onChange={(n, x) => setV((s) => ({ ...s, [n]: x }))} />
      <Group justify="flex-end" mt="md"><Button variant="default" onClick={onClose}>Cancelar</Button><Button onClick={save} loading={busy}>Agregar</Button></Group>
    </Modal>
  );
}

function UserEditor({ id, onClose }: { id: string; onClose: () => void }) {
  const can = useCan();
  const qc = useQueryClient();
  const me = useSession((s) => s.session?.user.id);
  const u = useQuery({ queryKey: ['admin-user', id], queryFn: () => get<{ data: UserDetail }>(`/admin/users/${id}`) });
  const cat = useQuery({ queryKey: ['admin-catalog'], queryFn: () => get<Catalog>('/admin/catalog'), staleTime: 300_000 });
  const [v, setV] = useState<Record<string, any>>({});
  const [errors, setErrors] = useState<Record<string, string>>({});
  useEffect(() => { if (u.data) setV(u.data.data); }, [u.data]);
  const refresh = () => { qc.invalidateQueries({ queryKey: ['admin-user', id] }); qc.invalidateQueries({ queryKey: ['/admin/users'] }); };
  if (u.isLoading || cat.isLoading || !u.data || !cat.data) return <Loader />;
  const d = u.data.data;
  const edit = can('ADM_USERS', 'edit');

  const saveProfile = async () => {
    try {
      await put(`/admin/users/${id}`, { name: v.name, position: v.position, phone: v.phone, idNumber: v.idNumber, isCompanyAdmin: v.isCompanyAdmin, isActive: v.isActive });
      notifyOk('Usuario actualizado.'); refresh();
    } catch (e) { if (e instanceof ApiError) setErrors(e.fieldErrors); notifyError(e); }
  };
  const action = (path: string, msg: string, confirm?: string) => {
    const run = async () => { try { await post(`/admin/users/${id}/${path}`); notifyOk(msg); refresh(); } catch (e) { notifyError(e); } };
    if (!confirm) return run();
    modals.openConfirmModal({ title: 'Confirmar', children: confirm, labels: { confirm: 'Continuar', cancel: 'Cancelar' }, onConfirm: run });
  };
  const removeFromCompany = () => modals.openConfirmModal({
    title: 'Retirar de la empresa', children: `${d.name} perderá el acceso a esta empresa (su cuenta y sus accesos a otras empresas se mantienen).`,
    labels: { confirm: 'Retirar', cancel: 'Cancelar' }, confirmProps: { color: 'red' },
    onConfirm: async () => { try { await del(`/admin/users/${id}`); notifyOk('Usuario retirado de la empresa.'); qc.invalidateQueries({ queryKey: ['/admin/users'] }); onClose(); } catch (e) { notifyError(e); } },
  });

  return (
    <Stack>
      <Group justify="space-between">
        <div><Text fw={600} size="lg">{d.name}</Text><Text size="sm" c="dimmed">{d.email}</Text></div>
        {d.otherCompanies.length > 0 && <Text size="xs" c="dimmed" maw={260} ta="right">También en: {d.otherCompanies.join(', ')}</Text>}
      </Group>
      <Tabs defaultValue="perms">
        <Tabs.List>
          <Tabs.Tab value="perms">Permisos en esta empresa</Tabs.Tab>
          <Tabs.Tab value="data">Datos</Tabs.Tab>
          <Tabs.Tab value="security">Seguridad</Tabs.Tab>
        </Tabs.List>
        <Tabs.Panel value="perms" pt="md">
          {d.isPlatformAdmin ? <Alert color="grape">Administrador de la plataforma: tiene todos los permisos en todas las empresas.</Alert>
            : <PermissionMatrix user={d} catalog={cat.data} editable={edit} onSaved={refresh} />}
        </Tabs.Panel>
        <Tabs.Panel value="data" pt="md">
          <Fields fields={userFields} values={v} errors={errors} editing onChange={(n, x) => setV((s) => ({ ...s, [n]: x }))} />
          <Switch mt="md" label="Usuario activo" checked={!!v.isActive} onChange={(e) => setV((s) => ({ ...s, isActive: e.currentTarget.checked }))} disabled={id === me} />
          {edit && <Group justify="flex-end" mt="md"><Button onClick={saveProfile}>Guardar</Button></Group>}
        </Tabs.Panel>
        <Tabs.Panel value="security" pt="md">
          <Stack>
            <Text size="sm">Último ingreso: {dateTime(d.lastLoginAt)}</Text>
            {edit && (
              <Group>
                <Button variant="light" leftSection={<IconKey size={16} />} onClick={() => action('reset-password', 'Contraseña temporal enviada por correo.', 'Se generará una contraseña temporal, se enviará por correo y se cerrarán sus sesiones.')}>Restablecer contraseña</Button>
                {d.locked && <Button variant="light" color="teal" leftSection={<IconLockOpen size={16} />} onClick={() => action('unlock', 'Usuario desbloqueado.')}>Desbloquear</Button>}
                <Button variant="light" color="orange" leftSection={<IconLogout size={16} />} onClick={() => action('revoke-sessions', 'Sesiones cerradas.', 'Se cerrarán todas las sesiones abiertas del usuario.')}>Cerrar sesiones</Button>
              </Group>
            )}
            {can('ADM_USERS', 'delete') && id !== me && <Button variant="subtle" color="red" leftSection={<IconUserMinus size={16} />} onClick={removeFromCompany} w="fit-content">Retirar de esta empresa</Button>}
          </Stack>
        </Tabs.Panel>
      </Tabs>
    </Stack>
  );
}

type Assign = Record<string, { roleIds: string[]; permissions: string[] }>;

function PermissionMatrix({ user, catalog, editable, onSaved }: { user: UserDetail; catalog: Catalog; editable: boolean; onSaved: () => void }) {
  const [a, setA] = useState<Assign>({});
  const [busy, setBusy] = useState(false);
  useEffect(() => { setA(Object.fromEntries(user.modules.map((m) => [m.moduleCode, { roleIds: m.roleIds, permissions: m.permissions }]))); }, [user]);
  const permName = useMemo(() => Object.fromEntries(catalog.permissions.map((p) => [p.slug, p.name])), [catalog.permissions]);
  const assignable = catalog.modules.filter((m) => m.scope !== 'platform');
  const parents = assignable.filter((m) => !m.parent_code);
  const children = (code: string) => assignable.filter((m) => m.parent_code === code);
  const roleOptions = catalog.roles.map((r) => ({ value: r.id, label: r.name }));
  const set = (code: string, patch: Partial<{ roleIds: string[]; permissions: string[] }>) =>
    setA((s) => ({ ...s, [code]: { roleIds: s[code]?.roleIds ?? [], permissions: s[code]?.permissions ?? [], ...patch } }));
  const fromRoles = (code: string, allowed: string[]) => {
    const ids = a[code]?.roleIds ?? [];
    const perms = catalog.roles.filter((r) => ids.includes(r.id)).flatMap((r) => r.permissions);
    return allowed.filter((p) => perms.includes(p));
  };
  const save = async () => {
    setBusy(true);
    try {
      await put(`/admin/users/${user.id}/modules`, { modules: Object.entries(a).filter(([, x]) => x.roleIds.length || x.permissions.length).map(([moduleCode, x]) => ({ moduleCode, ...x })) });
      notifyOk('Permisos guardados. Se aplican en la próxima acción del usuario.'); onSaved();
    } catch (e) { notifyError(e); } finally { setBusy(false); }
  };
  const applyRoleToGroup = (parent: string, roleId: string | null) => {
    if (!roleId) return;
    setA((s) => {
      const n = { ...s };
      for (const m of [...children(parent), ...(children(parent).length ? [] : assignable.filter((x) => x.code === parent))]) n[m.code] = { roleIds: [roleId], permissions: n[m.code]?.permissions ?? [] };
      return n;
    });
  };

  const row = (m: Catalog['modules'][number]) => {
    const byRole = fromRoles(m.code, m.permissions);
    const extras = a[m.code]?.permissions ?? [];
    return (
      <Table.Tr key={m.code}>
        <Table.Td w={200}><Text size="sm" fw={500}>{m.name}</Text>{m.scope === 'global' && <Badge size="xs" color="grape">Global</Badge>}{m.is_offline && <Badge size="xs" color="gray">Próx.</Badge>}</Table.Td>
        <Table.Td w={230}>
          <MultiSelect size="xs" data={roleOptions} value={a[m.code]?.roleIds ?? []} onChange={(v) => set(m.code, { roleIds: v })} placeholder="Sin rol" disabled={!editable} clearable comboboxProps={{ withinPortal: true }} />
        </Table.Td>
        <Table.Td>
          <Chip.Group multiple value={[...new Set([...byRole, ...extras])]} onChange={(v) => set(m.code, { permissions: v.filter((p) => !byRole.includes(p)) })}>
            <Group gap={4}>
              {m.permissions.map((p) => (
                <Chip key={p} value={p} size="xs" disabled={!editable} variant={byRole.includes(p) ? "light" : "outline"}>{permName[p] ?? p}</Chip>
              ))}
            </Group>
          </Chip.Group>
        </Table.Td>
      </Table.Tr>
    );
  };

  return (
    <Stack>
      {user.isCompanyAdmin && <Alert color="ocre">Es administrador de esta empresa: tiene todos los permisos de la empresa aunque no tenga roles asignados.</Alert>}
      <Text size="xs" c="dimmed">Asigne un rol por módulo (y, si hace falta, permisos adicionales). Los permisos en tono claro vienen del rol.</Text>
      {parents.map((p) => {
        const kids = children(p.code);
        return (
          <Paper key={p.code} withBorder radius="md" p="xs">
            <Group justify="space-between" mb={4}>
              <Text fw={600}>{p.name}</Text>
              {editable && <SelectRoleForGroup roles={roleOptions} onPick={(r) => applyRoleToGroup(p.code, r)} />}
            </Group>
            <Table.ScrollContainer minWidth={640}>
              <Table verticalSpacing={4}><Table.Tbody>{(kids.length ? kids : [p]).map(row)}</Table.Tbody></Table>
            </Table.ScrollContainer>
          </Paper>
        );
      })}
      {editable && <Group justify="flex-end"><Button onClick={save} loading={busy}>Guardar permisos</Button></Group>}
    </Stack>
  );
}

function SelectRoleForGroup({ roles, onPick }: { roles: { value: string; label: string }[]; onPick: (r: string | null) => void }) {
  return (
    <Select size="xs" w={210} placeholder="Aplicar rol a todo el grupo" data={roles} value={null} onChange={onPick} comboboxProps={{ withinPortal: true }} />
  );
}
