import { useTranslation } from 'react-i18next'
import type { HistoryEntry } from '@/lib/api/types'
import { formatDateTime } from '@/lib/format'
import { EmptyState } from './QueryState'

/** Historique d'un objet (CDC §4.3). */
export function AuditTimeline({ entries }: { entries: HistoryEntry[] }) {
  const { t } = useTranslation()
  if (!entries.length) return <EmptyState>{t('timeline.empty')}</EmptyState>
  return (
    <ol className="mx-5 border-t border-line">
      {entries.map((h) => (
        <li key={h.id} className="border-b border-line py-3 last:border-b-0">
          <div className="flex justify-between gap-3">
            <span className="font-medium">{h.title}</span>
            <time dateTime={h.occurred_at} className="text-sm whitespace-nowrap text-ink-3 tabular-nums">
              {formatDateTime(h.occurred_at)}
            </time>
          </div>
          <p className="mt-0.5 text-sm text-ink-2">{h.detail}</p>
          <p className="text-sm text-ink-3">{h.actor}</p>
        </li>
      ))}
    </ol>
  )
}
