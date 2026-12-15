import { useLayoutEffect, useRef, useState } from 'react';
import { Box, Group, Paper, Text } from '@mantine/core';
import { niceTicks } from '@/lib/schedule';

/*
 * Gráficos propios en SVG (columnas y líneas), con una sola escala vertical, rejilla tenue, marcas finas y
 * un tooltip al pasar el cursor. Los colores salen de las variables --viz-* de styles.css (claro y oscuro).
 * Las tablas de cada pantalla muestran los mismos valores.
 */

/** Ancho del contenedor (sin requestAnimationFrame: se mide aunque la pestaña no esté a la vista). */
function useWidth() {
  const ref = useRef<HTMLDivElement>(null);
  const [width, setWidth] = useState(0);
  useLayoutEffect(() => {
    const el = ref.current;
    if (!el) return undefined;
    setWidth(el.clientWidth);
    const ro = new ResizeObserver(() => setWidth(el.clientWidth));
    ro.observe(el);
    return () => ro.disconnect();
  }, []);
  return { ref, width };
}

const PAD = { top: 12, right: 16, bottom: 26, left: 64 };

interface Point { label: string; long?: string }
interface Tip { x: number; y: number; title: string; lines: [string, string, string?][] }

function useHover() {
  const [tip, setTip] = useState<Tip | null>(null);
  return { tip, setTip };
}

function Tooltip({ tip, width }: { tip: Tip | null; width: number }) {
  if (!tip) return null;
  const left = Math.min(Math.max(tip.x + 12, 0), width - 210);
  return (
    <Paper shadow="md" withBorder p={8} radius="sm" style={{ position: 'absolute', left, top: Math.max(0, tip.y - 10), pointerEvents: 'none', minWidth: 180, zIndex: 3 }}>
      <Text size="xs" fw={600} mb={2}>{tip.title}</Text>
      {tip.lines.map(([name, value, color]) => (
        <Group key={name} gap={6} justify="space-between" wrap="nowrap">
          <Group gap={6} wrap="nowrap">{color && <Box w={10} h={3} style={{ background: color, borderRadius: 2 }} />}<Text size="xs" c="dimmed">{name}</Text></Group>
          <Text size="xs" className="num">{value}</Text>
        </Group>
      ))}
    </Paper>
  );
}

function Axis({ ticks, y, width, fmt }: { ticks: number[]; y: (v: number) => number; width: number; fmt: (v: number) => string }) {
  return (
    <g>
      {ticks.map((t) => (
        <g key={t}>
          <line x1={PAD.left} x2={width - PAD.right} y1={y(t)} y2={y(t)} stroke="var(--viz-grid)" strokeWidth={1} />
          <text x={PAD.left - 8} y={y(t)} dy="0.32em" textAnchor="end" fontSize={11} fill="var(--mantine-color-dimmed)">{fmt(t)}</text>
        </g>
      ))}
    </g>
  );
}

/** Etiquetas del eje horizontal, salteadas para que no se monten. */
function XLabels({ points, x, height }: { points: Point[]; x: (i: number) => number; height: number }) {
  const every = Math.max(1, Math.ceil(points.length / 14));
  return (
    <g>
      {points.map((p, i) => (i % every === 0 ? (
        <text key={i} x={x(i)} y={height - 8} textAnchor="middle" fontSize={11} fill="var(--mantine-color-dimmed)">{p.label}</text>
      ) : null))}
    </g>
  );
}

/** Columnas de una sola serie (desembolso por período, personas por período). */
export function ColumnChart({ points, values, fmt, axisFmt = fmt, name, color = 'var(--viz-1)', height = 220, detail }: {
  points: Point[]; values: number[]; fmt: (v: number) => string; axisFmt?: (v: number) => string; name: string; color?: string; height?: number;
  detail?: (i: number) => [string, string][];
}) {
  const { ref, width } = useWidth();
  const { tip, setTip } = useHover();
  const ticks = niceTicks(Math.max(...values, 0));
  const top = ticks[ticks.length - 1];
  const plotW = Math.max(0, width - PAD.left - PAD.right);
  const band = points.length ? plotW / points.length : 0;
  const barW = Math.max(2, Math.min(24, band - 2));
  const y = (v: number) => PAD.top + (height - PAD.top - PAD.bottom) * (1 - v / top);
  const x = (i: number) => PAD.left + band * (i + 0.5);
  return (
    <Box ref={ref} pos="relative" onMouseLeave={() => setTip(null)}>
      {width > 0 && (
        <svg width={width} height={height} role="img" aria-label={name}>
          <Axis ticks={ticks} y={y} width={width} fmt={axisFmt} />
          {values.map((v, i) => {
            const h = Math.max(0, y(0) - y(v));
            const r = Math.min(4, h, barW / 2);
            const x0 = x(i) - barW / 2;
            const yb = y(0);
            return (
              <g key={i}>
                {h > 0 && <path d={`M${x0},${yb} V${yb - h + r} Q${x0},${yb - h} ${x0 + r},${yb - h} H${x0 + barW - r} Q${x0 + barW},${yb - h} ${x0 + barW},${yb - h + r} V${yb} Z`}
                  fill={color} opacity={tip && tip.title !== (points[i].long ?? points[i].label) ? 0.55 : 1} />}
                <rect x={x(i) - band / 2} y={PAD.top} width={band} height={height - PAD.top - PAD.bottom} fill="transparent"
                  onMouseMove={(e) => setTip({ x: e.nativeEvent.offsetX, y: e.nativeEvent.offsetY, title: points[i].long ?? points[i].label, lines: [[name, fmt(v), color], ...(detail?.(i) ?? [])] })} />
              </g>
            );
          })}
          <XLabels points={points} x={x} height={height} />
        </svg>
      )}
      <Tooltip tip={tip} width={width} />
    </Box>
  );
}

