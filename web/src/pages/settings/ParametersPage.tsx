import { useEffect, useMemo, useState } from 'react';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Badge, Button, Group, Loader, NumberInput, Paper, Select, SimpleGrid, Stack, Switch, Tabs, Text, TextInput, Title } from '@mantine/core';
import { ApiError, get, notifyError, notifyOk, put } from '@/api/client';
import { CrudPage } from '@/components/CrudPage';
import { CURRENCY_OPTIONS } from '@/lib/catalogs';
import { money, num } from '@/lib/format';
import { useCan, useSession } from '@/store/session';

interface Param { key: string; group: string; label: string; type: 'decimal' | 'percent' | 'int' | 'bool' | 'select' | 'string'; default: any; min?: number; max?: number; options?: { value: string; label: string }[]; help?: string; value: any; isDefault: boolean }

export function ParametersPage() {
  return (
    <Tabs defaultValue="params" keepMounted={false}>
      <Tabs.List mb="md">
        <Tabs.Tab value="params">Parámetros de cálculo</Tabs.Tab>
        <Tabs.Tab value="bonuses">Bonos de mano de obra</Tabs.Tab>
        <Tabs.Tab value="signatures">Firmas</Tabs.Tab>
      </Tabs.List>
      <Tabs.Panel value="params"><Params /></Tabs.Panel>
      <Tabs.Panel value="bonuses">
        <CrudPage<any>
          title="Bonos por trabajador y día" entity="Bono" module="SET_PARAMETERS" path="/settings/bonuses" noSearch
          subtitle="Se suman a la mano de obra de cada APU (ej. cesta ticket). Con límite de salario solo aplican a trabajadores que ganen hasta ese monto."
          columns={[
            { key: 'code', label: 'Código', width: 100, render: (r) => <b>{r.code}</b> },
            { key: 'name', label: 'Nombre' },
            { key: 'amount', label: 'Monto/día', numeric: true, render: (r) => money(r.amount, r.currency_code) },
            { key: 'salary_limit', label: 'Límite salario', numeric: true, render: (r) => (r.salary_limit ? money(r.salary_limit, r.currency_code) : 'Todos') },
            { key: 'is_active', label: 'Estado', render: (r) => <Badge color={r.is_active ? 'teal' : 'gray'}>{r.is_active ? 'Activo' : 'Inactivo'}</Badge> },
          ]}
          fields={[
            { name: 'code', label: 'Código', required: true, upper: true },
            { name: 'name', label: 'Nombre', required: true },
            { name: 'amount', label: 'Monto por día', type: 'number', required: true, min: 0 },
            { name: 'currency_code', label: 'Moneda', type: 'select', required: true, options: CURRENCY_OPTIONS },
            { name: 'salary_limit', label: 'Límite de salario diario (opcional)', type: 'number', min: 0 },
            { name: 'is_active', label: 'Activo', type: 'switch' },
          ]}
          defaults={{ currency_code: 'USD', is_active: true }}
          canDelete={() => true}
        />
      </Tabs.Panel>
      <Tabs.Panel value="signatures">
        <CrudPage<any>
          title="Firmas de documentos" entity="Firma" module="SET_PARAMETERS" path="/settings/signatures" noSearch
          columns={[
            { key: 'position', label: 'Posición', width: 90 },
            { key: 'title', label: 'Título' },
            { key: 'name', label: 'Nombre' },
            { key: 'civ_number', label: 'CIV' },
          ]}
          fields={[
            { name: 'position', label: 'Posición (1-6)', type: 'number', required: true, min: 1, max: 6, decimals: 0 },
            { name: 'title', label: 'Título', required: true, placeholder: 'Elaborado por' },
            { name: 'name', label: 'Nombre' },
            { name: 'id_number', label: 'Cédula' },
            { name: 'civ_number', label: 'Nº CIV' },
            { name: 'is_active', label: 'Activa', type: 'switch' },
          ]}
          defaults={{ is_active: true }}
        />
      </Tabs.Panel>
    </Tabs>
  );
}

function Params() {
  const company = useSession((s) => s.session?.activeCompany?.id);
  const can = useCan();
  const qc = useQueryClient();
  const q = useQuery({ queryKey: ['parameters', company], queryFn: () => get<{ data: Param[] }>('/settings/parameters') });
  const [vals, setVals] = useState<Record<string, any>>({});
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busy, setBusy] = useState(false);
  useEffect(() => { if (q.data) setVals(Object.fromEntries(q.data.data.map((p) => [p.key, p.value]))); }, [q.data]);
  const groups = useMemo(() => {
    const g: Record<string, Param[]> = {};
    q.data?.data.forEach((p) => { (g[p.group] ??= []).push(p); });
    return g;
  }, [q.data]);
  const editable = can('SET_PARAMETERS', 'edit');
  const save = async () => {
    setBusy(true); setErrors({});
    try {
      await put('/settings/parameters', { values: vals });
      notifyOk('Parámetros guardados.');
      qc.invalidateQueries({ queryKey: ['parameters'] }); qc.invalidateQueries({ queryKey: ['apu'] });
    } catch (e) {
      if (e instanceof ApiError) setErrors(Object.fromEntries(Object.entries(e.fieldErrors).map(([k, m]) => [k.replace(/^values\./, ''), m])));
      notifyError(e);
    } finally { setBusy(false); }
  };
  if (q.isLoading) return <Loader />;
  const opts = (p: Param) => p.options ?? [];
  return (
    <Stack maw={980}>
      {Object.entries(groups).map(([g, ps]) => (
        <Paper key={g} withBorder p="md" radius="md">
          <Title order={5} mb="sm">{g}</Title>
          <SimpleGrid cols={{ base: 1, sm: 2, md: 3 }}>
            {ps.map((p) => {
              const common = { label: p.label, description: p.help ?? (p.isDefault ? undefined : `Predeterminado: ${p.type === 'bool' ? (p.default ? 'Sí' : 'No') : p.default}`), error: errors[p.key], disabled: !editable };
              if (p.type === 'bool') return <Switch {...common} key={p.key} mt="md" checked={!!vals[p.key]} onChange={(e) => setVals((s) => ({ ...s, [p.key]: e.currentTarget.checked }))} />;
              if (p.type === 'select') return <Select {...common} key={p.key} data={opts(p)} value={String(vals[p.key] ?? '')} onChange={(x) => setVals((s) => ({ ...s, [p.key]: x }))} allowDeselect={false} />;
              if (p.type === 'string') return <TextInput {...common} key={p.key} value={vals[p.key] ?? ''} onChange={(e) => setVals((s) => ({ ...s, [p.key]: e.currentTarget.value }))} />;
              return <NumberInput {...common} key={p.key} value={vals[p.key] ?? ''} min={p.min} max={p.max} decimalSeparator="," decimalScale={p.type === 'int' ? 0 : 4} suffix={p.type === 'percent' ? ' %' : undefined} onChange={(x) => setVals((s) => ({ ...s, [p.key]: x === '' ? null : x }))} />;
            })}
          </SimpleGrid>
        </Paper>
      ))}
      <Text size="xs" c="dimmed">Valores usados por defecto en los APU y presupuestos de esta empresa (FCAS {num(vals['budget.social_benefits_pct'], 2)} %, administración {num(vals['budget.admin_pct'], 2)} %, utilidad {num(vals['budget.utility_pct'], 2)} %).</Text>
      {editable && <Group justify="flex-end"><Button onClick={save} loading={busy}>Guardar parámetros</Button></Group>}
    </Stack>
  );
}
