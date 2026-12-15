import { Box, Center, Group, Paper, Stack, Text, Title } from '@mantine/core';
import { IconBuildingFactory2 } from '@tabler/icons-react';

export function AuthShell({ title, subtitle, children }: { title: string; subtitle?: string; children: React.ReactNode }) {
  return (
    <Center mih="100vh" p="md" style={{ background: 'linear-gradient(135deg, #fff4ec 0%, #f6f5f3 55%, #e9e7e3 100%)' }}>
      <Stack w="100%" maw={420} gap="lg">
        <Group gap={10} justify="center">
          <Box w={40} h={40} bg="ocre.7" style={{ borderRadius: 10, display: 'grid', placeItems: 'center', color: 'white' }}><IconBuildingFactory2 size={24} /></Box>
          <Stack gap={0}><Title order={2} c="dark.7">Obralia</Title><Text size="xs" c="dimmed">Control de obras · presupuestos · APU</Text></Stack>
        </Group>
        <Paper withBorder shadow="sm" p="xl" radius="lg">
          <Title order={3} mb={4}>{title}</Title>
          {subtitle && <Text size="sm" c="dimmed" mb="md">{subtitle}</Text>}
          {children}
        </Paper>
      </Stack>
    </Center>
  );
}
