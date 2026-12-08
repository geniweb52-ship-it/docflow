import { useRef, type KeyboardEvent } from 'react'
import { cn } from '@/lib/utils'

/** Onglets accessibles (flèches gauche/droite). L'état est porté par le parent (souvent l'URL). */
export function Tabs<K extends string>({
  tabs,
  value,
  onChange,
  label,
}: {
  tabs: { key: K; label: string; count?: number; tone?: 'danger' }[]
  value: K
  onChange: (k: K) => void
  label: string
}) {
  const refs = useRef<(HTMLButtonElement | null)[]>([])
  function onKey(e: KeyboardEvent, i: number) {
    const dir = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0
    if (!dir) return
    e.preventDefault()
    const next = (i + dir + tabs.length) % tabs.length
    refs.current[next]?.focus()
    onChange(tabs[next]!.key)
  }
  return (
    <div role="tablist" aria-label={label} className="mb-5 flex gap-1 overflow-x-auto border-b border-line">
      {tabs.map((t, i) => {
        const active = t.key === value
        return (
          <button
            key={t.key}
            ref={(el) => {
              refs.current[i] = el
            }}
            role="tab"
            type="button"
            aria-selected={active}
            tabIndex={active ? 0 : -1}
            onKeyDown={(e) => onKey(e, i)}
            onClick={() => onChange(t.key)}
            className={cn(
              '-mb-px flex items-center gap-2 border-b-2 px-3 py-2.5 text-sm whitespace-nowrap',
              active ? 'border-brand font-medium text-brand-dark' : 'border-transparent text-ink-2 hover:text-ink',
            )}
          >
            {t.label}
            {t.count !== undefined && (
              <span className={cn('rounded px-1.5 text-xs tabular-nums', t.tone === 'danger' && t.count > 0 ? 'bg-danger-soft text-danger' : 'bg-paper-hover text-ink-2')}>{t.count}</span>
            )}
          </button>
        )
      })}
    </div>
  )
}
