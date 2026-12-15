import { useParams, Link } from 'react-router-dom';
import { Button, Center, Paper, Stack, Text, ThemeIcon, Title } from '@mantine/core';
import { IconClockHour4, IconMapOff } from '@tabler/icons-react';
import { useSession } from '@/store/session';

export function OfflineNotice({ title, message }: { title: string; message: string }) {
  return (
    <Center py={60}>
      <Paper withBorder p="xl" radius="lg" maw={480}>
        <Stack align="center" gap="sm">
          <ThemeIcon size={56} radius="xl" variant="light"><IconClockHour4 size={30} /></ThemeIcon>
          <Title order={3} ta="center">{title}</Title>
          <Text c="dimmed" ta="center">{message}</Text>
          <Button component={Link} to="/" variant="light">Ir al tablero</Button>
        </Stack>
      </Paper>
    </Center>
  );
}

export function OfflinePage() {
  const { code } = useParams();
  const mod = useSession((s) => s.session?.modules.find((m) => m.code === code));
  return <OfflineNotice title={mod?.name ?? 'Módulo'} message={mod?.offlineMessage ?? 'Este módulo todavía no está disponible.'} />;
}

export function NotFoundPage() {
  return (
    <Center py={60}><Stack align="center"><IconMapOff size={40} /><Title order={3}>Página no encontrada</Title><Button component={Link} to="/" variant="light">Volver</Button></Stack></Center>
  );
}
