import { useState } from 'react';
import { Link } from 'react-router-dom';
import { Alert, Badge, Button, Card, Group, Loader, SegmentedControl, Stack, Text, ThemeIcon, Title } from '@mantine/core';
import { IconAlertOctagon, IconAlertTriangle, IconArrowRight, IconCircleCheck, IconInfoCircle } from '@tabler/icons-react';
import { date } from '@/lib/format';
import { LEVEL, useAlerts, type AlertLevel } from '@/lib/dashboard';

const ICON: Record<AlertLevel, typeof IconInfoCircle> = { critical: IconAlertOctagon, warning: IconAlertTriangle, info: IconInfoCircle };

/** Alertas del usuario: documentos por aprobar o devueltos, obras atrasadas o vencidas y tasas. Se calculan al abrir. */
export function AlertsPage() {
  const q = useAlerts();
  const [level, setLevel] = useState<'all' | AlertLevel>('all');
  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">No se pudieron cargar las alertas.</Alert>;
  const { alerts, counts } = q.data;
  const list = level === 'all' ? alerts : alerts.filter((a) => a.level === level);

  return (
    <Stack>
      <Group justify="space-between">
        <div>
          <Title order={3}>Alertas</Title>
          <Text size="sm" c="dimmed">Lo que requiere su atención en las obras a su alcance. Se actualizan cada cinco minutos.</Text>
        </div>
        <SegmentedControl value={level} onChange={(v) => setLevel(v as 'all' | AlertLevel)} data={[
          { value: 'all', label: `Todas (${alerts.length})` },
          ...(['critical', 'warning', 'info'] as const).map((l) => ({ value: l, label: `${LEVEL[l].plural} (${counts[l]})` })),
        ]} />
      </Group>
      {list.length === 0 && (
        <Card withBorder radius="md"><Group gap="sm"><ThemeIcon color="teal" variant="light"><IconCircleCheck size={18} /></ThemeIcon><Text>Sin alertas{level !== 'all' && ' de este nivel'}.</Text></Group></Card>
      )}
      {list.map((a, i) => {
        const Icon = ICON[a.level];
        return (
          <Card key={i} withBorder radius="md" p="sm">
            <Group justify="space-between" wrap="nowrap" align="flex-start">
              <Group gap="sm" wrap="nowrap" align="flex-start">
                <ThemeIcon color={LEVEL[a.level].color} variant="light" size="lg"><Icon size={18} /></ThemeIcon>
                <div>
                  <Group gap={6}>
                    <Text fw={600}>{a.title}</Text>
                    <Badge size="sm" variant="light" color={LEVEL[a.level].color}>{LEVEL[a.level].label}</Badge>
                    {a.project && <Badge size="sm" variant="outline" color="gray">{a.project.code}</Badge>}
                  </Group>
                  {a.project && <Text size="xs" c="dimmed">{a.project.name}</Text>}
                  {a.message && <Text size="sm" mt={2}>{a.message}</Text>}
                  <Text size="xs" c="dimmed" mt={2}>{date(a.date)}</Text>
                </div>
              </Group>
              <Button component={Link} to={a.link} size="xs" variant="light" rightSection={<IconArrowRight size={14} />}>Abrir</Button>
            </Group>
          </Card>
        );
      })}
    </Stack>
  );
}
