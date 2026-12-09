import { createElement, type ReactNode } from 'react'
import { useLocation } from 'react-router'
import { NAV } from '@/app/layout/nav'

/** Icône de la rubrique courante, déduite du menu (préfixe d'URL le plus long). */
const ICON_CLASS = 'size-[22px]'

function PageIcon() {
  const { pathname } = useLocation()
  const items = NAV.flatMap((s) => s.items)
  const match = items
    .filter((i) => (i.to === '/' ? pathname === '/' : pathname === i.to || pathname.startsWith(`${i.to}/`)))
    .sort((a, b) => b.to.length - a.to.length)[0]
  if (!match) return null
  return (
    <span className="mt-0.5 flex size-11 shrink-0 items-center justify-center rounded-lg bg-brand-soft text-brand" aria-hidden>
      {createElement(match.icon, { className: ICON_CLASS })}
    </span>
  )
}

export function PageHeader({ title, subtitle, actions, badge }: { title: ReactNode; subtitle?: ReactNode; actions?: ReactNode; badge?: ReactNode }) {
  return (
    <header className="mb-6 flex flex-wrap items-start justify-between gap-4">
      <div className="flex min-w-0 items-start gap-3.5">
        <PageIcon />
        <div className="min-w-0">
        <div className="flex flex-wrap items-center gap-3">
          <h1 className="text-title font-semibold tracking-[-0.02em]">{title}</h1>
          {badge}
        </div>
        {subtitle && <p className="mt-1 text-[13px] text-ink-3">{subtitle}</p>}
        </div>
      </div>
      {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
    </header>
  )
}

export function DescriptionList({ items, cols = 3 }: { items: { label: string; value: ReactNode }[]; cols?: 2 | 3 }) {
  return (
    <dl className={cols === 3 ? 'grid gap-x-6 gap-y-4 px-5 pb-5 sm:grid-cols-2 lg:grid-cols-3' : 'grid gap-x-6 gap-y-4 px-5 pb-5 sm:grid-cols-2'}>
      {items.map((i) => (
        <div key={i.label} className="min-w-0">
          <dt className="text-meta text-ink-3">{i.label}</dt>
          <dd className="mt-0.5 break-words">{i.value}</dd>
        </div>
      ))}
    </dl>
  )
}
