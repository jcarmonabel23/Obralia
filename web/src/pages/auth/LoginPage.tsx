import { useState } from 'react';
import { Navigate, useLocation, useNavigate } from 'react-router-dom';
import { Alert, Anchor, Button, Group, Modal, PasswordInput, PinInput, Stack, Text, TextInput } from '@mantine/core';
import { IconAlertCircle, IconMail } from '@tabler/icons-react';
import { ApiError, post } from '@/api/client';
import type { SessionPayload } from '@/api/types';
import { useSession } from '@/store/session';
import { AuthShell } from './AuthShell';

export function LoginPage() {
  const { session, setSession } = useSession();
  const navigate = useNavigate();
  const from = (useLocation().state as { from?: string } | null)?.from ?? '/';
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [challenge, setChallenge] = useState<{ id: string; to: string } | null>(null);
  const [code, setCode] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [forgot, setForgot] = useState(false);

  if (session) return <Navigate to={session.user.mustChangePassword ? '/cambiar-clave' : from} replace />;

  const login = async (e: React.FormEvent) => {
    e.preventDefault();
    setBusy(true); setError(null);
    try {
      const r = await post<{ challenge: string; emailHint?: string }>('/auth/login', { email, password });
      setChallenge({ id: r.challenge, to: r.emailHint ?? email });
      setCode('');
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'No se pudo conectar con el servidor.');
    } finally { setBusy(false); }
  };
  const verify = async (value = code) => {
    if (!challenge || value.length !== 6) return;
    setBusy(true); setError(null);
    try {
      const s = await post<SessionPayload>('/auth/otp/verify', { challenge: challenge.id, code: value });
      setSession(s, s.accessToken ?? null);
      navigate(s.user.mustChangePassword ? '/cambiar-clave' : from, { replace: true });
    } catch (err) {
      setError(err instanceof ApiError ? err.message : 'Código inválido.');
      setCode('');
    } finally { setBusy(false); }
  };

  return (
    <AuthShell title={challenge ? 'Verificación' : 'Ingresar'} subtitle={challenge ? `Enviamos un código de 6 dígitos a ${challenge.to}. Vence en 5 minutos.` : 'Use su correo y contraseña. Le enviaremos un código de verificación.'}>
      {error && <Alert color="red" icon={<IconAlertCircle size={16} />} mb="md">{error}</Alert>}
      {!challenge ? (
        <form onSubmit={login}>
          <Stack>
            <TextInput label="Correo" type="email" autoComplete="username" required value={email} onChange={(e) => setEmail(e.currentTarget.value)} leftSection={<IconMail size={16} />} />
            <PasswordInput label="Contraseña" autoComplete="current-password" required value={password} onChange={(e) => setPassword(e.currentTarget.value)} />
            <Button type="submit" loading={busy} fullWidth>Continuar</Button>
            <Anchor size="sm" ta="center" component="button" type="button" onClick={() => setForgot(true)}>¿Olvidó su contraseña?</Anchor>
          </Stack>
        </form>
      ) : (
        <Stack align="center">
          <PinInput length={6} type="number" oneTimeCode autoFocus value={code} onChange={setCode} onComplete={verify} disabled={busy} size="lg" />
          <Button fullWidth loading={busy} disabled={code.length !== 6} onClick={() => verify()}>Verificar</Button>
          <Group gap="xs"><Text size="sm" c="dimmed">¿No llegó?</Text><Anchor size="sm" component="button" onClick={() => { setChallenge(null); setError(null); }}>Volver a intentar</Anchor></Group>
        </Stack>
      )}
      <ForgotModal opened={forgot} onClose={() => setForgot(false)} initialEmail={email} />
    </AuthShell>
  );
}

function ForgotModal({ opened, onClose, initialEmail }: { opened: boolean; onClose: () => void; initialEmail: string }) {
  const [email, setEmail] = useState(initialEmail);
  const [msg, setMsg] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const send = async () => {
    setBusy(true);
    try { const r = await post<{ message: string }>('/auth/forgot-password', { email }); setMsg(r.message); } catch (e) { setMsg(e instanceof ApiError ? e.message : 'Error'); } finally { setBusy(false); }
  };
  return (
    <Modal opened={opened} onClose={() => { setMsg(null); onClose(); }} title="Recuperar acceso">
      {msg ? <Alert color="teal">{msg}</Alert> : (
        <Stack>
          <Text size="sm">Le enviaremos una contraseña temporal; al ingresar deberá cambiarla.</Text>
          <TextInput label="Correo" type="email" value={email} onChange={(e) => setEmail(e.currentTarget.value)} />
          <Button loading={busy} onClick={send} disabled={!email}>Enviar</Button>
        </Stack>
      )}
    </Modal>
  );
}
