import { useState } from 'react';
import { Alert, Badge, Button, Card, Group, Loader, Select, SimpleGrid, Stack, Text, Title } from '@mantine/core';
import { IconFileSpreadsheet, IconFileTypePdf } from '@tabler/icons-react';
import { useDebouncedValue } from '@mantine/hooks';
import { download, notifyError } from '@/api/client';
import { useReports, type ReportDef } from '@/lib/dashboard';
import { usePicker } from '@/lib/valuations';

const FORMAT = { pdf: { label: 'PDF', icon: IconFileTypePdf }, xlsx: { label: 'Excel', icon: IconFileSpreadsheet } } as const;

/** Catálogo de reportes: los de la empresa se descargan directo; los de una obra, para la obra elegida arriba. */
export function ReportsPage() {
  const q = useReports();
  const [search, setSearch] = useState('');
  const [debounced] = useDebouncedValue(search, 300);
  const [picked, setPicked] = useState<{ value: string; label: string } | null>(null);
  const picker = usePicker('DSH_REPORTS', picked && debounced === picked.label ? '' : debounced, 1);
  const project = picked?.value ?? null;
  const [busy, setBusy] = useState<string | null>(null);
  if (q.isLoading) return <Loader />;
  if (!q.data) return <Alert color="red">No se pudo cargar el catálogo.</Alert>;
  const groups = [...new Set(q.data.map((r) => r.group))];
  const options = (picker.data?.data ?? []).map((p) => ({ value: p.id, label: `${p.code} · ${p.name}` }));
  if (picked && !options.some((o) => o.value === picked.value)) options.unshift(picked);

  const get = async (r: ReportDef, format: string) => {
    const key = `${r.code}-${format}`;
    setBusy(key);
    try { await download(r.path.replace('{id}', project ?? ''), { ...r.params, format }); } catch (e) { notifyError(e, 'No se pudo descargar'); } finally { setBusy(null); }
  };

  return (
    <Stack>
      <div>
        <Title order={3}>Reportes</Title>
        <Text size="sm" c="dimmed">Los reportes de cada documento (carátula de una valuación, acta de modificación, reconsideración) se descargan desde el documento.</Text>
      </div>
      <Card withBorder radius="md" p="sm">
        <Select label="Obra para los reportes por obra" placeholder="Buscar por código, nombre o propietario" searchable clearable data={options} value={project}
          onChange={(v, o) => setPicked(v ? { value: v, label: o.label } : null)} searchValue={search} onSearchChange={setSearch} filter={({ options: o }) => o} nothingFoundMessage="Sin obras" maw={520} />
      </Card>
      {groups.map((g) => (
        <div key={g}>
          <Text fw={600} mb="xs">{g}</Text>
          <SimpleGrid cols={{ base: 1, md: 2, xl: 3 }}>
            {q.data.filter((r) => r.group === g).map((r) => {
              const blocked = r.scope === 'project' && !project;
              return (
                <Card key={r.code} withBorder radius="md" p="sm">
                  <Group justify="space-between" mb={4} wrap="nowrap">
                    <Text fw={600}>{r.name}</Text>
                    <Badge size="sm" variant="light" color={r.scope === 'company' ? 'ocre' : 'gray'}>{r.scope === 'company' ? 'Empresa' : 'Por obra'}</Badge>
                  </Group>
                  <Text size="sm" c="dimmed" mb="sm" style={{ flex: 1 }}>{r.description}</Text>
                  <Group gap="xs">
                    {r.formats.map((f) => {
                      const F = FORMAT[f];
                      return <Button key={f} size="xs" variant="default" leftSection={<F.icon size={14} />} disabled={blocked} loading={busy === `${r.code}-${f}`} onClick={() => get(r, f)}>{F.label}</Button>;
                    })}
                    {blocked && <Text size="xs" c="dimmed">Elija una obra</Text>}
                  </Group>
                </Card>
              );
            })}
          </SimpleGrid>
        </div>
      ))}
      {q.data.length === 0 && <Text c="dimmed">No tiene reportes disponibles.</Text>}
    </Stack>
  );
}
