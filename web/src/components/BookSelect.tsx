import { useEffect } from 'react';
import { Select } from '@mantine/core';
import { useCatalogs } from '@/lib/catalogs';

/** Selector de base de precios; si no hay selección toma la que tenga más datos (o la predeterminada). */
export function BookSelect({ value, onChange, preferLargest = true }: { value: string | null; onChange: (v: string | null) => void; preferLargest?: boolean }) {
  const cats = useCatalogs().data;
  const books = cats?.priceBooks ?? [];
  useEffect(() => {
    if (!value && books.length) {
      const pick = (preferLargest && books.find((b) => !b.is_default)) || books.find((b) => b.is_default) || books[0];
      onChange(pick.id);
    }
  }, [books, value, onChange, preferLargest]);
  return (
    <Select label="Base de precios" w={{ base: '100%', sm: 300 }} value={value} onChange={onChange} allowDeselect={false}
      data={books.map((b) => ({ value: b.id, label: `${b.code} · ${b.name}` }))} comboboxProps={{ withinPortal: true }} />
  );
}
