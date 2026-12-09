import { Bar, BarChart, Cell, Pie, PieChart, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { ChartTooltipBox } from '@/components/charts/ChartTooltip'
import { AXIS, foldOthers, OTHER_COLOR, SERIES_COLORS } from '@/components/charts/palette'
import { EmptyState } from '@/components/QueryState'
import { Card, CardHeader } from '@/components/ui/card'
import type { DashboardVolume } from '@/lib/api/types'
import { formatNumber } from '@/lib/format'

const BRAND = '#2457c5'

/**
 * Répartition en anneau (≤ 6 parts, le reste regroupé dans « Autres ») : total au centre, légende texte avec
 * valeur et part, infobulle au survol. Les parts sont séparées par un liseré de la couleur du fond.
 */
export function DonutCard({ id, title, unit, rows }: { id: string; title: string; unit: string; rows: DashboardVolume[] }) {
  const parts = foldOthers(rows)
  const total = parts.reduce((a, r) => a + r.count, 0)
  const color = (i: number, key: string) => (key === '__autres' ? OTHER_COLOR : (SERIES_COLORS[i] ?? OTHER_COLOR))
  return (
    <Card aria-labelledby={`${id}-title`}>
      <CardHeader titleId={`${id}-title`} title={title} action={<span className="text-meta whitespace-nowrap text-ink-3 tabular-nums">{formatNumber(total)} {unit}</span>} />
      {total === 0 ? (
        <EmptyState>Aucun élément dans votre périmètre.</EmptyState>
      ) : (
        <div className="px-5 pb-5">
          <div className="relative mx-auto h-40 w-40" aria-hidden>
            <ResponsiveContainer width="100%" height="100%">
              <PieChart>
                <Pie data={parts} dataKey="count" nameKey="label" innerRadius="66%" outerRadius="100%" paddingAngle={parts.length > 1 ? 1.5 : 0} stroke={AXIS.surface} strokeWidth={2} isAnimationActive={false}>
                  {parts.map((p, i) => (
                    <Cell key={p.key} fill={color(i, p.key)} />
                  ))}
                </Pie>
                <Tooltip
                  content={({ active, payload }) => {
                    const p = payload?.[0]
                    if (!active || !p) return null
                    const i = parts.findIndex((r) => r.label === p.name)
                    const value = Number(p.value ?? 0)
                    return <ChartTooltipBox rows={[{ label: String(p.name), value, color: color(i, parts[i]?.key ?? ''), suffix: `· ${Math.round((value / total) * 100)} %` }]} />
                  }}
                />
              </PieChart>
            </ResponsiveContainer>
            <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
              <span className="text-2xl font-semibold text-ink tabular-nums">{formatNumber(total)}</span>
              <span className="text-xs text-ink-3">{unit}</span>
            </div>
          </div>
          <ul className="mt-4 space-y-2" aria-label={title}>
            {parts.map((p, i) => (
              <li key={p.key} className="flex items-center justify-between gap-3 text-[13px]">
                <span className="flex min-w-0 items-center gap-2 text-ink-2">
                  <span className="size-2.5 shrink-0 rounded-full" style={{ background: color(i, p.key) }} aria-hidden />
                  <span className="truncate">{p.label}</span>
                </span>
                <span className="font-semibold text-ink tabular-nums">
                  {formatNumber(p.count)} <span className="font-normal text-ink-3">· {Math.round((p.count / total) * 100)} %</span>
                </span>
              </li>
            ))}
          </ul>
        </div>
      )}
    </Card>
  )
}

/** Barres horizontales classées, couleur de la marque (une seule mesure) : nom à gauche, valeur au bout, infobulle avec la part. */
export function RankedBarsCard({ id, title, unit, rows }: { id: string; title: string; unit: string; rows: DashboardVolume[] }) {
  const shown = rows.filter((r) => r.count > 0).sort((a, b) => b.count - a.count).slice(0, 8)
  const total = rows.reduce((a, r) => a + r.count, 0)
  return (
    <Card aria-labelledby={`${id}-title`}>
      <CardHeader titleId={`${id}-title`} title={title} action={<span className="text-meta whitespace-nowrap text-ink-3 tabular-nums">{formatNumber(total)} {unit}</span>} />
      {total === 0 ? (
        <EmptyState>Aucun élément dans votre périmètre.</EmptyState>
      ) : (
        <div className="px-3 pb-4">
          <div style={{ height: shown.length * 36 + 8 }} aria-hidden>
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={shown} layout="vertical" margin={{ top: 0, right: 40, bottom: 0, left: 0 }} barCategoryGap={8}>
                <XAxis type="number" hide />
                <YAxis type="category" dataKey="label" width={112} tick={{ fill: AXIS.text, fontSize: 12 }} tickLine={false} axisLine={false} />
                <Tooltip
                  cursor={{ fill: AXIS.hover }}
                  content={({ active, payload }) => {
                    const p = payload?.[0]
                    if (!active || !p) return null
                    const value = Number(p.value ?? 0)
                    return <ChartTooltipBox rows={[{ label: String(p.payload.label), value, color: BRAND, suffix: `· ${Math.round((value / total) * 100)} %` }]} />
                  }}
                />
                <Bar dataKey="count" fill={BRAND} radius={[0, 4, 4, 0]} maxBarSize={20} isAnimationActive={false} label={{ position: 'right', fill: AXIS.label, fontSize: 12, formatter: (v: unknown) => formatNumber(Number(v)) }} />
              </BarChart>
            </ResponsiveContainer>
          </div>
          <ul className="sr-only" aria-label={title}>
            {shown.map((r) => (
              <li key={r.key}>
                {r.label} : {formatNumber(r.count)} {unit}
              </li>
            ))}
          </ul>
        </div>
      )}
    </Card>
  )
}
