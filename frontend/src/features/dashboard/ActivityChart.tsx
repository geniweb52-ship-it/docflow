import { useId, useState, type KeyboardEvent, type PointerEvent } from 'react'
import { Table, Td, Th } from '@/components/ui/table'
import type { DashboardData } from '@/lib/api/types'
import { formatDate, formatNumber } from '@/lib/format'

type Point = DashboardData['activity_series'][number]
type SeriesKey = 'entrees' | 'consultations' | 'mouvements'

const SERIES: { key: SeriesKey; label: string; help: string }[] = [
  { key: 'entrees', label: 'Entrées', help: 'boîtes et documents enregistrés' },
  { key: 'consultations', label: 'Consultations', help: 'fiches et documents ouverts' },
  { key: 'mouvements', label: 'Mouvements', help: 'déplacements, sorties et retours' },
]

const W = 600
const H = 56

/** JJ/MM, fuseau Africa/Dakar (UTC) */
const shortDate = (iso: string) => `${iso.slice(8, 10)}/${iso.slice(5, 7)}`

/**
 * Activité documentaire en petits multiples : une courbe par mesure, toutes dans l'accent unique,
 * sur un axe des dates commun. Un seul réticule synchronisé, une seule infobulle pour les trois
 * mesures, et une vue tableau (la couleur n'est jamais le seul canal).
 */
