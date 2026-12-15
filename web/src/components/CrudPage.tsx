import { useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { ActionIcon, Button, Group, Modal, TextInput, Tooltip } from '@mantine/core';
import { useDebouncedValue } from '@mantine/hooks';
import { modals } from '@mantine/modals';
import { IconPencil, IconPlus, IconSearch, IconTrash } from '@tabler/icons-react';
import { ApiError, del, get, notifyError, notifyOk, post, put } from '@/api/client';
import type { Page } from '@/api/types';
import { useCan } from '@/store/session';
import { DataTable, type Column } from './DataTable';
import { Fields, type Field } from './Fields';
import { PageHeader } from './PageHeader';

export interface CrudProps<T> {
  title: string;
  subtitle?: React.ReactNode;
  module: string;
  path: string;
  columns: Column<T>[];
  fields: Field[];
  defaults?: Record<string, any>;
  params?: Record<string, any>;
  filters?: React.ReactNode;
  toForm?: (row: T) => Record<string, any>;
  fromForm?: (values: Record<string, any>, editing: T | null) => Record<string, any>;
  rowActions?: (row: T) => React.ReactNode;
  headerActions?: React.ReactNode;
  entity?: string;
  searchPlaceholder?: string;
  perPage?: number;
  noSearch?: boolean;
  onRowClick?: (row: T) => void;
  canDelete?: (row: T) => boolean;
  modalSize?: string;
}

/** Listado con búsqueda dinámica, paginación y formulario de alta/edición según permisos del módulo. */
export function CrudPage<T extends { id: string } & Record<string, any>>(p: CrudProps<T>) {
  const can = useCan();
  const qc = useQueryClient();
  const [q, setQ] = useState('');
  const [dq] = useDebouncedValue(q, 300);
  const [page, setPage] = useState(1);
  const [editing, setEditing] = useState<T | null>(null);
  const [open, setOpen] = useState(false);
  const [values, setValues] = useState<Record<string, any>>({});
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);

  const params = { q: dq, page, perPage: p.perPage ?? 25, ...p.params };
  const list = useQuery({ queryKey: [p.path, params], queryFn: ({ signal }) => get<Page<T>>(p.path, params, signal), placeholderData: (prev) => prev });

  const canAdd = can(p.module, 'add_new');
  const canEdit = can(p.module, 'edit');
  const canDel = can(p.module, 'delete');

  const openForm = (row: T | null) => {
    setEditing(row);
    setValues(row ? (p.toForm ? p.toForm(row) : { ...row }) : { ...(p.defaults ?? {}) });
    setErrors({});
    setOpen(true);
  };
  const save = async () => {
    setSaving(true);
    setErrors({});
    try {
      const body = p.fromForm ? p.fromForm(values, editing) : values;
      if (editing) await put(`${p.path}/${editing.id}`, body);
      else await post(p.path, body);
      notifyOk(editing ? 'Cambios guardados.' : `${p.entity ?? 'Registro'} creado.`);
      setOpen(false);
      qc.invalidateQueries({ queryKey: [p.path] });
    } catch (e) {
      if (e instanceof ApiError) setErrors(e.fieldErrors);
      notifyError(e, 'No se pudo guardar');
    } finally { setSaving(false); }
  };
  const remove = (row: T) =>
    modals.openConfirmModal({
      title: `Eliminar ${p.entity?.toLowerCase() ?? 'registro'}`,
      children: `¿Eliminar «${row.code ?? row.name ?? row.title ?? ''}»? Esta acción queda registrada en la auditoría.`,
      labels: { confirm: 'Eliminar', cancel: 'Cancelar' },
      confirmProps: { color: 'red' },
      onConfirm: async () => {
        try { await del(`${p.path}/${row.id}`); notifyOk('Eliminado.'); qc.invalidateQueries({ queryKey: [p.path] }); } catch (e) { notifyError(e, 'No se pudo eliminar'); }
      },
    });

  const actionsCol: Column<T> = {
    key: '_actions', label: '', width: 90,
    render: (row) => (
      <Group gap={4} justify="flex-end" wrap="nowrap" onClick={(e) => e.stopPropagation()}>
        {p.rowActions?.(row)}
        {canEdit && <Tooltip label="Editar"><ActionIcon variant="subtle" onClick={() => openForm(row)} aria-label="Editar"><IconPencil size={16} /></ActionIcon></Tooltip>}
        {canDel && (p.canDelete?.(row) ?? true) && <Tooltip label="Eliminar"><ActionIcon variant="subtle" color="red" onClick={() => remove(row)} aria-label="Eliminar"><IconTrash size={16} /></ActionIcon></Tooltip>}
      </Group>
    ),
  };

  return (
    <>
      <PageHeader title={p.title} subtitle={p.subtitle}
        actions={<>{p.headerActions}{canAdd && <Button leftSection={<IconPlus size={16} />} onClick={() => openForm(null)}>Nuevo</Button>}</>} />
      <Group mb="sm" gap="sm" align="flex-end" wrap="wrap">
        {!p.noSearch && (
          <TextInput leftSection={<IconSearch size={16} />} placeholder={p.searchPlaceholder ?? 'Buscar… (use * para buscar en cualquier parte)'}
            value={q} onChange={(e) => { setQ(e.currentTarget.value); setPage(1); }} w={{ base: '100%', sm: 360 }} />
        )}
        {p.filters}
      </Group>
      <DataTable columns={[...p.columns, actionsCol]} rows={list.data?.data} loading={list.isFetching && !list.data} meta={list.data?.meta}
        onPage={setPage} onRowClick={p.onRowClick} />
      <Modal opened={open} onClose={() => setOpen(false)} title={editing ? `Editar ${p.entity?.toLowerCase() ?? ''}` : `Nuevo ${p.entity?.toLowerCase() ?? ''}`} size={p.modalSize ?? 'lg'}>
        <Fields fields={p.fields} values={values} errors={errors} editing={!!editing} onChange={(n, v) => setValues((s) => ({ ...s, [n]: v }))} />
        <Group justify="flex-end" mt="lg">
          <Button variant="default" onClick={() => setOpen(false)}>Cancelar</Button>
          <Button onClick={save} loading={saving}>Guardar</Button>
        </Group>
      </Modal>
    </>
  );
}