export interface LineSeries { name: string; values: (number | null)[]; color: string; dashed?: boolean }

/** Líneas acumuladas (curva S). Con varias series lleva leyenda y el valor final junto a cada línea. */
export function LineChart({ points, series, fmt, max, height = 260 }: { points: Point[]; series: LineSeries[]; fmt: (v: number) => string; max?: number; height?: number }) {
  const { ref, width } = useWidth();
  const { tip, setTip } = useHover();
  const [hover, setHover] = useState<number | null>(null);
  const ticks = niceTicks(max ?? Math.max(0, ...series.flatMap((s) => s.values.map((v) => v ?? 0))));
  const top = ticks[ticks.length - 1];
  const right = PAD.right + 44;
  const plotW = Math.max(0, width - PAD.left - right);
  const step = points.length > 1 ? plotW / (points.length - 1) : 0;
  const x = (i: number) => PAD.left + (points.length > 1 ? step * i : plotW / 2);
  const y = (v: number) => PAD.top + (height - PAD.top - PAD.bottom) * (1 - v / top);
  const move = (e: React.MouseEvent<SVGRectElement>) => {
    const i = Math.max(0, Math.min(points.length - 1, Math.round((e.nativeEvent.offsetX - PAD.left) / (step || 1))));
    setHover(i);
    setTip({ x: x(i), y: e.nativeEvent.offsetY, title: points[i].long ?? points[i].label,
      lines: series.filter((s) => s.values[i] !== null).map((s) => [s.name, fmt(s.values[i]!), s.color]) });
  };
  return (
    <Box>
      {series.length > 1 && (
        <Group gap="md" mb={4}>
          {series.map((s) => (
            <Group key={s.name} gap={6}><svg width={18} height={6}><line x1={0} x2={18} y1={3} y2={3} stroke={s.color} strokeWidth={2} strokeDasharray={s.dashed ? '5 3' : undefined} /></svg><Text size="xs">{s.name}</Text></Group>
          ))}
        </Group>
      )}
      <Box ref={ref} pos="relative" onMouseLeave={() => { setTip(null); setHover(null); }}>
        {width > 0 && (
          <svg width={width} height={height} role="img" aria-label={series.map((s) => s.name).join(', ')}>
            <Axis ticks={ticks} y={y} width={width - 44} fmt={fmt} />
            {hover !== null && <line x1={x(hover)} x2={x(hover)} y1={PAD.top} y2={y(0)} stroke="var(--mantine-color-dimmed)" strokeWidth={1} />}
            {series.map((s) => {
              const pts = s.values.map((v, i) => (v === null ? null : `${x(i)},${y(v)}`)).filter(Boolean);
              const lastI = s.values.reduce<number>((acc, v, i) => (v === null ? acc : i), -1);
              return (
                <g key={s.name}>
                  <polyline points={pts.join(' ')} fill="none" stroke={s.color} strokeWidth={2} strokeLinejoin="round" strokeLinecap="round" strokeDasharray={s.dashed ? '6 4' : undefined} />
                  {lastI >= 0 && <circle cx={x(lastI)} cy={y(s.values[lastI]!)} r={4} fill={s.color} stroke="var(--mantine-color-body)" strokeWidth={2} />}
                  {hover !== null && s.values[hover] !== null && <circle cx={x(hover)} cy={y(s.values[hover]!)} r={4} fill={s.color} stroke="var(--mantine-color-body)" strokeWidth={2} />}
                </g>
              );
            })}
            {series.length === 1 && series[0].values.length > 0 && (() => {
              const s = series[0];
              const lastI = s.values.reduce<number>((acc, v, i) => (v === null ? acc : i), -1);
              return lastI >= 0 ? <text x={x(lastI) + 8} y={y(s.values[lastI]!)} dy="0.32em" fontSize={11} fill="var(--mantine-color-text)">{fmt(s.values[lastI]!)}</text> : null;
            })()}
            <rect x={PAD.left} y={PAD.top} width={plotW} height={height - PAD.top - PAD.bottom} fill="transparent" onMouseMove={move} />
            <XLabels points={points} x={x} height={height} />
          </svg>
        )}
        <Tooltip tip={tip} width={width} />
      </Box>
    </Box>
  );
}