export function ActivityChart({ data }: { data: Point[] }) {
  const [index, setIndex] = useState<number | null>(null)
  const [showTable, setShowTable] = useState(false)
  const tableId = useId()
  const n = data.length
  const x = (i: number) => (n <= 1 ? W / 2 : (i / (n - 1)) * W)
  const pct = (i: number) => (n <= 1 ? 50 : (i / (n - 1)) * 100)

  function pick(e: PointerEvent<HTMLDivElement>) {
    const plot = e.currentTarget.querySelector('[data-plot]')
    if (!plot) return
    const r = plot.getBoundingClientRect()
    const ratio = Math.min(1, Math.max(0, (e.clientX - r.left) / r.width))
    setIndex(Math.round(ratio * (n - 1)))
  }
  function onKey(e: KeyboardEvent<HTMLDivElement>) {
    const step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0
    if (e.key === 'Home') setIndex(0)
    else if (e.key === 'End') setIndex(n - 1)
    else if (step) setIndex((i) => Math.min(n - 1, Math.max(0, (i ?? n - 1) + step)))
    else if (e.key === 'Escape') setIndex(null)
    else return
    e.preventDefault()
  }

  const ticks = n <= 1 ? [0] : [0, Math.round((n - 1) / 3), Math.round(((n - 1) * 2) / 3), n - 1]
  const active = index !== null ? data[index] : undefined

  return (
    <div>
      <div
        className="relative cursor-crosshair rounded-md outline-offset-4"
        tabIndex={0}
        role="group"
        aria-label="Activité quotidienne. Flèches gauche et droite pour parcourir les jours."
        onPointerMove={pick}
        onPointerLeave={() => setIndex(null)}
        onFocus={() => setIndex((i) => i ?? n - 1)}
        onBlur={() => setIndex(null)}
        onKeyDown={onKey}
      >
        {SERIES.map((s) => {
          const values = data.map((d) => d[s.key])
          const max = Math.max(1, ...values)
          const top = niceMax(max)
          const y = (v: number) => H - (v / top) * (H - 4)
          const line = values.map((v, i) => `${i ? 'L' : 'M'}${x(i).toFixed(2)},${y(v).toFixed(2)}`).join('')
          const area = `${line}L${x(n - 1)},${H}L${x(0)},${H}Z`
          const total = values.reduce((a, v) => a + v, 0)
          const last = values[n - 1] ?? 0
          return (
            <div key={s.key} className="grid grid-cols-[7.5rem_minmax(0,1fr)] items-stretch gap-4 border-b border-line-soft py-3 first:pt-0 max-sm:grid-cols-1 max-sm:gap-1">
              <div className="min-w-0">
                <div className="text-[13px] font-medium text-ink">{s.label}</div>
                <div className="text-xl font-semibold tabular-nums">{formatNumber(active ? active[s.key] : total)}</div>
                <div className="text-xs text-ink-3">{active ? `le ${formatDate(active.date)}` : 'sur la période'}</div>
              </div>
              <div className="relative h-16" data-plot>
                <span className="absolute top-0 right-0 text-xs text-ink-3 tabular-nums" aria-hidden>
                  {formatNumber(top)}
                </span>
                <svg viewBox={`0 0 ${W} ${H}`} preserveAspectRatio="none" className="absolute inset-x-0 bottom-0 h-14 w-full overflow-visible" aria-hidden>
                  <line x1="0" x2={W} y1={H} y2={H} className="stroke-line" strokeWidth="1" vectorEffect="non-scaling-stroke" />
                  <line x1="0" x2={W} y1={y(top)} y2={y(top)} className="stroke-line-soft" strokeWidth="1" vectorEffect="non-scaling-stroke" />
                  <path d={area} className="fill-brand/10" />
                  <path d={line} fill="none" className="stroke-brand" strokeWidth="2" strokeLinejoin="round" strokeLinecap="round" vectorEffect="non-scaling-stroke" />
                </svg>
                {/* Point final ou point survolé : 8 px, anneau de 2 px couleur surface */}
                {(() => {
                  const i = index ?? n - 1
                  const v = values[i] ?? 0
                  return (
                    <span
                      aria-hidden
                      className="pointer-events-none absolute size-2.5 -translate-x-1/2 translate-y-1/2 rounded-full bg-brand ring-2 ring-paper-surface"
                      style={{ left: `${pct(i)}%`, bottom: `${(v / top) * (H - 4)}px` }}
                    />
                  )
                })()}
                {index === null && (
                  <span className="sr-only">
                    {s.label} : {formatNumber(total)} sur la période, {formatNumber(last)} le dernier jour.
                  </span>
                )}
              </div>
            </div>
          )
        })}

        {/* Réticule commun aux trois mesures */}
        {index !== null && (
          <div aria-hidden className="pointer-events-none absolute inset-y-0 right-0 left-[calc(7.5rem+1rem)] max-sm:left-0">
            <span className="absolute inset-y-0 w-px bg-ink-3/50" style={{ left: `${pct(index)}%` }} />
          </div>
        )}
        {active && (
          <div
            role="status"
            className="pointer-events-none absolute -top-2 z-10 min-w-44 -translate-y-full rounded-md border border-line bg-paper-surface px-3 py-2 text-[13px] shadow-overlay"
            style={{ left: `clamp(0px, calc(7.5rem + 1rem + (100% - 8.5rem) * ${pct(index!) / 100} - 5.5rem), calc(100% - 11rem))` }}
          >
            <div className="mb-1 text-xs text-ink-3">{formatDate(active.date)}</div>
            {SERIES.map((s) => (
              <div key={s.key} className="flex items-center justify-between gap-4">
                <span className="flex items-center gap-2 text-ink-2">
                  <span className="h-0.5 w-3 rounded bg-brand" aria-hidden />
                  {s.label}
                </span>
                <span className="font-semibold text-ink tabular-nums">{formatNumber(active[s.key])}</span>
              </div>
            ))}
          </div>
        )}
      </div>

      {/* Axe des dates commun */}
      <div className="relative mt-1 ml-[calc(7.5rem+1rem)] h-5 text-xs text-ink-3 tabular-nums max-sm:ml-0" aria-hidden>
        {ticks.map((t, k) => (
          <span key={t} className="absolute top-0" style={{ left: `${pct(t)}%`, transform: k === 0 ? 'none' : k === ticks.length - 1 ? 'translateX(-100%)' : 'translateX(-50%)' }}>
            {data[t] ? shortDate(data[t].date) : ''}
          </span>
        ))}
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

function niceMax(v: number) {
  const p = 10 ** Math.floor(Math.log10(v))
  const m = v / p
  return (m <= 1 ? 1 : m <= 2 ? 2 : m <= 2.5 ? 2.5 : m <= 5 ? 5 : 10) * p
}
