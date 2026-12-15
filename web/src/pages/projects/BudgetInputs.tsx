import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { ActionIcon, Alert, Button, Group, Loader, Modal, SegmentedControl, SimpleGrid, Paper, Table, Text, TextInput } from '@mantine/core';
import { IconPencil, IconPlus, IconTrash } from '@tabler/icons-react';
import { ApiError, del, get, notifyError, notifyOk, post, put } from '@/api/client';
import type { InputType, Project, ProjectInputRow, ProjectInputs } from '@/api/types';
import { Fields, type Field } from '@/components/Fields';
import { CURRENCY_OPTIONS, INPUT_TYPE_OPTIONS } from '@/lib/catalogs';
import { INPUT_TYPE_LABEL, money, num } from '@/lib/format';
import { useProjectCatalogs, useRefreshBudget } from '@/lib/projects';

/** Explosión de insumos: cantidades, costo e incidencia de cada insumo, con su precio propio en la obra. */
export function BudgetInputs({ project: p, edit }: { project: Project; edit: boolean }) {
  const refresh = useRefreshBudget(p.id);
  const units = (useProjectCatalogs().data?.units ?? []).map((u) => ({ value: u.code, label: u.code }));
  const [type, setType] = useState<'ALL' | InputType>('ALL');
  const [term, setTerm] = useState('');
  const [byCost, setByCost] = useState('code');
  const [form, setForm] = useState<{ row: ProjectInputRow | null; values: Record<string, any> } | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const q = useQuery({ queryKey: ['budget-inputs', p.id], queryFn: () => get<ProjectInputs>(`/projects/${p.id}/budget/inputs`) });

  if (q.error) return <Alert color="orange">{q.error instanceof ApiError ? q.error.message : 'No se pudieron cargar los insumos.'}</Alert>;
  if (!q.data) return <Loader />;
  const t = term.trim().toLowerCase();
  let rows = q.data.data.filter((r) => (type === 'ALL' || r.input_type === type) && (!t || `${r.code} ${r.description}`.toLowerCase().includes(t)));
  if (byCost === 'cost') rows = [...rows].sort((a, b) => Number(b.total) - Number(a.total));

  const open = (row: ProjectInputRow | null) => {
    setErrors({});
    setForm({ row, values: row ? { ...row, price: Number(row.price), waste_pct: Number(row.waste_pct), depreciation: Number(row.depreciation) } : { input_type: type === 'ALL' ? 'MATERIAL' : type, currency_code: p.currency_code, price: 0, waste_pct: 0, depreciation: 1 } });
  };
  const fields: Field[] = [
    { name: 'input_type', label: 'Tipo', type: 'select', options: INPUT_TYPE_OPTIONS, required: true, disabledOnEdit: true },
    { name: 'code', label: 'Código', required: true, upper: true },
    { name: 'description', label: 'Descripción', type: 'textarea', required: true },
    { name: 'unit_code', label: 'Unidad', type: 'select', options: units, hidden: (v) => v.input_type !== 'MATERIAL' },
    { name: 'price', label: 'Precio (salario diario en mano de obra)', type: 'number', min: 0, decimals: 6, required: true },
    { name: 'currency_code', label: 'Moneda', type: 'select', options: CURRENCY_OPTIONS, required: true },
    { name: 'waste_pct', label: 'Desperdicio %', type: 'number', min: 0, hidden: (v) => v.input_type !== 'MATERIAL' },
    { name: 'depreciation', label: 'Depreciación por día (factor)', type: 'number', decimals: 6, min: 0, hidden: (v) => v.input_type !== 'EQUIPMENT' },
  ];
  const save = async () => {
    const { row, values: v } = form!;
    const body = { code: v.code, description: v.description, unit_code: v.unit_code ?? null, price: v.price, currency_code: v.currency_code, waste_pct: v.waste_pct ?? 0, depreciation: v.depreciation ?? 0 };
    try {
      if (row) {
        const r = await put<{ changed: number }>(`/projects/${p.id}/budget/inputs/${row.id}`, body);
        notifyOk(`Insumo guardado. ${r.changed} partida(s) recalculada(s).`);
      } else {
        await post(`/projects/${p.id}/budget/inputs`, { ...body, input_type: v.input_type });
        notifyOk('Insumo creado. Ya puede usarlo en los análisis de esta obra.');
      }
      setForm(null);
      await refresh();
    } catch (e) { if (e instanceof ApiError) setErrors(e.fieldErrors); notifyError(e); }
  };
  const remove = async (r: ProjectInputRow) => {
    try { await del(`/projects/${p.id}/budget/inputs/${r.id}`); notifyOk('Insumo eliminado.'); await refresh(); } catch (e) { notifyError(e); }
  };

  return (
    <>
      <SimpleGrid cols={{ base: 2, sm: 4 }} mb="sm">
        {(['MATERIAL', 'EQUIPMENT', 'LABOR', 'ALL'] as const).map((k) => (
          <Paper key={k} withBorder radius="md" p="sm"><Text size="xs" c="dimmed">{k === 'ALL' ? 'Total insumos' : INPUT_TYPE_LABEL[k]}</Text><Text fw={600}>{money(q.data.totals[k], p.currency_code)}</Text></Paper>
        ))}
      </SimpleGrid>
      <Group mb="sm" gap="sm">
        <SegmentedControl value={type} onChange={(v) => setType(v as typeof type)} data={[{ value: 'ALL', label: 'Todos' }, { value: 'MATERIAL', label: 'Materiales' }, { value: 'EQUIPMENT', label: 'Equipos' }, { value: 'LABOR', label: 'Mano de obra' }]} />
        <SegmentedControl value={byCost} onChange={setByCost} data={[{ value: 'code', label: 'Por código' }, { value: 'cost', label: 'Por costo' }]} />
        <TextInput placeholder="Filtrar…" value={term} onChange={(e) => setTerm(e.currentTarget.value)} w={200} />
        {edit && <Button variant="light" leftSection={<IconPlus size={16} />} onClick={() => open(null)}>Insumo propio</Button>}
      </Group>
      <Paper withBorder radius="md">
        <Table.ScrollContainer minWidth={860}>
          <Table fz="sm" striped highlightOnHover>
            <Table.Thead><Table.Tr>
              <Table.Th w={120}>Código</Table.Th><Table.Th>Descripción</Table.Th><Table.Th w={60}>Und</Table.Th><Table.Th className="num">Cantidad</Table.Th><Table.Th className="num">Precio</Table.Th>
              <Table.Th className="num">Total {p.currency_code === 'USD' ? 'US$' : 'Bs.'}</Table.Th><Table.Th className="num">Incid.</Table.Th><Table.Th className="num">Partidas</Table.Th>{edit && <Table.Th w={70} />}
            </Table.Tr></Table.Thead>
            <Table.Tbody>
              {rows.map((r) => (
                <Table.Tr key={r.id}>
                  <Table.Td className="mono">{r.code}</Table.Td><Table.Td>{r.description}</Table.Td><Table.Td>{r.input_type === 'MATERIAL' ? r.unit_code : 'día'}</Table.Td>
                  <Table.Td className="num">{num(r.quantity, 2)}</Table.Td><Table.Td className="num">{money(r.price, r.currency_code)}</Table.Td><Table.Td className="num">{num(r.total, 2)}</Table.Td>
                  <Table.Td className="num">{num(r.incidence, 2)} %</Table.Td><Table.Td className="num">{r.uses}</Table.Td>
                  {edit && (
                    <Table.Td><Group gap={2} wrap="nowrap" justify="flex-end">
                      <ActionIcon variant="subtle" onClick={() => open(r)} aria-label={`Editar ${r.code}`}><IconPencil size={16} /></ActionIcon>
                      {r.uses === 0 && <ActionIcon variant="subtle" color="red" onClick={() => remove(r)} aria-label={`Eliminar ${r.code}`}><IconTrash size={16} /></ActionIcon>}
                    </Group></Table.Td>
                  )}
                </Table.Tr>
              ))}
            </Table.Tbody>
          </Table>
        </Table.ScrollContainer>
        {rows.length === 0 && <Text c="dimmed" ta="center" p="lg">Sin insumos.</Text>}
      </Paper>
      <Text size="xs" c="dimmed" mt="xs">Cantidades para ejecutar toda la obra. Los materiales incluyen desperdicio; equipos y mano de obra van en días. La mano de obra va a salario base, sin prestaciones ni bonos.</Text>
      <Modal opened={!!form} onClose={() => setForm(null)} title={form?.row ? `Insumo ${form.row.code} en esta obra` : 'Nuevo insumo de la obra'} size="lg">
        {form && <Fields fields={fields} values={form.values} errors={errors} editing={!!form.row} onChange={(n, v) => setForm((f) => f && { ...f, values: { ...f.values, [n]: v } })} />}
        <Text size="xs" c="dimmed" mt="sm">El cambio solo afecta a esta obra; la base de precios queda igual.</Text>
        <Group justify="flex-end" mt="md"><Button variant="default" onClick={() => setForm(null)}>Cancelar</Button><Button onClick={save}>Guardar</Button></Group>
      </Modal>
    </>
  );
}
