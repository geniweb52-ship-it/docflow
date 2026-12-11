import { useMutation, useQuery } from '@tanstack/react-query'
import { lazy, Suspense } from 'react'
import {
  Archive,
  Bell,
  ArrowDownRight,
  ArrowLeftRight,
  ArrowRight,
  ArrowUpRight,
  ChevronRight,
  ClipboardCheck,
  Clock,
  Download,
  FileText,
  FolderOpen,
  Plus,
  Settings,
  Trash2,
  Warehouse,
  type LucideIcon,
} from 'lucide-react'
import { Link } from 'react-router'
import { PageHeader } from '@/components/PageHeader'
import { ExportMenu, type ExportFormat } from '@/components/ExportMenu'
import { PermissionGate } from '@/components/PermissionGate'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { toast } from '@/components/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Select } from '@/components/ui/input'
import { useCan } from '@/features/auth/api'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import { documentTypesQuery, servicesQuery } from '@/features/common/referentials'
import { downloadFile } from '@/lib/api/files'
import type { DashboardData, DashboardPeriod, DashboardVolume } from '@/lib/api/types'
import { formatBytes, formatDateTime, formatLongDate, formatNumber } from '@/lib/format'
import { useUrlState } from '@/lib/useUrlState'
import { cn } from '@/lib/utils'
import { SERIES_COLORS } from '@/components/charts/palette'
import { type DashboardFilters, dashboardParams, dashboardQuery, PERIODS } from './api'

// Recharts (≈ 130 ko compressés) arrive dans un fichier à part : les indicateurs s'affichent sans l'attendre.
// Le téléchargement démarre dès l'ouverture de la page, en même temps que l'appel à l'API.
const loadActivityChart = () => import('./ActivityChart')
const loadDonutCard = () => import('./DashboardCharts')
const ActivityChart = lazy(() => loadActivityChart().then((m) => ({ default: m.ActivityChart })))
const DonutCard = lazy(() => loadDonutCard().then((m) => ({ default: m.DonutCard })))

export default function DashboardPage() {
  void loadActivityChart()
  void loadDonutCard()
  const { values, set } = useUrlState(['periode', 'service', 'type'] as const, { periode: 'mois' })
  const period = (PERIODS.some((p) => p.key === values.periode) ? values.periode : 'mois') as DashboardPeriod
  const filters: DashboardFilters = { period, service: values.service, type: values.type }
  const query = useQuery(dashboardQuery(filters))
  const services = useQuery(servicesQuery)
  const types = useQuery({ ...documentTypesQuery, retry: false })
  const canExport = useCan('export.run')
  const exportCsv = useMutation({
    mutationFn: (format: ExportFormat) => downloadFile('/reports/dashboard/export', { query: { ...dashboardParams(filters), format }, filename: `tableau-de-bord.${format}` }),
    onSuccess: () => toast('Export terminé.'),
    onError: (e) => toast(errorMessage(e), 'error'),
  })

  return (
    <div className="mx-auto max-w-[1360px]">
      <PageHeader
        title="Tableau de bord"
        subtitle={
          query.data
            ? `Vue d’ensemble de votre patrimoine documentaire · ${query.data.site_label} · ${formatLongDate(query.data.generated_at)}`
            : 'Vue d’ensemble de votre patrimoine documentaire'
        }
        actions={
          <>
            <label className="sr-only" htmlFor="dashboard-period">
              Période
            </label>
            <Select id="dashboard-period" value={period} onChange={(e) => set({ periode: e.target.value })} className="h-10 max-sm:h-11">
              {PERIODS.map((p) => (
                <option key={p.key} value={p.key}>
                  {p.label}
                </option>
              ))}
            </Select>
            <label className="sr-only" htmlFor="dashboard-service">
              Service
            </label>
            <Select id="dashboard-service" value={values.service} onChange={(e) => set({ service: e.target.value })} className="h-10 max-sm:h-11">
              <option value="">Tous les services</option>
              {services.data?.map((s) => (
                <option key={s.id} value={s.code}>
                  {s.name}
                </option>
              ))}
            </Select>
            {types.data && (
              <>
                <label className="sr-only" htmlFor="dashboard-type">
                  Type de document
                </label>
                <Select id="dashboard-type" value={values.type} onChange={(e) => set({ type: e.target.value })} className="h-10 max-sm:h-11">
                  <option value="">Tous les types</option>
                  {types.data.map((t) => (
                    <option key={t.id} value={t.code}>
                      {t.label}
                    </option>
                  ))}
                </Select>
              </>
            )}
            {canExport && (
              <ExportMenu pending={exportCsv.isPending} onExport={(format) => exportCsv.mutate(format)} />
            )}
            <PermissionGate permission="document.create">
              <Button asChild>
                <Link to="/documents/depot">
                  <Plus /> Nouveau dépôt
                </Link>
              </Button>
            </PermissionGate>
          </>
        }
      />

      {query.isPending ? (
        <Loading />
      ) : query.isError ? (
        <ErrorState error={query.error} onRetry={() => void query.refetch()} />
      ) : (
        <div className={cn('transition-opacity', query.isPlaceholderData && 'opacity-60')} aria-busy={query.isPlaceholderData}>
          {values.type && <p className="mb-3 text-meta text-ink-3">Filtre par type : seuls les documents sont comptés (une boîte n’a pas de type documentaire).</p>}
          <Dashboard data={query.data} />
        </div>
      )}
    </div>
  )
}

