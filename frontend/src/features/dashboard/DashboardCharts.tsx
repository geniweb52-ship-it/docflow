import { Cell, Pie, PieChart, ResponsiveContainer, Tooltip } from 'recharts'
import { ChartTooltipBox } from '@/components/charts/ChartTooltip'
import { AXIS, foldOthers, OTHER_COLOR, SERIES_COLORS } from '@/components/charts/palette'
import { EmptyState } from '@/components/QueryState'
import { Card, CardHeader } from '@/components/ui/card'
import type { DashboardVolume } from '@/lib/api/types'
import { formatNumber } from '@/lib/format'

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
