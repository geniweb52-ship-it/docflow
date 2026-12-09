import { useMutation, useQuery } from '@tanstack/react-query'
import {
  Archive,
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
import { Table, Td, Th } from '@/components/ui/table'
import { useCan } from '@/features/auth/api'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import { documentTypesQuery, servicesQuery } from '@/features/common/referentials'
import { downloadFile } from '@/lib/api/files'
import type { DashboardData, DashboardPeriod, DashboardStorageLine, DashboardVolume } from '@/lib/api/types'
import { formatBytes, formatDateTime, formatLongDate, formatNumber } from '@/lib/format'
import { useUrlState } from '@/lib/useUrlState'
import { cn } from '@/lib/utils'
import { SERIES_COLORS } from '@/components/charts/palette'
import { ActivityChart } from './ActivityChart'
import { DonutCard, RankedBarsCard } from './DashboardCharts'
import { type DashboardFilters, dashboardParams, dashboardQuery, PERIODS } from './api'

export default function DashboardPage() {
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
      <section className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Indicateurs clés">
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

      <div className="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1fr)_20rem] 2xl:grid-cols-[minmax(0,1fr)_22rem]">
        <div className="min-w-0 space-y-6">
          <div className="grid gap-6 xl:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]">
            <Card aria-labelledby="activity-title">
              <CardHeader titleId="activity-title" title="Activité documentaire" action={<span className="text-meta text-ink-3">{data.period.label}</span>} />
              <div className="px-5 pb-4">
                <ActivityChart data={data.activity_series} />
              </div>
            </Card>
            <RankedBarsCard
              id="services"
              title="Répartition par service"
              unit="éléments"
              rows={data.by_service.map((r) => ({ key: r.service, label: r.service, count: r.count }))}
            />
          </div>
          <div className="grid gap-6 md:grid-cols-3">
            <DonutCard id="types" title="Documents par type" unit="documents" rows={data.volumes.by_type} />
            <DonutCard id="statuts" title="Documents par statut" unit="documents" rows={data.volumes.by_status} />
            <BarList id="confidentialite" title="Par confidentialité" unit="éléments" rows={data.volumes.by_confidentiality} keepEmpty />
          </div>
          {data.storage && <Storage zones={data.storage} />}
          <RecentActivity rows={data.recent} />
        </div>

        <div className="min-w-0 space-y-6">
          <Pending items={data.pending} />
          <Overdue overdue={data.overdue} />
          {data.system && <SystemInfo system={data.system} />}
        </div>
      </div>
    </>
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
    <div className="rounded-lg border border-line border-b-[3px] bg-paper-surface px-5 py-4 shadow-card" style={{ borderBottomColor: accent }}>
      <span className="flex size-10 items-center justify-center rounded-lg" style={{ background: `${accent}1a`, color: accent }} aria-hidden>
        <Icon className="size-5" />
      </span>
      <div className="mt-3 text-[13px] font-medium text-ink-2">{label}</div>
      <div className="text-kpi font-semibold tabular-nums">{formatNumber(value)}</div>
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

/**
 * Répartition en barres classées, dans l'accent unique (pas d'anneau multicolore) : par service, type,
 * statut ou confidentialité. `keepEmpty` garde les lignes à zéro (échelle fixe, ex. niveaux de confidentialité).
 */
function BarList({ id, title, unit, rows, keepEmpty = false }: { id: string; title: string; unit: string; rows: DashboardVolume[]; keepEmpty?: boolean }) {
  const shown = keepEmpty ? rows : rows.filter((r) => r.count > 0)
  const total = shown.reduce((a, r) => a + r.count, 0)
  const max = Math.max(1, ...shown.map((r) => r.count))
  return (
    <Card aria-labelledby={`${id}-title`}>
      <CardHeader
        titleId={`${id}-title`}
        title={title}
        action={
          <span className="text-meta text-ink-3 tabular-nums">
            {formatNumber(total)} {unit}
          </span>
        }
      />
      {total === 0 ? (
        <EmptyState>Aucun élément dans votre périmètre.</EmptyState>
      ) : (
        <ul className="space-y-3.5 px-5 pb-5" aria-label={title}>
          {shown.map((r) => {
            const share = total ? Math.round((r.count / total) * 100) : 0
            return (
              <li key={r.key} title={`${r.label} : ${formatNumber(r.count)} ${unit} (${share} %)`}>
                <div className="flex items-baseline justify-between gap-3 text-[13px]">
                  <span className="truncate text-ink-2">{r.label}</span>
                  <span className="font-semibold text-ink tabular-nums">
                    {formatNumber(r.count)} <span className="font-normal text-ink-3">· {share} %</span>
                  </span>
                </div>
                <div className="mt-1.5 h-2 rounded-sm bg-paper-hover" aria-hidden>
                  <div className="h-full rounded-sm bg-brand" style={{ width: `${(r.count / max) * 100}%` }} />
                </div>
                <span className="sr-only">
                  {formatNumber(r.count)} {unit}, soit {share} % du total
                </span>
              </li>
            )
          })}
        </ul>
      )}
    </Card>
  )
}

/** Occupation du Store : une ligne par zone, le détail par rayonnage se déplie. */
function Storage({ zones }: { zones: NonNullable<DashboardData['storage']> }) {
  return (
    <Card aria-labelledby="storage-title">
      <CardHeader
        titleId="storage-title"
        title="Occupation du Store"
        action={
          <Link to="/archives/emplacements" className="inline-flex items-center gap-1 text-[13px] text-brand hover:text-brand-dark hover:underline">
            Détail par tablette <ArrowRight className="size-3.5" aria-hidden />
          </Link>
        }
      />
      {zones.length === 0 ? (
        <EmptyState>Aucun emplacement défini.</EmptyState>
      ) : (
        <ul className="border-t border-line-soft">
          {zones.map((z) => (
            <li key={z.id} className="border-b border-line-soft last:border-b-0">
              <details className="group">
                <summary className="flex min-h-11 cursor-pointer list-none items-center gap-3 px-5 py-2.5 hover:bg-paper-hover">
                  <ChevronRight className="size-4 shrink-0 text-ink-3 transition-transform group-open:rotate-90" aria-hidden />
                  <StorageLine line={z} strong />
                </summary>
                <ul className="pb-2 pl-12">
                  {z.rows.map((r) => (
                    <li key={r.id} className="flex items-center gap-3 py-1.5 pr-5">
                      <StorageLine line={r} />
                    </li>
                  ))}
                </ul>
              </details>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}

function StorageLine({ line, strong = false }: { line: DashboardStorageLine; strong?: boolean }) {
  const pct = line.capacity ? Math.round((line.boxes / line.capacity) * 100) : null
  const tone = pct === null ? 'bg-brand' : pct >= 90 ? 'bg-danger' : pct >= 80 ? 'bg-warning' : 'bg-brand'
  return (
    <>
      <span className={cn('w-40 shrink-0 truncate text-[13px]', strong ? 'font-medium text-ink' : 'text-ink-2')}>{line.label}</span>
      <span
        className="h-2 min-w-16 flex-1 rounded-sm bg-paper-hover"
        role="meter"
        aria-valuemin={0}
        aria-valuemax={100}
        aria-valuenow={pct ?? 0}
        aria-label={`Remplissage de ${line.label}`}
      >
        <span className={cn('block h-full rounded-sm', tone)} style={{ width: `${Math.min(100, pct ?? 0)}%` }} />
      </span>
      <span className="w-12 shrink-0 text-right text-[13px] font-semibold tabular-nums">{pct === null ? '—' : `${pct} %`}</span>
      <span className="w-44 shrink-0 text-right text-meta text-ink-3 tabular-nums max-sm:hidden">
        {formatNumber(line.boxes)} boîtes{line.capacity ? ` / ${formatNumber(line.capacity)}` : ''} · {formatNumber(line.folders)} dossiers
      </span>
    </>
  )
}

function Pending({ items }: { items: DashboardData['pending'] }) {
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

function Overdue({ overdue }: { overdue: DashboardData['overdue'] }) {
  const canApprove = useCan('loan.approve')
  const remind = useMutation({
    mutationFn: () => api.post<{ data: { sent: number } }>('/loans/remind-overdue'),
    onSuccess: (r) => toast(`${r.data.sent} relance(s) envoyée(s) aux emprunteurs.`),
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  return (
    <Card aria-labelledby="overdue-title">
      <CardHeader titleId="overdue-title" title="Prêts en retard" action={overdue.count > 0 ? <Badge tone="danger">Retard</Badge> : <Badge tone="success">À jour</Badge>} />
      <div className="flex items-end justify-between gap-3 px-5 pb-4">
        <div>
          <div className={cn('text-kpi font-semibold tabular-nums', overdue.count > 0 ? 'text-danger' : 'text-ink')}>{overdue.count}</div>
          <div className="text-meta text-ink-3">{overdue.count > 0 && overdue.oldest_days !== null ? `le plus ancien : ${overdue.oldest_days} jour(s) de retard` : 'aucun prêt en retard'}</div>
        </div>
        <Link to={overdue.href} className="inline-flex items-center gap-1 text-[13px] text-brand hover:text-brand-dark hover:underline">
          Voir le détail <ArrowRight className="size-3.5" aria-hidden />
        </Link>
      </div>
      {canApprove && overdue.count > 0 && (
        <div className="border-t border-line-soft px-5 py-3">
          <Button variant="outline" size="sm" className="w-full" disabled={remind.isPending} onClick={() => remind.mutate()}>
            Relancer les emprunteurs
          </Button>
        </div>
      )}
    </Card>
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
              Voir toute l’activité <ArrowRight className="size-3.5" aria-hidden />
            </Link>
          )
        }
      />
      {rows.length === 0 ? (
        <EmptyState>Aucune activité récente.</EmptyState>
      ) : (
        <Table>
          <thead>
            <tr>
              <Th>Action</Th>
              <Th>Élément</Th>
              <Th>Utilisateur</Th>
              <Th>Date</Th>
              <Th>Statut</Th>
            </tr>
          </thead>
          <tbody>
            {rows.map((r) => {
              const Icon = OBJECT_ICONS[r.object_type] ?? FileText
              return (
                <tr key={r.id} className="hover:bg-paper-hover">
                  <Td className="py-2.5">
                    <span className="flex min-w-44 items-center gap-2.5">
                      <Icon className="size-4 shrink-0 text-ink-3" aria-hidden />
                      {r.action_label}
                    </span>
                  </Td>
                  <Td className="py-2.5">{r.element ? <span className="ref whitespace-nowrap">{r.element}</span> : <span className="text-ink-3">—</span>}</Td>
                  <Td className="py-2.5 whitespace-nowrap">{r.actor}</Td>
                  <Td className="py-2.5 whitespace-nowrap text-ink-2">{formatDateTime(r.occurred_at)}</Td>
                  <Td className="py-2.5">
                    <Badge tone={r.status.tone}>{r.status.label}</Badge>
                  </Td>
                </tr>
              )
            })}
          </tbody>
        </Table>
      )}
    </Card>
  )
}