function Dashboard({ data }: { data: DashboardData }) {
  const { kpis } = data
  return (
    <>
      <section className="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4" aria-label="Indicateurs clés">
        <Kpi accent={SERIES_COLORS[0]} icon={Archive} label="Boîtes archivées" value={kpis.boxes.value} delta={kpis.boxes.delta_pct} period={data.period.previous_label} />
        <Kpi accent={SERIES_COLORS[5]} icon={FolderOpen} label="Dossiers" value={kpis.folders.value} delta={kpis.folders.delta_pct} period={data.period.previous_label} />
        <Kpi
          accent="#6a4ce2"
          icon={FileText}
          label="Documents numériques"
          value={kpis.documents.value}
          delta={kpis.documents.delta_pct}
          period={data.period.previous_label}
          extra={[formatBytes(kpis.documents.size_bytes), kpis.documents.quarantined ? `${kpis.documents.quarantined} en quarantaine` : ''].filter(Boolean).join(' · ')}
        />
        <Kpi
          accent={SERIES_COLORS[1]}
          icon={Clock}
          label="Prêts en cours"
          value={kpis.loans.value}
          note={kpis.loans.overdue ? <Badge tone="danger">dont {kpis.loans.overdue} en retard</Badge> : <span className="text-meta text-ink-3">aucun retard</span>}
        />
      </section>

      <div className="mt-4 grid gap-4 sm:mt-6 sm:gap-6 lg:grid-cols-3">
        <Card aria-labelledby="activity-title" className="min-w-0 lg:col-span-2">
          <CardHeader titleId="activity-title" title="Activité documentaire" action={<span className="text-meta text-ink-3">{data.period.label}</span>} />
          <div className="px-4 pb-4 sm:px-5">
            <Suspense fallback={<div className="h-[296px] animate-pulse rounded-md bg-paper-hover" aria-hidden />}>
              <ActivityChart data={data.activity_series} />
            </Suspense>
          </div>
        </Card>
        <ServicesDonut rows={data.by_service.map((r) => ({ key: r.service, label: r.service, count: r.count }))} />
      </div>

      <div className="mt-4 grid gap-4 sm:mt-6 sm:gap-6 lg:grid-cols-3">
        <div className="min-w-0 lg:col-span-2">
          <RecentActivity rows={data.recent} />
        </div>
        <div className="min-w-0 space-y-4 sm:space-y-6">
          <Pending items={data.pending} />
          {data.system && <SystemInfo system={data.system} />}
        </div>
      </div>

      <Alerts overdue={data.overdue} pending={data.pending} />
    </>
  )
}

function ServicesDonut({ rows }: { rows: DashboardVolume[] }) {
  const title = 'Répartition par service'
  return (
    <Suspense
      fallback={
        <Card aria-labelledby="services-title">
          <CardHeader titleId="services-title" title={title} />
          <div className="px-5 pb-5">
            <div className="mx-auto h-40 w-40 animate-pulse rounded-full bg-paper-hover" aria-hidden />
          </div>
        </Card>
      }
    >
      <DonutCard id="services" title={title} unit="éléments" rows={rows} />
    </Suspense>
  )
}

