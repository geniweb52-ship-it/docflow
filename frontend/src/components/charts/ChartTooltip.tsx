import { formatNumber } from '@/lib/format'

export interface TooltipRow {
  label: string
  value: number
  color: string
  suffix?: string
}

/** Infobulle commune aux graphiques : titre, puis une ligne par série (pastille de couleur + libellé + valeur). */
export function ChartTooltipBox({ title, rows }: { title?: string; rows: TooltipRow[] }) {
  return (
    <div className="min-w-44 rounded-md border border-line bg-paper-surface px-3 py-2 text-[13px] shadow-overlay">
      {title && <div className="mb-1 text-xs text-ink-3">{title}</div>}
      {rows.map((r) => (
        <div key={r.label} className="flex items-center justify-between gap-4">
          <span className="flex items-center gap-2 text-ink-2">
            <span className="size-2.5 rounded-full" style={{ background: r.color }} aria-hidden />
            {r.label}
          </span>
          <span className="font-semibold text-ink tabular-nums">
            {formatNumber(r.value)}
            {r.suffix && <span className="font-normal text-ink-3"> {r.suffix}</span>}
          </span>
        </div>
      ))}
    </div>
  )
}
