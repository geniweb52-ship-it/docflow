import { useCallback, useEffect, useRef, useState, type KeyboardEvent } from 'react'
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
  const listRef = useRef<HTMLDivElement>(null)
  // Sur téléphone, la barre défile : un fondu signale les onglets cachés de chaque côté
  const [hidden, setHidden] = useState({ left: false, right: false })
  const measure = useCallback(() => {
    const el = listRef.current
    if (!el) return
    setHidden({ left: el.scrollLeft > 2, right: el.scrollLeft + el.clientWidth < el.scrollWidth - 2 })
  }, [])
  useEffect(() => {
    const el = listRef.current
    if (!el) return
    measure()
    if (typeof ResizeObserver === 'undefined') return
    const ro = new ResizeObserver(measure)
    ro.observe(el)
    return () => ro.disconnect()
  }, [measure, tabs.length])
  // Garde l'onglet actif visible dans la barre (sans faire défiler la page)
  useEffect(() => {
    const list = listRef.current
    const tab = refs.current[tabs.findIndex((t) => t.key === value)]
    if (!list || !tab) return
    const left = tab.offsetLeft // la barre est `relative` : c'est le parent de référence
    if (left < list.scrollLeft) list.scrollLeft = left - 16
    else if (left + tab.offsetWidth > list.scrollLeft + list.clientWidth) list.scrollLeft = left + tab.offsetWidth - list.clientWidth + 16
  }, [value, tabs])
  const mask =
    hidden.left && hidden.right
      ? 'linear-gradient(to right, transparent, #000 2rem, #000 calc(100% - 2rem), transparent)'
      : hidden.right
        ? 'linear-gradient(to right, #000 calc(100% - 2.5rem), transparent)'
        : hidden.left
          ? 'linear-gradient(to left, #000 calc(100% - 2.5rem), transparent)'
          : undefined
  function onKey(e: KeyboardEvent, i: number) {
    const dir = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0
    if (!dir) return
    e.preventDefault()
    const next = (i + dir + tabs.length) % tabs.length
    refs.current[next]?.focus()
    onChange(tabs[next]!.key)
  }
  return (
    <div
      ref={listRef}
      role="tablist"
      aria-label={label}
      onScroll={measure}
      style={mask ? { maskImage: mask, WebkitMaskImage: mask } : undefined}
      className="relative mb-5 flex gap-1 overflow-x-auto border-b border-line [scrollbar-width:none]"
    >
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