function Kpi({
  accent,
  icon: Icon,
  label,
  value,
  delta,
  period,
  extra,
  note,
}: {
  accent: string
  icon: LucideIcon
  label: string
  value: number
  delta?: number | null
  period?: string
  extra?: string
  note?: React.ReactNode
}) {
  const up = (delta ?? 0) >= 0
  return (
    <div className="min-w-0 rounded-lg border border-line border-b-[3px] bg-paper-surface px-4 py-3.5 shadow-card sm:px-5 sm:py-4" style={{ borderBottomColor: accent }}>
      <span className="flex size-10 items-center justify-center rounded-lg" style={{ background: `${accent}1a`, color: accent }} aria-hidden>
        <Icon className="size-5" />
      </span>
      <div className="mt-3 text-[13px] font-medium text-ink-2">{label}</div>
      <div className="text-2xl font-semibold tabular-nums sm:text-kpi">{formatNumber(value)}</div>
      <div className="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-meta text-ink-3">
        {delta !== undefined && delta !== null && (
          <span className={cn('inline-flex items-center gap-0.5 font-medium tabular-nums', up ? 'text-success' : 'text-danger')}>
            {up ? <ArrowUpRight className="size-3.5" aria-hidden /> : <ArrowDownRight className="size-3.5" aria-hidden />}
            <span className="sr-only">{up ? 'en hausse de' : 'en baisse de'}</span>
            {up ? '+' : '−'}
            {Math.abs(delta)} %
          </span>
        )}
        {delta !== undefined && delta !== null && <span>{period}</span>}
        {extra && <span>· {extra}</span>}
        {note}
      </div>
    </div>
  )
}

