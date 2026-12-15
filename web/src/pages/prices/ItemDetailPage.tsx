import { useEffect, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  Alert, Anchor, Badge, Button, Grid, Group, Loader, Modal, NumberInput, Paper, SegmentedControl, Stack, Text, TextInput, Title,
} from '@mantine/core';
import { useDebouncedValue } from '@mantine/hooks';
import { IconArrowLeft, IconCopy, IconPencil } from '@tabler/icons-react';
import { ApiError, get, notifyError, notifyOk, post, put } from '@/api/client';
import type { Apu, Currency, Input, ItemTemplate, RateType } from '@/api/types';
import { LinesEditor, type EditLine } from '@/components/ApuLinesEditor';
import { ApuSummary, ApuTables } from '@/components/ApuView';
import { Fields } from '@/components/Fields';
import { useCatalogs } from '@/lib/catalogs';
import { date, money, num } from '@/lib/format';
import { useCan, useSession } from '@/store/session';
import { itemFields } from './ItemsPage';

export function ItemDetailPage() {
  const { id } = useParams();
  const nav = useNavigate();
  const qc = useQueryClient();
  const can = useCan();
  const prefs = useSession();
  const [currency, setCurrency] = useState<Currency>(prefs.currency);
  const [rateType, setRateType] = useState<RateType>(prefs.rateType);
  const [over, setOver] = useState<{ social_benefits_pct?: number | string; admin_pct?: number | string; utility_pct?: number | string }>({});
  const [dOver] = useDebouncedValue(over, 400);
  const [editing, setEditing] = useState(false);
  const [lines, setLines] = useState<EditLine[]>([]);
  const [headerOpen, setHeaderOpen] = useState(false);
  const [dupOpen, setDupOpen] = useState(false);

  const item = useQuery({ queryKey: ['item', id], queryFn: () => get<{ data: ItemTemplate }>(`/prices/items/${id}`) });
  const apuParams = { currency, rateType, ...Object.fromEntries(Object.entries(dOver).filter(([, v]) => v !== '' && v !== undefined)) };
  const apu = useQuery({ queryKey: ['apu', id, apuParams], queryFn: () => get<{ data: Apu }>(`/prices/items/${id}/apu`, apuParams as Record<string, string>), placeholderData: (p) => p });
  const cats = useCatalogs().data;
  const t = item.data?.data;
  const a = apu.data?.data;
  const book = cats?.priceBooks.find((b) => b.id === t?.price_book_id);
  const canEdit = can('PRC_ITEMS', 'edit');

  useEffect(() => {
    if (t?.lines) setLines(t.lines.map((l) => ({ input_id: l.input_id, quantity: Number(l.quantity), waste_pct: l.waste_pct, depreciation: l.depreciation, input: l.input })));
  }, [t]);

  const saveLines = async () => {
    try {
      await put(`/prices/items/${id}/lines`, { lines: lines.map((l) => ({ input_id: l.input_id, quantity: Number(l.quantity), waste_pct: l.waste_pct === '' ? null : l.waste_pct, depreciation: l.depreciation === '' ? null : l.depreciation })) });
      notifyOk('Insumos de la partida guardados.');
      setEditing(false);
      qc.invalidateQueries({ queryKey: ['item', id] }); qc.invalidateQueries({ queryKey: ['apu', id] });
    } catch (e) { notifyError(e); }
  };

  if (item.isLoading) return <Loader />;
  if (!t) return <Alert color="red">Partida no encontrada.</Alert>;

  return (
    <Stack>
      <Group justify="space-between" align="flex-start" wrap="wrap">
        <Stack gap={4} maw={900}>
          <Anchor size="sm" onClick={() => nav('/precios/partidas')}><Group gap={4}><IconArrowLeft size={14} />Partidas</Group></Anchor>
          <Group gap="xs"><Title order={3} className="mono">{t.code}</Title>{t.covenin_code && <Badge variant="outline">{t.covenin_code}</Badge>}<Badge color="gray">{book?.code}</Badge></Group>
          <Text>{t.description}</Text>
          <Text size="sm" c="dimmed">Unidad <b>{t.unit_code ?? '—'}</b> · rendimiento <b>{num(t.yield, 4)}</b> {t.unit_code ?? 'und'}/día{t.reference_price ? ` · P.U. de referencia ${money(t.reference_price, book?.currency_code ?? 'USD')}` : ''}</Text>
        </Stack>
        <Group gap="xs">
          {canEdit && <Button variant="default" leftSection={<IconPencil size={16} />} onClick={() => setHeaderOpen(true)}>Datos</Button>}
          {can('PRC_ITEMS', 'add_new') && <Button variant="default" leftSection={<IconCopy size={16} />} onClick={() => setDupOpen(true)}>Duplicar</Button>}
        </Group>
      </Group>

      <Paper withBorder p="sm" radius="md">
        <Group gap="md" wrap="wrap" align="flex-end">
          <div><Text size="xs" c="dimmed" mb={2}>Moneda del cálculo</Text><SegmentedControl value={currency} onChange={(v) => setCurrency(v as Currency)} data={[{ value: 'USD', label: 'US$' }, { value: 'VES', label: 'Bs.' }]} /></div>
          <div><Text size="xs" c="dimmed" mb={2}>Tasa</Text><SegmentedControl value={rateType} onChange={(v) => setRateType(v as RateType)} data={[{ value: 'BCV', label: 'BCV' }, { value: 'PARALLEL', label: 'Paralela' }]} /></div>
          <NumberInput label="Prestaciones (FCAS) %" w={150} placeholder={a?.socialBenefitsPct} value={over.social_benefits_pct ?? ''} onChange={(v) => setOver((o) => ({ ...o, social_benefits_pct: v }))} decimalSeparator="," min={0} />
          <NumberInput label="Administración %" w={130} placeholder={a?.adminPct} value={over.admin_pct ?? ''} onChange={(v) => setOver((o) => ({ ...o, admin_pct: v }))} decimalSeparator="," min={0} max={100} />
          <NumberInput label="Utilidad %" w={110} placeholder={a?.utilityPct} value={over.utility_pct ?? ''} onChange={(v) => setOver((o) => ({ ...o, utility_pct: v }))} decimalSeparator="," min={0} max={100} />
          {Object.values(over).some((v) => v !== '' && v !== undefined) && <Button variant="subtle" size="xs" onClick={() => setOver({})}>Usar parámetros de la empresa</Button>}
          {a?.rate && <Text size="xs" c="dimmed">Tasa {rateType === 'BCV' ? 'BCV' : 'paralela'} Bs. {num(a.rate, 4)} ({date(a.rateDate)})</Text>}
        </Group>
      </Paper>

      {apu.error instanceof ApiError && <Alert color="orange">{apu.error.message}</Alert>}
      {a?.warnings?.map((w) => <Alert key={w} color="yellow">{w}</Alert>)}

      <Grid>
        <Grid.Col span={{ base: 12, lg: 8 }}>
          {editing ? (
            <LinesEditor lines={lines} setLines={setLines} lookupKey={['book', t.price_book_id]} lookup={(type, q) => get<{ data: Input[] }>('/prices/lookups/inputs', { price_book_id: t.price_book_id, input_type: type, q }).then((x) => x.data)} onCancel={() => { setEditing(false); setLines((t.lines ?? []).map((l) => ({ input_id: l.input_id, quantity: Number(l.quantity), waste_pct: l.waste_pct, depreciation: l.depreciation, input: l.input }))); }} onSave={saveLines} />
          ) : a ? (
            <Stack>
              {canEdit && <Group justify="flex-end"><Button size="xs" variant="light" leftSection={<IconPencil size={14} />} onClick={() => setEditing(true)}>Editar insumos</Button></Group>}
              <ApuTables a={a} cur={currency} />
            </Stack>
          ) : <Loader />}
        </Grid.Col>
        <Grid.Col span={{ base: 12, lg: 4 }}>
          {a && (
            <ApuSummary a={a} cur={currency} unit={t.unit_code} />
          )}
        </Grid.Col>
      </Grid>

      <HeaderModal opened={headerOpen} onClose={() => setHeaderOpen(false)} item={t} units={(cats?.units ?? []).map((u) => ({ value: u.code, label: u.code }))} />
      <DuplicateModal opened={dupOpen} onClose={() => setDupOpen(false)} item={t} />
    </Stack>
  );
}

