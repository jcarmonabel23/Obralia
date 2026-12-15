import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ActionIcon, Button, Drawer, Group, Modal, NumberInput, Select, Stack, Table, Tabs, Text, Tooltip } from '@mantine/core';
import { IconHistory, IconPercentage } from '@tabler/icons-react';
import { CrudPage } from '@/components/CrudPage';
import { BookSelect } from '@/components/BookSelect';
import { get, notifyError, notifyOk, post } from '@/api/client';
import type { Input, InputType } from '@/api/types';
import { CURRENCY_OPTIONS, useCatalogs } from '@/lib/catalogs';
import { date, dateTime, INPUT_TYPE_LABEL, money, num, useMoney } from '@/lib/format';
import { useCan } from '@/store/session';

export function InputsPage() {
  const [book, setBook] = useState<string | null>(null);
  const [type, setType] = useState<InputType>('MATERIAL');
  const [family, setFamily] = useState<string | null>(null);
  const [history, setHistory] = useState<Input | null>(null);
  const [adjust, setAdjust] = useState(false);
  const cats = useCatalogs().data;
  const m = useMoney();
  const can = useCan();
  const families = (cats?.families ?? []).filter((f) => f.input_type === type).map((f) => ({ value: f.id, label: `${f.code} · ${f.name}` }));
  const units = (cats?.units ?? []).map((u) => ({ value: u.code, label: u.code === u.name ? u.code : `${u.code} – ${u.name}` }));

  return (
    <>
      <Tabs value={type} onChange={(v) => { setType(v as InputType); setFamily(null); }} mb="sm">
        <Tabs.List>{(Object.keys(INPUT_TYPE_LABEL) as InputType[]).map((t) => <Tabs.Tab key={t} value={t}>{INPUT_TYPE_LABEL[t]}</Tabs.Tab>)}</Tabs.List>
      </Tabs>
      {book && (
        <CrudPage<Input>
          title={`Insumos · ${INPUT_TYPE_LABEL[type]}`} entity="Insumo" module="PRC_INPUTS" path="/prices/inputs"
          subtitle={`Precios mostrados en ${m.currency === 'USD' ? 'dólares' : 'bolívares'} con tasa ${m.rateType === 'BCV' ? 'BCV' : 'paralela'}; el precio original se conserva en su moneda.`}
          params={{ price_book_id: book, input_type: type, family_id: family ?? undefined, sort: 'code' }}
          filters={<>
            <BookSelect value={book} onChange={setBook} />
            <Select label="Familia" placeholder="Todas" w={{ base: '100%', sm: 280 }} data={families} value={family} onChange={setFamily} clearable searchable comboboxProps={{ withinPortal: true }} />
          </>}
          headerActions={can('PRC_INPUTS', 'edit') && <Button variant="light" leftSection={<IconPercentage size={16} />} onClick={() => setAdjust(true)}>Ajustar precios</Button>}
          columns={[
            { key: 'code', label: 'Código', width: 120, render: (r) => <span className="mono">{r.code}</span> },
            { key: 'description', label: 'Descripción' },
            { key: 'unit_code', label: 'Unidad', width: 70 },
            { key: 'family_name', label: 'Familia', visibleFrom: 'lg', render: (r) => <Text size="xs" c="dimmed" lineClamp={1}>{r.family_name ?? '—'}</Text> },
            ...(type === 'MATERIAL' ? [{ key: 'waste_pct', label: 'Desp. %', numeric: true, width: 70, render: (r: Input) => num(r.waste_pct, 2) }] : []),
            ...(type === 'EQUIPMENT' ? [{ key: 'depreciation', label: 'Deprec.', numeric: true, width: 80, render: (r: Input) => num(r.depreciation, 4) }] : []),
            { key: 'price', label: type === 'LABOR' ? 'Salario/día' : 'Precio', numeric: true, width: 140,
              render: (r) => <Tooltip label={`Original: ${money(r.price, r.currency_code, 4)} · ${m.other(r.price, r.currency_code)}`}><span>{m.fmt(r.price, r.currency_code)}</span></Tooltip> },
            { key: 'price_date', label: 'Fecha', width: 95, render: (r) => date(r.price_date), visibleFrom: 'md' },
            { key: 'uses_count', label: 'Usos', numeric: true, width: 60, visibleFrom: 'md' },
          ]}
          rowActions={(r) => <Tooltip label="Historial de precios"><ActionIcon variant="subtle" color="gray" onClick={() => setHistory(r)} aria-label="Historial"><IconHistory size={16} /></ActionIcon></Tooltip>}
          fields={[
            { name: 'code', label: 'Código', required: true, upper: true },
            { name: 'unit_code', label: 'Unidad', type: 'select', options: units },
            { name: 'description', label: 'Descripción', required: true, type: 'textarea' },
            { name: 'family_id', label: 'Familia', type: 'select', options: families, span: 2 },
            { name: 'price', label: type === 'LABOR' ? 'Salario diario' : 'Precio / costo', type: 'number', required: true, min: 0 },
            { name: 'currency_code', label: 'Moneda', type: 'select', required: true, options: CURRENCY_OPTIONS },
            { name: 'waste_pct', label: 'Desperdicio %', type: 'number', decimals: 2, min: 0, hidden: () => type !== 'MATERIAL' },
            { name: 'depreciation', label: 'Depreciación (factor por día)', type: 'number', decimals: 6, min: 0, hidden: () => type !== 'EQUIPMENT', description: 'Ej.: 0,0015 = 0,15 % del costo por día' },
            { name: 'price_date', label: 'Fecha del precio', type: 'date' },
            { name: 'supplier', label: 'Proveedor', hidden: () => type === 'LABOR' },
            { name: 'is_imported', label: 'Importado', type: 'switch', hidden: () => type === 'LABOR' },
            { name: 'is_active', label: 'Activo', type: 'switch' },
          ]}
          defaults={{ currency_code: cats?.priceBooks.find((b) => b.id === book)?.currency_code ?? 'USD', is_active: true, waste_pct: 0, depreciation: type === 'EQUIPMENT' ? 0.001 : 0, price_date: new Date().toISOString().slice(0, 10) }}
          fromForm={(v, editing) => ({ ...v, price_book_id: editing?.price_book_id ?? book, input_type: editing?.input_type ?? type })}
        />
      )}
      {!book && <BookSelect value={book} onChange={setBook} />}
      <Drawer opened={!!history} onClose={() => setHistory(null)} position="right" size="md" title={history ? `Historial · ${history.code}` : ''}>
        {history && <PriceHistory input={history} />}
      </Drawer>
      <AdjustModal opened={adjust} onClose={() => setAdjust(false)} book={book} type={type} family={family} />
    </>
  );
}

