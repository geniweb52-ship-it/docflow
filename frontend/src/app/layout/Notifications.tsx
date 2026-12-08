import * as Popover from '@radix-ui/react-popover'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { ErrorState, Loading } from '@/components/QueryState'
import { Button } from '@/components/ui/button'
import { mustEnrolMfa, useMe } from '@/features/auth/api'
import { api } from '@/lib/api/client'
import type { NotificationItem } from '@/lib/api/types'
import { formatDateTime } from '@/lib/format'
import { cn } from '@/lib/utils'

const KEY = ['notifications'] as const

/** Cloche de notifications (fin d'export, prêt approuvé, rappel…). Interrogée toutes les minutes. */
export function Notifications() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const navigate = useNavigate()
  const [open, setOpen] = useState(false)
  const { data: me } = useMe()
  const query = useQuery({ queryKey: KEY, enabled: !mustEnrolMfa(me), queryFn: ({ signal }) => api.get<{ data: NotificationItem[] }>('/notifications', undefined, signal).then((r) => r.data), refetchInterval: 60_000 })
  const markRead = useMutation({
    mutationFn: (ids?: string[]) => api.post<void>('/notifications/read', { ids }),
    onMutate: (ids) => qc.setQueryData<NotificationItem[]>(KEY, (list) => list?.map((n) => (!ids || ids.includes(n.id) ? { ...n, read: true } : n))),
    onSettled: () => void qc.invalidateQueries({ queryKey: KEY }),
  })
  const unread = query.data?.filter((n) => !n.read).length ?? 0

  function openItem(n: NotificationItem) {
    if (!n.read) markRead.mutate([n.id])
    if (n.href) {
      setOpen(false)
      navigate(n.href)
    }
  }

  return (
    <Popover.Root open={open} onOpenChange={setOpen}>
      <Popover.Trigger asChild>
        <Button variant="ghost" size="icon" className="relative" aria-label={unread ? t('notifications.unreadLabel', { count: unread }) : t('notifications.title')}>
          <Bell className="size-4" />
          {unread > 0 && <span className="absolute top-1 right-1 flex min-w-4 items-center justify-center rounded bg-danger px-1 text-[11px] leading-4 font-semibold text-white tabular-nums">{unread > 9 ? '9+' : unread}</span>}
        </Button>
      </Popover.Trigger>
      <Popover.Portal>
        <Popover.Content align="end" sideOffset={8} className="z-50 w-[min(24rem,calc(100vw-2rem))] rounded-lg border border-line bg-paper-surface shadow-overlay">
          <div className="flex items-center justify-between border-b border-line px-4 py-3">
            <h2 className="font-semibold">{t('notifications.title')}</h2>
            {unread > 0 && (
              <Button variant="link" size="sm" onClick={() => markRead.mutate(undefined)}>
                {t('notifications.markAllRead')}
              </Button>
            )}
          </div>
          <div className="max-h-96 overflow-y-auto">
            {query.isPending ? (
              <Loading />
            ) : query.isError ? (
              <ErrorState error={query.error} onRetry={() => void query.refetch()} />
            ) : query.data.length === 0 ? (
              <p className="px-4 py-8 text-center text-sm text-ink-3">{t('notifications.empty')}</p>
            ) : (
              <ul>
                {query.data.map((n) => (
                  <li key={n.id} className="border-b border-line last:border-b-0">
                    <button type="button" onClick={() => openItem(n)} className={cn('flex w-full gap-3 px-4 py-3 text-left hover:bg-paper-hover', !n.read && 'bg-paper')}>
                      <span className={cn('mt-1.5 size-2 shrink-0 rounded-full', n.read ? 'bg-transparent' : 'bg-brand')} aria-hidden />
                      <span className="min-w-0">
                        <span className={cn('block text-sm', !n.read && 'font-semibold')}>
                          {n.title}
                          {!n.read && <span className="sr-only">{t('notifications.unreadSuffix')}</span>}
                        </span>
                        <span className="block text-sm text-ink-2">{n.body}</span>
                        <time dateTime={n.created_at} className="block text-xs text-ink-3 tabular-nums">
                          {formatDateTime(n.created_at)}
                        </time>
                      </span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
          </div>
        </Popover.Content>
      </Popover.Portal>
    </Popover.Root>
  )
}
