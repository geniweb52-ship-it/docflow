import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/utils'

export function Pagination({ page, last, onPage, total }: { page: number; last: number; onPage: (p: number) => void; total?: number }) {
  const { t } = useTranslation()
  if (last <= 1) return total !== undefined ? <p className="px-5 py-3 text-xs text-ink-3">{t('common.items', { count: total })}</p> : null
  const pages = [...new Set([1, page - 1, page, page + 1, last].filter((p) => p >= 1 && p <= last))].sort((a, b) => a - b)
  return (
    <nav aria-label={t('common.pagination')} className="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
      {total !== undefined ? <span className="text-xs text-ink-3">{t('common.items', { count: total })}</span> : <span />}
      <div className="flex gap-2">
        {pages.map((p, i) => (
          <span key={p} className="flex items-center gap-2">
            {i > 0 && p - pages[i - 1]! > 1 && <span className="text-ink-3">…</span>}
            <button
              type="button"
              onClick={() => onPage(p)}
              aria-current={p === page ? 'page' : undefined}
              aria-label={t('common.page', { page: p })}
              className={cn('size-8 rounded-md border text-sm tabular-nums max-sm:size-11', p === page ? 'border-ink bg-ink text-white' : 'border-line-strong bg-paper-surface hover:bg-paper-hover')}
            >
              {p}
            </button>
          </span>
        ))}
      </div>
    </nav>
  )
}
