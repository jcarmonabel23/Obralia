import { useMemo, useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ActionIcon, Button, Group, NumberInput, Paper, SegmentedControl, Select, Table, Text } from '@mantine/core';
import { useDebouncedValue } from '@mantine/hooks';
import { IconDeviceFloppy, IconPlus, IconTrash, IconX } from '@tabler/icons-react';
import type { InputType, ItemLine } from '@/api/types';
import { INPUT_TYPE_LABEL, num } from '@/lib/format';

export interface EditLine { input_id: string; quantity: number | string; waste_pct: number | string | null; depreciation: number | string | null; input: ItemLine['input'] }
export type LookupInput = ItemLine['input'] & { hint?: string };

/**
 * Editor de las líneas de un APU. `lookup` busca insumos; su `id` identifica la línea (`input_id`), así que
 * cada pantalla decide de dónde salen (base de precios, insumos de la obra o ambos).
 */
export function LinesEditor({ lines, setLines, lookupKey, lookup, onSave, onCancel }: {
  lines: EditLine[]; setLines: React.Dispatch<React.SetStateAction<EditLine[]>>; lookupKey: unknown[];
  lookup: (type: InputType, q: string) => Promise<LookupInput[]>; onSave: () => void; onCancel: () => void;
}) {
  const [type, setType] = useState<InputType>('MATERIAL');
  const [q, setQ] = useState('');
  const [dq] = useDebouncedValue(q, 300);
  const found = useQuery({
    queryKey: ['lookup-inputs', ...lookupKey, type, dq],
    queryFn: () => lookup(type, dq),
    enabled: dq.length >= 2,
  });
  const used = useMemo(() => new Set(lines.map((l) => l.input_id)), [lines]);
  const add = (id: string | null) => {
    const i = found.data?.find((x) => x.id === id);
    if (!i || used.has(i.id)) return;
    setLines((ls) => [...ls, { input_id: i.id, quantity: 1, waste_pct: null, depreciation: null, input: i }]);
    setQ('');
  };
  const upd = (idx: number, patch: Partial<EditLine>) => setLines((ls) => ls.map((l, i) => (i === idx ? { ...l, ...patch } : l)));
  return (
    <Paper withBorder radius="md" p="sm">
      <Group justify="space-between" mb="sm">
        <Text fw={600}>Insumos de la partida</Text>
        <Group gap="xs"><Button variant="default" size="xs" leftSection={<IconX size={14} />} onClick={onCancel}>Cancelar</Button><Button size="xs" leftSection={<IconDeviceFloppy size={14} />} onClick={onSave}>Guardar</Button></Group>
      </Group>
      <Group align="flex-end" gap="xs" mb="sm">
        <SegmentedControl size="xs" value={type} onChange={(v) => setType(v as InputType)} data={[{ value: 'MATERIAL', label: 'Material' }, { value: 'EQUIPMENT', label: 'Equipo' }, { value: 'LABOR', label: 'M. obra' }]} />
        <Select flex={1} miw={240} searchable placeholder="Buscar insumo por código o descripción (mín. 2 letras)…" leftSection={<IconPlus size={14} />}
          searchValue={q} onSearchChange={setQ} value={null} onChange={add} filter={({ options }) => options}
          data={(found.data ?? []).map((i) => ({ value: i.id, label: `${i.code} · ${i.description} (${i.unit_code ?? ''})${i.hint ? ` · ${i.hint}` : ''}`, disabled: used.has(i.id) }))}
          nothingFoundMessage={dq.length >= 2 ? 'Sin resultados' : 'Escriba para buscar'} comboboxProps={{ withinPortal: true }} />
      </Group>
      {(['MATERIAL', 'EQUIPMENT', 'LABOR'] as InputType[]).map((tp) => {
        const rows = lines.map((l, idx) => ({ l, idx })).filter(({ l }) => l.input.input_type === tp);
        if (!rows.length) return null;
        return (
          <div key={tp}>
            <Text size="sm" fw={600} mt="xs">{INPUT_TYPE_LABEL[tp]}</Text>
            <Table.ScrollContainer minWidth={560}>
              <Table fz="sm">
                <Table.Tbody>
                  {rows.map(({ l, idx }) => (
                    <Table.Tr key={l.input_id}>
                      <Table.Td className="mono" w={110}>{l.input.code}</Table.Td>
                      <Table.Td>{l.input.description}</Table.Td>
                      <Table.Td w={120}><NumberInput size="xs" aria-label="Cantidad" value={l.quantity} onChange={(v) => upd(idx, { quantity: v })} decimalScale={6} decimalSeparator="," min={0} /></Table.Td>
                      {tp === 'MATERIAL' && <Table.Td w={110}><NumberInput size="xs" aria-label="Desperdicio %" placeholder={`${num(l.input.waste_pct, 2)} %`} value={l.waste_pct ?? ''} onChange={(v) => upd(idx, { waste_pct: v === '' ? null : v })} decimalSeparator="," min={0} /></Table.Td>}
                      {tp === 'EQUIPMENT' && <Table.Td w={110}><NumberInput size="xs" aria-label="Depreciación" placeholder={num(l.input.depreciation, 4)} value={l.depreciation ?? ''} onChange={(v) => upd(idx, { depreciation: v === '' ? null : v })} decimalScale={6} decimalSeparator="," min={0} /></Table.Td>}
                      {tp === 'LABOR' && <Table.Td w={110} />}
                      <Table.Td w={40}><ActionIcon variant="subtle" color="red" onClick={() => setLines((ls) => ls.filter((_, i) => i !== idx))} aria-label="Quitar"><IconTrash size={14} /></ActionIcon></Table.Td>
                    </Table.Tr>
                  ))}
                </Table.Tbody>
              </Table>
            </Table.ScrollContainer>
          </div>
        );
      })}
      {lines.length === 0 && <Text c="dimmed" size="sm">La partida no tiene insumos. Búsquelos arriba para agregarlos.</Text>}
      <Text size="xs" c="dimmed" mt="sm">Desperdicio y depreciación vacíos usan el valor del insumo.</Text>
    </Paper>
  );
}
