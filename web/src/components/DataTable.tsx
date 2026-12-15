import { Center, Group, Loader, Pagination, Paper, ScrollArea, Table, Text } from '@mantine/core';
import { num } from '@/lib/format';

export interface Column<T> {
  key: string;
  label: React.ReactNode;
  render?: (row: T) => React.ReactNode;
  width?: number | string;
  numeric?: boolean;
  visibleFrom?: 'sm' | 'md' | 'lg';
}

interface Props<T> {
  columns: Column<T>[];
  rows: T[] | undefined;
  loading?: boolean;
  rowKey?: (row: T) => string;
  onRowClick?: (row: T) => void;
  meta?: { total: number; page: number; lastPage: number };
  onPage?: (p: number) => void;
  empty?: string;
  minWidth?: number;
}

export function DataTable<T extends Record<string, any>>({ columns, rows, loading, rowKey, onRowClick, meta, onPage, empty = 'Sin registros.', minWidth = 640 }: Props<T>) {
  return (
    <Paper withBorder radius="md">
      <ScrollArea>
        <Table striped highlightOnHover miw={minWidth} stickyHeader>
          <Table.Thead>
            <Table.Tr>
              {columns.map((c) => (
                <Table.Th key={c.key} w={c.width} className={c.numeric ? 'num' : undefined} visibleFrom={c.visibleFrom}>{c.label}</Table.Th>
              ))}
            </Table.Tr>
          </Table.Thead>
          <Table.Tbody>
            {(rows ?? []).map((r, i) => (
              <Table.Tr key={rowKey ? rowKey(r) : (r.id ?? i)} className={onRowClick ? 'clickable-row' : undefined} onClick={onRowClick ? () => onRowClick(r) : undefined}>
                {columns.map((c) => (
                  <Table.Td key={c.key} className={c.numeric ? 'num' : undefined} visibleFrom={c.visibleFrom}>
                    {c.render ? c.render(r) : (r[c.key] ?? '—')}
                  </Table.Td>
                ))}
              </Table.Tr>
            ))}
          </Table.Tbody>
        </Table>
        {loading && <Center p="lg"><Loader size="sm" /></Center>}
        {!loading && rows && rows.length === 0 && <Text c="dimmed" ta="center" p="lg">{empty}</Text>}
      </ScrollArea>
      {meta && (
        <Group justify="space-between" p="xs" px="sm">
          <Text size="xs" c="dimmed">{num(meta.total, 0)} registro(s)</Text>
          {meta.lastPage > 1 && onPage && <Pagination size="sm" total={meta.lastPage} value={meta.page} onChange={onPage} siblings={1} />}
        </Group>
      )}
    </Paper>
  );
}
