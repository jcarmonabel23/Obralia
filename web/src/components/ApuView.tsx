import { Card, Divider, Group, Paper, Table, Text, Tooltip } from '@mantine/core';
import type { Apu, ApuLine, Currency } from '@/api/types';
import { money, num } from '@/lib/format';

/** Tablas del análisis de precio: materiales, equipos y mano de obra. */
export function ApuTables({ a, cur }: { a: Apu; cur: Currency }) {
  return (
    <>
      <Section title="1. Materiales" rows={a.materials} cur={cur} extra={{ label: 'Desp. %', get: (l) => num(l.waste_pct, 2) }} foot={[['Total materiales por unidad', a.materialsUnit]]} />
      <Section title="2. Equipos" rows={a.equipment} cur={cur} extra={{ label: 'Deprec.', get: (l) => num(l.depreciation, 6) }}
        foot={[['Total equipos por día', a.equipmentDay], [`Por unidad (÷ ${num(a.yield, 2)})`, a.equipmentUnit]]} />
      <Section title="3. Mano de obra" rows={a.labor} cur={cur} qtyLabel="Cant." priceLabel="Salario/día"
        foot={[
          ['Salarios por día', a.laborBase], [`Prestaciones sociales ${num(a.socialBenefitsPct, 2)} %`, a.socialBenefits],
          ...a.bonuses.map((b) => [`${b.name} (${num(b.workers, 2)} trab. × ${num(b.amount, 2)})`, b.total] as [string, string]),
          ['Total mano de obra por día', a.laborDay], [`Por unidad (÷ ${num(a.yield, 2)})`, a.laborUnit],
        ]} />
    </>
  );
}

/** Tarjeta con la formación del precio unitario. */
export function ApuSummary({ a, cur, unit, children }: { a: Apu; cur: Currency; unit: string | null; children?: React.ReactNode }) {
  return (
    <Card withBorder radius="md" pos="sticky" top={76}>
      <Text fw={600} mb="xs">Resumen por {unit ?? 'unidad'}</Text>
      <Row label="Materiales" v={a.materialsUnit} cur={cur} />
      <Row label="Equipos" v={a.equipmentUnit} cur={cur} />
      <Row label="Mano de obra" v={a.laborUnit} cur={cur} />
      <Divider my={6} />
      <Row label="Costo directo" v={a.directCost} cur={cur} bold />
      <Row label={`Administración ${num(a.adminPct, 2)} %`} v={a.admin} cur={cur} />
      <Row label={`Utilidad ${num(a.utilityPct, 2)} %`} v={a.utility} cur={cur} />
      {Number(a.financing) > 0 && <Row label={`Financiamiento ${num(a.financingPct, 2)} %`} v={a.financing} cur={cur} />}
      <Divider my={6} />
      <Group justify="space-between"><Text fw={700}>Precio unitario</Text><Text fw={800} fz={22} c="ocre.7">{money(a.unitPrice, cur)}</Text></Group>
      <Text size="xs" c="dimmed" mt={6}>{num(a.manHoursPerUnit, 4)} horas-hombre por unidad · cálculo con redondeo a 2 decimales por línea y subtotal.</Text>
      {children}
    </Card>
  );
}

function Row({ label, v, cur, bold }: { label: string; v: string; cur: Currency; bold?: boolean }) {
  return <Group justify="space-between" gap="xs"><Text size="sm" fw={bold ? 700 : 400}>{label}</Text><Text size="sm" fw={bold ? 700 : 400} className="num">{money(v, cur)}</Text></Group>;
}

function Section({ title, rows, cur, extra, foot, qtyLabel = 'Cantidad', priceLabel = 'Costo' }: {
  title: string; rows: ApuLine[]; cur: Currency; extra?: { label: string; get: (l: ApuLine) => string }; foot: [string, string][]; qtyLabel?: string; priceLabel?: string;
}) {
  const cols = 5 + (extra ? 1 : 0);
  return (
    <Paper withBorder radius="md">
      <Text fw={600} px="sm" pt="xs">{title}</Text>
      <Table.ScrollContainer minWidth={620}>
        <Table striped fz="sm">
          <Table.Thead><Table.Tr><Table.Th>Código</Table.Th><Table.Th>Descripción</Table.Th><Table.Th>Und</Table.Th><Table.Th className="num">{qtyLabel}</Table.Th><Table.Th className="num">{priceLabel}</Table.Th>{extra && <Table.Th className="num">{extra.label}</Table.Th>}<Table.Th className="num">Total</Table.Th></Table.Tr></Table.Thead>
          <Table.Tbody>
            {rows.map((l) => (
              <Table.Tr key={l.inputId}>
                <Table.Td className="mono">{l.code}</Table.Td>
                <Table.Td>{l.description}</Table.Td>
                <Table.Td>{l.unit ?? ''}</Table.Td>
                <Table.Td className="num">{num(l.quantity, 4)}</Table.Td>
                <Table.Td className="num"><Tooltip label={`Original ${money(l.originalPrice, l.originalCurrency, 4)}`} disabled={l.originalCurrency === cur}><span>{num(l.price, 2)}</span></Tooltip></Table.Td>
                {extra && <Table.Td className="num">{extra.get(l)}</Table.Td>}
                <Table.Td className="num">{num(l.total, 2)}</Table.Td>
              </Table.Tr>
            ))}
            {rows.length === 0 && <Table.Tr><Table.Td colSpan={cols + 1}><Text size="sm" c="dimmed">Sin insumos.</Text></Table.Td></Table.Tr>}
          </Table.Tbody>
          <Table.Tfoot>
            {foot.map(([l, v]) => <Table.Tr key={l}><Table.Td colSpan={cols} ta="right"><Text size="sm" fw={500}>{l}</Text></Table.Td><Table.Td className="num"><Text size="sm" fw={600}>{money(v, cur)}</Text></Table.Td></Table.Tr>)}
          </Table.Tfoot>
        </Table>
      </Table.ScrollContainer>
    </Paper>
  );
}