function PriceHistory({ input }: { input: Input }) {
  const q = useQuery({ queryKey: ['input-history', input.id], queryFn: () => get<{ data: { id: string; price: string; currency_code: 'USD' | 'VES'; price_date: string | null; created_at: string }[] }>(`/prices/inputs/${input.id}/history`) });
  return (
    <Stack>
      <Text size="sm">{input.description}</Text>
      <Text size="sm">Precio actual: <b>{money(input.price, input.currency_code, 4)}</b></Text>
      <Table striped>
        <Table.Thead><Table.Tr><Table.Th>Registrado</Table.Th><Table.Th>Fecha precio</Table.Th><Table.Th className="num">Precio anterior</Table.Th></Table.Tr></Table.Thead>
        <Table.Tbody>
          {q.data?.data.map((h) => <Table.Tr key={h.id}><Table.Td>{dateTime(h.created_at)}</Table.Td><Table.Td>{date(h.price_date)}</Table.Td><Table.Td className="num">{money(h.price, h.currency_code, 4)}</Table.Td></Table.Tr>)}
        </Table.Tbody>
      </Table>
      {q.data?.data.length === 0 && <Text c="dimmed" size="sm">Sin cambios de precio registrados.</Text>}
    </Stack>
  );
}

function AdjustModal({ opened, onClose, book, type, family }: { opened: boolean; onClose: () => void; book: string | null; type: InputType; family: string | null }) {
  const [pct, setPct] = useState<number | string>(10);
  const [busy, setBusy] = useState(false);
  const qc = useQueryClient();
  const run = async () => {
    setBusy(true);
    try {
      const r = await post<{ updated: number }>('/prices/inputs/adjust', { price_book_id: book, input_type: type, family_id: family, percent: Number(pct) });
      notifyOk(`${r.updated} precio(s) ajustado(s). El precio anterior quedó en el historial.`);
      qc.invalidateQueries({ queryKey: ['/prices/inputs'] });
      onClose();
    } catch (e) { notifyError(e); } finally { setBusy(false); }
  };
  return (
    <Modal opened={opened} onClose={onClose} title="Ajuste porcentual de precios">
      <Stack>
        <Text size="sm">Se aplicará a todos los insumos de tipo <b>{INPUT_TYPE_LABEL[type].toLowerCase()}</b> de la base seleccionada{family ? ' y de la familia filtrada' : ''}.</Text>
        <NumberInput label="Porcentaje (negativo para rebajar)" value={pct} onChange={setPct} decimalScale={2} decimalSeparator="," min={-90} max={1000} suffix=" %" />
        <Group justify="flex-end"><Button variant="default" onClick={onClose}>Cancelar</Button><Button loading={busy} onClick={run} disabled={!Number(pct)}>Aplicar</Button></Group>
      </Stack>
    </Modal>
  );
}