function Pending({ items: all }: { items: DashboardData['pending'] }) {
  const items = all.filter((i) => i.count > 0)
  const total = items.reduce((a, i) => a + i.count, 0)
  return (
    <Card aria-labelledby="pending-title">
      <CardHeader
        titleId="pending-title"
        title="Tâches en attente"
        action={
          <Link to="/taches" className="text-[13px] text-brand hover:text-brand-dark hover:underline">
            Tout voir
          </Link>
        }
      />
      {items.length === 0 || total === 0 ? (
        <EmptyState>Rien ne vous attend.</EmptyState>
      ) : (
        <ul className="border-t border-line-soft">
          {items.map((i) => (
            <li key={i.key} className="border-b border-line-soft last:border-b-0">
              <Link to={i.href} className="flex min-h-11 items-center gap-3 px-5 py-2.5 hover:bg-paper-hover">
                <span className={cn('min-w-7 rounded bg-paper-hover px-1.5 text-center text-[13px] font-semibold tabular-nums', i.count ? 'text-ink' : 'text-ink-3')}>{i.count}</span>
                <span className={cn('flex-1 text-[13px]', i.count ? 'text-ink' : 'text-ink-3')}>{i.label}</span>
                <ChevronRight className="size-4 text-ink-3" aria-hidden />
              </Link>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}

/** Bandeau d'alertes : prêts en retard et échéances à traiter, avec relance des emprunteurs pour les valideurs. */
function Alerts({ overdue, pending }: { overdue: DashboardData['overdue']; pending: DashboardData['pending'] }) {
  const canApprove = useCan('loan.approve')
  const remind = useMutation({
    mutationFn: () => api.post<{ data: { sent: number } }>('/loans/remind-overdue'),
    onSuccess: (r) => toast(`${r.data.sent} relance(s) envoyée(s) aux emprunteurs.`),
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  const items = [
    ...(overdue.count > 0 ? [{ key: 'overdue', label: `${overdue.count} prêt(s) en retard${overdue.oldest_days !== null ? ` (le plus ancien : ${overdue.oldest_days} j)` : ''}`, href: overdue.href }] : []),
    ...pending.filter((p) => p.count > 0).map((p) => ({ key: p.key, label: `${p.count} · ${p.label}`, href: p.href })),
  ].slice(0, 4)
  if (items.length === 0) return null
  return (
    <section aria-labelledby="alerts-title" className="mt-4 flex flex-col gap-3 rounded-lg border border-brand/20 bg-brand-soft px-4 py-3 sm:mt-6 sm:flex-row sm:items-center sm:px-5">
      <span className="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand text-white" aria-hidden>
        <Bell className="size-4" />
      </span>
      <div className="min-w-0 flex-1">
        <h2 id="alerts-title" className="text-sm font-semibold text-ink">
          Alertes ({items.length})
        </h2>
        <ul className="mt-0.5 flex flex-wrap gap-x-4 gap-y-1 text-[13px] text-ink-2">
          {items.map((i) => (
            <li key={i.key}>
              <Link to={i.href} className="hover:text-brand hover:underline">
                {i.label}
              </Link>
            </li>
          ))}
        </ul>
      </div>
      {canApprove && overdue.count > 0 && (
        <Button variant="outline" size="sm" disabled={remind.isPending} onClick={() => remind.mutate()}>
          Relancer les emprunteurs
        </Button>
      )}
    </section>
  )
}

function SystemInfo({ system }: { system: NonNullable<DashboardData['system']> }) {
  const pct = Math.round((system.disk_used_bytes / system.disk_total_bytes) * 100)
  const level = pct >= 90 ? 'danger' : pct >= 80 ? 'warning' : 'ok'
  return (
    <Card aria-labelledby="system-title">
      <CardHeader titleId="system-title" title="Informations" />
      <dl className="space-y-3 px-5 pb-5 text-[13px]">
        <div className="flex items-center justify-between gap-3">
          <dt className="text-ink-2">Service DocFlow</dt>
          <dd>{system.api_ok ? <Badge tone="success">Opérationnel</Badge> : <Badge tone="danger">Incident</Badge>}</dd>
        </div>
        <div className="flex items-center justify-between gap-3">
          <dt className="text-ink-2">Dernière sauvegarde</dt>
          <dd className="text-ink tabular-nums">{system.last_backup_at ? formatDateTime(system.last_backup_at) : 'Non renseignée'}</dd>
        </div>
        <div>
          <div className="flex items-center justify-between gap-3">
            <dt className="text-ink-2">Espace de stockage</dt>
            <dd className="flex items-center gap-2 text-ink tabular-nums">
              {level === 'danger' && <Badge tone="danger">Critique</Badge>}
              {level === 'warning' && <Badge tone="warning">À surveiller</Badge>}
              {pct} %
            </dd>
          </div>
          <div className="mt-1.5 h-2 rounded-sm bg-paper-hover" role="meter" aria-valuemin={0} aria-valuemax={100} aria-valuenow={pct} aria-label="Espace de stockage utilisé">
            <div className={cn('h-full rounded-sm', level === 'danger' ? 'bg-danger' : level === 'warning' ? 'bg-warning' : 'bg-brand')} style={{ width: `${pct}%` }} />
          </div>
          <p className="mt-1 text-xs text-ink-3 tabular-nums">
            {formatBytes(system.disk_used_bytes)} utilisés sur {formatBytes(system.disk_total_bytes)}
          </p>
        </div>
      </dl>
    </Card>
  )
}

const OBJECT_ICONS: Record<string, LucideIcon> = {
  document: FileText,
  box: Archive,
  folder: FolderOpen,
  loan: Clock,
  movement: ArrowLeftRight,
  inventory: ClipboardCheck,
  disposal: Trash2,
  report: Download,
  location: Warehouse,
  user: Settings,
}

const TONE_DOT: Record<string, string> = { success: 'bg-success', warning: 'bg-warning', danger: 'bg-danger', primary: 'bg-brand', neutral: 'bg-ink-4' }

/** Activité récente en frise : pastille selon le statut, heure, action, élément et auteur. */
function RecentActivity({ rows }: { rows: DashboardData['recent'] }) {
  const canAudit = useCan('audit.view')
  return (
    <Card aria-labelledby="recent-title">
      <CardHeader
        titleId="recent-title"
        title="Activité récente"
        action={
          canAudit && (
            <Link to="/audit" className="inline-flex items-center gap-1 text-[13px] text-brand hover:text-brand-dark hover:underline">
              Voir tout <ArrowRight className="size-3.5" aria-hidden />
            </Link>
          )
        }
      />
      {rows.length === 0 ? (
        <EmptyState>Aucune activité récente.</EmptyState>
      ) : (
        <ol className="px-4 pb-4 sm:px-5">
          {rows.map((r) => {
            const Icon = OBJECT_ICONS[r.object_type] ?? FileText
            return (
              <li key={r.id} className="relative flex gap-3 pb-4 last:pb-0 before:absolute before:top-7 before:bottom-0 before:left-[15px] before:w-px before:bg-line last:before:hidden">
                <span className="relative flex size-8 shrink-0 items-center justify-center rounded-full bg-paper-hover text-ink-2" aria-hidden>
                  <Icon className="size-4" />
                  <span className={cn('absolute -right-0.5 -bottom-0.5 size-2.5 rounded-full ring-2 ring-paper-surface', TONE_DOT[r.status.tone] ?? 'bg-ink-4')} />
                </span>
                <div className="min-w-0 flex-1 pt-0.5">
                  <div className="flex flex-wrap items-baseline justify-between gap-x-3">
                    <span className="font-medium text-ink">{r.action_label}</span>
                    <time dateTime={r.occurred_at} className="text-meta whitespace-nowrap text-ink-3">
                      {formatDateTime(r.occurred_at)}
                    </time>
                  </div>
                  <div className="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-ink-3">
                    {r.element && <span className="ref text-ink-2">{r.element}</span>}
                    <span>par {r.actor}</span>
                    <span className="sr-only">Statut : {r.status.label}</span>
                  </div>
                </div>
              </li>
            )
          })}
        </ol>
      )}
    </Card>
  )
}
