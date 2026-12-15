import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Alert, Button, List, PasswordInput, Stack } from '@mantine/core';
import { ApiError, post } from '@/api/client';
import type { SessionPayload } from '@/api/types';
import { useSession } from '@/store/session';
import { AuthShell } from './AuthShell';

export const PASSWORD_RULES = ['Al menos 10 caracteres', 'Mayúsculas y minúsculas', 'Al menos un número y un símbolo', 'Distinta a las 5 anteriores y sin incluir su correo'];

export function ChangePasswordForm({ onDone }: { onDone?: () => void }) {
  const setSession = useSession((s) => s.setSession);
  const [current, setCurrent] = useState('');
  const [next, setNext] = useState('');
  const [confirm, setConfirm] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [ok, setOk] = useState(false);
  const [busy, setBusy] = useState(false);
  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (next !== confirm) { setError('La confirmación no coincide.'); return; }
    setBusy(true); setError(null);
    try {
      const s = await post<SessionPayload>('/auth/change-password', { currentPassword: current, newPassword: next });
      if (s?.user) setSession(s);
      setOk(true); setCurrent(''); setNext(''); setConfirm('');
      onDone?.();
    } catch (err) {
      setError(err instanceof ApiError ? Object.values(err.fieldErrors)[0] ?? err.message : 'Error');
    } finally { setBusy(false); }
  };
  return (
    <form onSubmit={submit}>
      <Stack>
        {error && <Alert color="red">{error}</Alert>}
        {ok && <Alert color="teal">Contraseña actualizada.</Alert>}
        <PasswordInput label="Contraseña actual" autoComplete="current-password" required value={current} onChange={(e) => setCurrent(e.currentTarget.value)} />
        <PasswordInput label="Nueva contraseña" autoComplete="new-password" required value={next} onChange={(e) => setNext(e.currentTarget.value)} />
        <PasswordInput label="Confirmar nueva contraseña" autoComplete="new-password" required value={confirm} onChange={(e) => setConfirm(e.currentTarget.value)} />
        <List size="xs" c="dimmed">{PASSWORD_RULES.map((r) => <List.Item key={r}>{r}</List.Item>)}</List>
        <Button type="submit" loading={busy}>Cambiar contraseña</Button>
      </Stack>
    </form>
  );
}

export function ChangePasswordPage() {
  const navigate = useNavigate();
  const user = useSession((s) => s.session?.user);
  return (
    <AuthShell title="Cambie su contraseña" subtitle={user?.mustChangePassword ? 'Por seguridad debe definir una contraseña propia antes de continuar.' : undefined}>
      <ChangePasswordForm onDone={() => navigate('/', { replace: true })} />
    </AuthShell>
  );
}