function HeaderModal({ opened, onClose, item, units }: { opened: boolean; onClose: () => void; item: ItemTemplate; units: { value: string; label: string }[] }) {
  const qc = useQueryClient();
  const [v, setV] = useState<Record<string, any>>({});
  const [errors, setErrors] = useState<Record<string, string>>({});
  useEffect(() => { if (opened) { setV({ ...item, yield: Number(item.yield) }); setErrors({}); } }, [opened, item]);
  const save = async () => {
    try {
      const { code, covenin_code, description, unit_code, notes, is_active } = v;
      await put(`/prices/items/${item.id}`, { code, covenin_code, description, unit_code, yield: v.yield, notes, is_active });
      notifyOk('Partida actualizada.'); onClose();
      qc.invalidateQueries({ queryKey: ['item', item.id] }); qc.invalidateQueries({ queryKey: ['apu', item.id] });
    } catch (e) { if (e instanceof ApiError) setErrors(e.fieldErrors); notifyError(e); }
  };
  return (
    <Modal opened={opened} onClose={onClose} title="Datos de la partida" size="lg">
      <Fields fields={itemFields(units)} values={v} errors={errors} onChange={(n, x) => setV((s) => ({ ...s, [n]: x }))} editing />
      <Group justify="flex-end" mt="md"><Button variant="default" onClick={onClose}>Cancelar</Button><Button onClick={save}>Guardar</Button></Group>
    </Modal>
  );
}

function DuplicateModal({ opened, onClose, item }: { opened: boolean; onClose: () => void; item: ItemTemplate }) {
  const nav = useNavigate();
  const [code, setCode] = useState('');
  useEffect(() => { if (opened) setCode(`${item.code}-C`.slice(0, 30)); }, [opened, item.code]);
  const run = async () => {
    try { const r = await post<{ data: { id: string } }>(`/prices/items/${item.id}/duplicate`, { code }); notifyOk('Partida duplicada.'); onClose(); nav(`/precios/partidas/${r.data.id}`); } catch (e) { notifyError(e); }
  };
  return (
    <Modal opened={opened} onClose={onClose} title="Duplicar partida">
      <Stack><TextInput label="Código de la copia" value={code} onChange={(e) => setCode(e.currentTarget.value.toUpperCase())} /><Group justify="flex-end"><Button onClick={run} disabled={!code}>Duplicar</Button></Group></Stack>
    </Modal>
  );
}
