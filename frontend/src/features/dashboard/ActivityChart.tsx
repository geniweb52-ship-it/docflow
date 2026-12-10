import { useId, useState } from 'react'
import { Area, AreaChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { ChartTooltipBox } from '@/components/charts/ChartTooltip'
import { AXIS, SERIES_COLORS } from '@/components/charts/palette'
import { Table, Td, Th } from '@/components/ui/table'
import type { DashboardData } from '@/lib/api/types'
import { formatDate, formatNumber } from '@/lib/format'
import { cn } from '@/lib/utils'

type Point = DashboardData['activity_series'][number]
type SeriesKey = 'entrees' | 'consultations' | 'mouvements'

const SERIES: { key: SeriesKey; label: string; help: string; color: string }[] = [
  { key: 'entrees', label: 'Entrées', help: 'boîtes et documents enregistrés', color: SERIES_COLORS[0] },
  { key: 'consultations', label: 'Consultations', help: 'fiches et documents ouverts', color: SERIES_COLORS[1] },
  { key: 'mouvements', label: 'Mouvements', help: 'déplacements, sorties et retours', color: SERIES_COLORS[2] },
]

/** JJ/MM */
const shortDate = (iso: string) => `${iso.slice(8, 10)}/${iso.slice(5, 7)}`

/**
 * Activité documentaire : trois aires superposées sur un axe commun (même unité : nombre d'actions par jour).
 * La légende donne le total de chaque mesure et permet de masquer une série ; une infobulle commune suit le
 * curseur, et une vue tableau reprend les données (la couleur n'est jamais le seul canal).
 */
export function ActivityChart({ data }: { data: Point[] }) {
  const [hidden, setHidden] = useState<Set<SeriesKey>>(new Set())
  const [showTable, setShowTable] = useState(false)
  const tableId = useId()
  const gradientId = useId().replace(/:/g, '')
  const totals = Object.fromEntries(SERIES.map((s) => [s.key, data.reduce((a, d) => a + d[s.key], 0)])) as Record<SeriesKey, number>

  function toggle(key: SeriesKey) {
    setHidden((prev) => {
      const next = new Set(prev)
      if (next.has(key)) next.delete(key)
      else if (next.size < SERIES.length - 1) next.add(key)
      return next
    })
  }

  return (
    <div>
      <ul className="mb-3 grid grid-cols-3 gap-2" aria-label="Séries affichées">
        {SERIES.map((s) => {
          const off = hidden.has(s.key)
          return (
            <li key={s.key}>
              <button
                type="button"
                aria-pressed={!off}
                title={`${s.label} : ${s.help}`}
                onClick={() => toggle(s.key)}
                className={cn('w-full min-w-0 rounded-md border px-2.5 py-2 text-left sm:px-3 transition-colors hover:bg-paper-hover', off ? 'border-line-soft opacity-50' : 'border-line')}
              >
                <span className="flex min-w-0 flex-col items-start gap-1 text-[11px] text-ink-2 min-[400px]:text-xs sm:flex-row sm:items-center sm:gap-2 sm:text-[13px]">
                  <span className="h-1 w-3.5 shrink-0 rounded-full" style={{ background: s.color }} aria-hidden />
                  <span className="max-w-full truncate">{s.label}</span>
                </span>
                <span className="mt-0.5 block text-lg font-semibold sm:text-xl text-ink tabular-nums">{formatNumber(totals[s.key])}</span>
              </button>
            </li>
          )
        })}
      </ul>

      <div className="h-60" role="img" aria-label={`Activité quotidienne : ${SERIES.map((s) => `${s.label} ${formatNumber(totals[s.key])}`).join(', ')} sur la période.`}>
        <ResponsiveContainer width="100%" height="100%">
          <AreaChart data={data} margin={{ top: 8, right: 8, bottom: 0, left: -16 }}>
            <defs>
              {SERIES.map((s) => (
                <linearGradient key={s.key} id={`${gradientId}-${s.key}`} x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" stopColor={s.color} stopOpacity={0.28} />
                  <stop offset="100%" stopColor={s.color} stopOpacity={0} />
                </linearGradient>
              ))}
            </defs>
            <CartesianGrid vertical={false} stroke={AXIS.grid} />
            <XAxis dataKey="date" tickFormatter={shortDate} tick={{ fill: AXIS.text, fontSize: 12 }} tickLine={false} axisLine={{ stroke: AXIS.line }} minTickGap={24} />
            <YAxis allowDecimals={false} tick={{ fill: AXIS.text, fontSize: 12 }} tickLine={false} axisLine={false} width={48} />
            <Tooltip
              cursor={{ stroke: AXIS.text, strokeOpacity: 0.4 }}
              content={({ active, payload, label }) =>
                active && payload?.length ? (
                  <ChartTooltipBox
                    title={formatDate(String(label))}
                    rows={SERIES.filter((s) => !hidden.has(s.key)).map((s) => ({ label: s.label, color: s.color, value: Number(payload.find((p) => p.dataKey === s.key)?.value ?? 0) }))}
                  />
                ) : null
              }
            />
            {SERIES.filter((s) => !hidden.has(s.key)).map((s) => (
              <Area
                key={s.key}
                type="monotoneX"
                dataKey={s.key}
                name={s.label}
                stroke={s.color}
                strokeWidth={2}
                fill={`url(#${gradientId}-${s.key})`}
                activeDot={{ r: 4, strokeWidth: 2, stroke: AXIS.surface }}
                dot={false}
                isAnimationActive={false}
              />
            ))}
          </AreaChart>
        </ResponsiveContainer>
      </div>

      <button type="button" className="mt-2 text-[13px] text-brand hover:text-brand-dark hover:underline" aria-expanded={showTable} aria-controls={tableId} onClick={() => setShowTable((v) => !v)}>
        {showTable ? 'Masquer les données' : 'Afficher les données'}
      </button>
      {showTable && (
        <div id={tableId} className="mt-2 max-h-64 overflow-y-auto rounded-md border border-line">
          <Table>
            <caption className="sr-only">Activité quotidienne</caption>
            <thead>
              <tr>
                <Th>Date</Th>
                {SERIES.map((s) => (
                  <Th key={s.key} className="text-right">
                    {s.label}
                  </Th>
                ))}
              </tr>
            </thead>
            <tbody>
              {data.map((d) => (
                <tr key={d.date}>
                  <Td className="py-2">{formatDate(d.date)}</Td>
                  {SERIES.map((s) => (
                    <Td key={s.key} className="py-2 text-right">
                      {formatNumber(d[s.key])}
                    </Td>
                  ))}
                </tr>
              ))}
            </tbody>
          </Table>
        </div>
      )}
    </div>
  )
}
