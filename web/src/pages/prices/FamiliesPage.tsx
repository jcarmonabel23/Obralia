import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ActionIcon, Badge, Button, Drawer, Group, NumberInput, SegmentedControl, Stack, Table, Text, Tooltip, ScrollArea } from '@mantine/core';
import { IconChartLine, IconTrash } from '@tabler/icons-react';
import { CrudPage } from '@/components/CrudPage';
import { del, get, notifyError, notifyOk, put } from '@/api/client';
import type { InputType } from '@/api/types';
import { INPUT_TYPE_OPTIONS } from '@/lib/catalogs';
import { num } from '@/lib/format';
import { useCan } from '@/store/session';

interface Family { id: string; input_type: InputType; code: string; name: string; reference: string | null; is_active: boolean; indexes_count: number; inputs_count: number }
const MONTHS = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];

export function FamiliesPage() {
  const [type, setType] = useState<InputType>('MATERIAL');
  const [fam, setFam] = useState<Family | null>(null);
  return (
    <>
      <CrudPage<Family>
        title="Familias e índices" entity="Familia" module="PRC_FAMILIES" path="/prices/families" params={{ input_type: type }} perPage={50}
        subtitle="Agrupan los insumos para la fórmula polinómica; cada familia lleva su serie mensual de índices (BCV/INE)."
        filters={<SegmentedControl value={type} onChange={(v) => setType(v as InputType)} data={INPUT_TYPE_OPTIONS} />}
        columns={[
          { key: 'code', label: 'Código', width: 90, render: (r) => <b>{r.code}</b> },
          { key: 'name', label: 'Nombre' },
          { key: 'reference', label: 'Referencia', width: 120, visibleFrom: 'md' },
          { key: 'inputs_count', label: 'Insumos', numeric: true, render: (r) => num(r.inputs_count, 0) },
          { key: 'indexes_count', label: 'Índices', numeric: true, render: (r) => num(r.indexes_count, 0) },
        ]}
        rowActions={(r) => <Tooltip label="Índices"><ActionIcon variant="subtle" onClick={() => setFam(r)} aria-label="Índices"><IconChartLine size={16} /></ActionIcon></Tooltip>}
        onRowClick={setFam}
        fields={[
          { name: 'input_type', label: 'Tipo', type: 'select', required: true, options: INPUT_TYPE_OPTIONS, disabledOnEdit: true },
          { name: 'code', label: 'Código', required: true, upper: true },
          { name: 'name', label: 'Nombre', required: true, span: 2 },
          { name: 'reference', label: 'Referencia (serie BCV/INE)' },
          { name: 'is_active', label: 'Activa', type: 'switch' },
        ]}
        defaults={{ input_type: type, is_active: true }}
      />
      <Drawer opened={!!fam} onClose={() => setFam(null)} position="right" size="md" title={fam ? `${fam.code} · ${fam.name}` : ''}>
        {fam && <Indexes family={fam} />}
      </Drawer>
    </>
  );
}

function Indexes({ family }: { family: Family }) {
  const can = useCan();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['family-indexes', family.id], queryFn: () => get<{ data: { id: string; year: number; month: number; value: string; source: string }[] }>(`/prices/families/${family.id}/indexes`) });
  const now = new Date();
  const [year, setYear] = useState<number | string>(now.getFullYear());
  const [month, setMonth] = useState<number | string>(now.getMonth() + 1);
  const [value, setValue] = useState<number | string>('');
  const edit = can('PRC_FAMILIES', 'edit');
  const save = async () => {
    try {
      await put(`/prices/families/${family.id}/indexes`, { indexes: [{ year: Number(year), month: Number(month), value: Number(value) }] });
      notifyOk('Índice guardado.'); setValue('');
      qc.invalidateQueries({ queryKey: ['family-indexes', family.id] }); qc.invalidateQueries({ queryKey: ['/prices/families'] });
    } catch (e) { notifyError(e); }
  };
  const remove = async (id: string) => {
    try { await del(`/prices/families/${family.id}/indexes/${id}`); qc.invalidateQueries({ queryKey: ['family-indexes', family.id] }); } catch (e) { notifyError(e); }
  };
  return (
    <Stack>
      {edit && (
        <Group align="flex-end" gap="xs">
          <NumberInput label="Año" w={90} value={year} onChange={setYear} min={1950} max={2100} />
          <NumberInput label="Mes" w={70} value={month} onChange={setMonth} min={1} max={12} />
          <NumberInput label="Índice" w={130} value={value} onChange={setValue} decimalScale={4} decimalSeparator="," thousandSeparator="." min={0} />
          <Button onClick={save} disabled={!value}>Guardar</Button>
        </Group>
      )}
      <Text size="xs" c="dimmed">{q.data?.data.length ?? 0} índices registrados (más recientes primero).</Text>
      <ScrollArea h="70vh">
        <Table striped>
          <Table.Thead><Table.Tr><Table.Th>Período</Table.Th><Table.Th className="num">Índice</Table.Th><Table.Th>Fuente</Table.Th><Table.Th /></Table.Tr></Table.Thead>
          <Table.Tbody>
            {q.data?.data.map((i) => (
              <Table.Tr key={i.id}>
                <Table.Td>{MONTHS[i.month - 1]} {i.year}</Table.Td>
                <Table.Td className="num">{num(i.value, 4)}</Table.Td>
                <Table.Td><Badge size="xs" color={i.source === 'MANUAL' ? 'blue' : 'grape'}>{i.source}</Badge></Table.Td>
                <Table.Td>{edit && <ActionIcon size="sm" variant="subtle" color="red" onClick={() => remove(i.id)} aria-label="Eliminar"><IconTrash size={14} /></ActionIcon>}</Table.Td>
              </Table.Tr>
            ))}
          </Table.Tbody>
        </Table>
      </ScrollArea>
    </Stack>
  );
}
