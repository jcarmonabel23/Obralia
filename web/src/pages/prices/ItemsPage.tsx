import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { ActionIcon, Text, Tooltip } from '@mantine/core';
import { IconCalculator } from '@tabler/icons-react';
import { CrudPage } from '@/components/CrudPage';
import { BookSelect } from '@/components/BookSelect';
import type { ItemTemplate } from '@/api/types';
import { useCatalogs } from '@/lib/catalogs';
import { num, useMoney } from '@/lib/format';

export const itemFields = (units: { value: string; label: string }[]) => [
  { name: 'code', label: 'Código', required: true, upper: true },
  { name: 'covenin_code', label: 'Código COVENIN', upper: true },
  { name: 'description', label: 'Descripción', required: true, type: 'textarea' as const },
  { name: 'unit_code', label: 'Unidad', type: 'select' as const, options: units },
  { name: 'yield', label: 'Rendimiento (unidades por día)', type: 'number' as const, required: true, min: 0, decimals: 4 },
  { name: 'notes', label: 'Notas', type: 'textarea' as const },
  { name: 'is_active', label: 'Activa', type: 'switch' as const },
];

export function ItemsPage() {
  const [book, setBook] = useState<string | null>(null);
  const nav = useNavigate();
  const cats = useCatalogs().data;
  const m = useMoney();
  const bookCur = cats?.priceBooks.find((b) => b.id === book)?.currency_code ?? 'USD';
  const units = (cats?.units ?? []).map((u) => ({ value: u.code, label: u.code }));
  if (!book) return <BookSelect value={book} onChange={setBook} />;
  return (
    <CrudPage<ItemTemplate>
      title="Partidas y análisis de precios (APU)" entity="Partida" module="PRC_ITEMS" path="/prices/items"
      subtitle="Abra una partida para ver su APU calculado en US$ o Bs. con la tasa BCV o paralela."
      params={{ price_book_id: book }}
      filters={<BookSelect value={book} onChange={setBook} />}
      onRowClick={(r) => nav(`/precios/partidas/${r.id}`)}
      columns={[
        { key: 'code', label: 'Código', width: 120, render: (r) => <span className="mono">{r.code}</span> },
        { key: 'covenin_code', label: 'COVENIN', width: 120, visibleFrom: 'md', render: (r) => <span className="mono">{r.covenin_code ?? '—'}</span> },
        { key: 'description', label: 'Descripción', render: (r) => <Text size="sm" lineClamp={2}>{r.description}</Text> },
        { key: 'unit_code', label: 'Unidad', width: 70 },
        { key: 'yield', label: 'Rend.', numeric: true, width: 80, render: (r) => num(r.yield, 2), visibleFrom: 'sm' },
        { key: 'reference_price', label: 'P.U. referencia', numeric: true, width: 130, render: (r) => m.fmt(r.reference_price, bookCur), visibleFrom: 'md' },
        { key: 'lines_count', label: 'Insumos', numeric: true, width: 70, visibleFrom: 'lg' },
      ]}
      rowActions={(r) => <Tooltip label="Ver APU"><ActionIcon variant="subtle" onClick={() => nav(`/precios/partidas/${r.id}`)} aria-label="APU"><IconCalculator size={16} /></ActionIcon></Tooltip>}
      fields={itemFields(units)}
      defaults={{ yield: 1, is_active: true }}
      fromForm={(v, editing) => ({ ...v, price_book_id: editing?.price_book_id ?? book })}
    />
  );
}
