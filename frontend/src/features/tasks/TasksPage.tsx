import { useQuery } from '@tanstack/react-query'
import { AlertTriangle, ArrowRight } from 'lucide-react'
import { Link } from 'react-router'
import { PageHeader } from '@/components/PageHeader'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { Badge, type BadgeTone } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { useCan } from '@/features/auth/api'
import { api } from '@/lib/api/client'
import type { Task, TaskKind } from '@/lib/api/types'

const KINDS: Record<TaskKind, { label: string; section: string; tone: BadgeTone }> = {
  integrite: { label: 'Intégrité', section: 'Alertes d’intégrité', tone: 'danger' },
  retour: { label: 'Mes emprunts', section: 'Mes emprunts à rendre', tone: 'danger' },
  retard: { label: 'Retard', section: 'Prêts en retard à relancer', tone: 'danger' },
  pret: { label: 'Prêt', section: 'Demandes de prêt à examiner', tone: 'primary' },
  remise: { label: 'Remise', section: 'Prêts approuvés à remettre', tone: 'primary' },
  conservation: { label: 'Conservation', section: 'Échéances de conservation', tone: 'warning' },
  elimination: { label: 'Élimination', section: 'Éliminations à valider', tone: 'warning' },
  inventaire: { label: 'Inventaire', section: 'Écarts d’inventaire', tone: 'neutral' },
  comptes: { label: 'Comptes', section: 'Revue des comptes', tone: 'warning' },
}
const ORDER: TaskKind[] = ['integrite', 'retour', 'retard', 'pret', 'remise', 'conservation', 'elimination', 'inventaire', 'comptes']

/** File de travail de l'utilisateur : tout ce qui attend une action de sa part. */
export default function TasksPage() {
  const canRequest = useCan('loan.request')
  const query = useQuery({ queryKey: ['tasks'], queryFn: ({ signal }) => api.get<{ data: Task[] }>('/tasks', undefined, signal).then((r) => r.data), refetchInterval: 60_000 })

  if (query.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />
  const tasks = query.data
  const urgent = tasks.filter((t) => t.urgent).length

  return (
    <div className="mx-auto max-w-5xl">
      <PageHeader
        title="Mes tâches"
        subtitle={tasks.length ? `${tasks.length} tâche(s) en attente${urgent ? `, dont ${urgent} urgente(s)` : ''}.` : 'Rien ne vous attend pour le moment.'}
      />
      {tasks.length === 0 ? (
        <Card>
          <EmptyState>
            Aucune tâche en attente.
            {canRequest && (
              <>
                {' '}
                Suivez vos demandes dans{' '}
                <Link to="/archives/prets?tab=miennes" className="text-brand hover:underline">
                  mes prêts
                </Link>
                .
              </>
            )}
          </EmptyState>
        </Card>
      ) : (
        <div className="space-y-6">
          {ORDER.map((kind) => {
            const group = tasks.filter((t) => t.kind === kind)
            if (!group.length) return null
            return (
              <Card key={kind} aria-labelledby={`tasks-${kind}`}>
                <CardHeader titleId={`tasks-${kind}`} title={KINDS[kind].section} action={<Badge tone={KINDS[kind].tone}>{group.length}</Badge>} />
                <ul className="border-t border-line">
                  {group.map((t) => (
                    <li key={t.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line px-5 py-3 last:border-b-0">
                      <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                          {t.urgent && <AlertTriangle className="size-4 text-danger" aria-label="Urgent" />}
                          <span className="font-medium">{t.title}</span>
                        </div>
                        <p className="text-sm text-ink-3">
                          <span className="ref">{t.reference}</span> · {t.context}
                        </p>
                      </div>
                      <span className={`text-sm whitespace-nowrap tabular-nums ${t.urgent ? 'font-semibold text-danger' : 'text-ink-3'}`}>{t.due_label}</span>
                      <Button asChild variant={t.urgent ? 'danger' : 'outline'} size="sm">
                        <Link to={t.href}>
                          {t.action} <ArrowRight />
                        </Link>
                      </Button>
                    </li>
                  ))}
                </ul>
              </Card>
            )
          })}
        </div>
      )}
    </div>
  )
}
