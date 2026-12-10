import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query'
import { Search, ShieldCheck, X } from 'lucide-react'
import { useState } from 'react'
import { DataTable, type DataColumn } from '@/components/DataTable'
import { ExportMenu, type ExportFormat } from '@/components/ExportMenu'
import { PageHeader } from '@/components/PageHeader'
import { Pagination } from '@/components/Pagination'
import { PermissionGate } from '@/components/PermissionGate'
import { toast } from '@/components/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Select } from '@/components/ui/input'
import { usePageSize } from '@/lib/usePageSize'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import { useCan } from '@/features/auth/api'
import { downloadFile } from '@/lib/api/files'
import type { AuditEvent, ListResponse } from '@/lib/api/types'
import { formatDateTime, formatNumber } from '@/lib/format'
import { useUrlState } from '@/lib/useUrlState'

const RESULT: Record<AuditEvent['result'], [string, 'success' | 'danger' | 'warning']> = {
  succes: ['Succès', 'success'],
  echec: ['Échec', 'danger'],
  refuse: ['Refusé', 'warning'],
}

const OBJECT_TYPES: Record<string, string> = {
  box: 'Boîte',
  folder: 'Dossier',
  document: 'Document',
  loan: 'Prêt',
  movement: 'Mouvement',
  inventory: 'Inventaire',
  disposal: 'Élimination',
  user: 'Utilisateur',
  session: 'Session',
  report: 'Rapport',
  location: 'Emplacement',
  service: 'Service',
  document_type: 'Type documentaire',
  classification: 'Plan de classement',
}

interface Facets {
  actors: string[]
  actions: { value: string; label: string }[]
  object_types: string[]
}

interface Verification {
  ok: boolean
  checked: number
  last_hash: string
  verified_at: string
}

/** Journal d'audit (CDC §4.13) : consultation filtrée, détail, vérification de la chaîne, export. */
export default function AuditPage() {
  const { values, page, set } = useUrlState(['q', 'actor', 'action', 'object_type', 'result', 'from', 'to', 'object_reference', 'sort'] as const, { sort: '-occurred_at' })
  const [draft, setDraft] = useState(values.q)
  const [detail, setDetail] = useState<AuditEvent | null>(null)
  const facets = useQuery({ queryKey: ['audit', 'facets'], queryFn: ({ signal }) => api.get<{ data: Facets }>('/audit-events/facets', undefined, signal).then((r) => r.data), staleTime: 60_000 })
  const perPage = usePageSize(50)
  const query = useQuery({
    queryKey: ['audit', 'events', values, page, perPage],
    queryFn: ({ signal }) => api.get<ListResponse<AuditEvent>>('/audit-events', { ...values, page, per_page: perPage }, signal),
    placeholderData: keepPreviousData,
  })
  const verify = useMutation({
    mutationFn: () => api.get<{ data: Verification }>('/audit-events/verify').then((r) => r.data),
    onSuccess: (v) => toast(v.ok ? `Chaîne intègre : ${formatNumber(v.checked)} évènements vérifiés.` : 'Rupture de chaîne détectée : alerte transmise au RSSI.', v.ok ? 'success' : 'error'),
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  const exporting = useMutation({
    mutationFn: (format: ExportFormat) => downloadFile('/audit-events/export', { query: { ...values, format }, filename: `journal-audit.${format}` }),
    onSuccess: () => toast('Export terminé. Cet export est lui-même tracé.'),
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  // Rapport des consultations (§4.13) : documents du périmètre, sur la période des filtres (30 derniers jours par défaut)
  const canReadDocuments = useCan('document.view')
  const consultations = useMutation({
    mutationFn: (format: ExportFormat) => downloadFile('/reports/consultations/export', { query: { from: values.from, to: values.to, format }, filename: `consultations.${format}` }),
    onSuccess: () => toast('Rapport des consultations exporté. Cet export est lui-même tracé.'),
    onError: (e) => toast(errorMessage(e), 'error'),
  })

  const columns: DataColumn<AuditEvent>[] = [
    { id: 'occurred_at', accessorKey: 'occurred_at', header: 'Date', enableHiding: false, cell: ({ getValue }) => <span className="whitespace-nowrap tabular-nums">{formatDateTime(getValue() as string)}</span> },
    { id: 'actor', accessorKey: 'actor', header: 'Utilisateur', cell: ({ getValue }) => <span className="whitespace-nowrap">{getValue() as string}</span> },
    { id: 'action', accessorKey: 'action_label', header: 'Action', enableHiding: false, cell: ({ getValue }) => <span className="min-w-48">{getValue() as string}</span> },
    { id: 'object_type', accessorKey: 'object_type', header: 'Objet', enableSorting: false, cell: ({ getValue }) => OBJECT_TYPES[getValue() as string] ?? (getValue() as string) },
    { id: 'object_reference', accessorKey: 'object_reference', header: 'Référence', enableSorting: false, cell: ({ getValue }) => <span className="ref whitespace-nowrap">{(getValue() as string | null) ?? '—'}</span> },
    {
      id: 'result',
      accessorKey: 'result',
      header: 'Résultat',
      enableSorting: false,
      cell: ({ getValue }) => {
        const [label, tone] = RESULT[getValue() as AuditEvent['result']]
        return <Badge tone={tone}>{label}</Badge>
      },
    },
    { id: 'ip', accessorKey: 'ip', header: 'Adresse IP', enableSorting: false, cell: ({ getValue }) => <span className="ref">{getValue() as string}</span> },
    {
      id: 'details',
      header: '',
      enableSorting: false,
      enableHiding: false,
      cell: ({ row }) => (
        <Button variant="link" size="sm" onClick={() => setDetail(row.original)} aria-label={`Détail de l’évènement du ${formatDateTime(row.original.occurred_at)}`}>
          Détail
        </Button>
      ),
    },
  ]

  const activeFilters = (['actor', 'action', 'object_type', 'result', 'from', 'to', 'object_reference', 'q'] as const).filter((k) => values[k])

  return (
    <div className="mx-auto max-w-7xl">
      <PageHeader
        title="Journal d’audit"
        subtitle="Journal append-only, chaîné par empreintes SHA-256. Aucune entrée ne peut être modifiée."
        actions={
          <>
            <Button variant="outline" onClick={() => verify.mutate()} disabled={verify.isPending}>
              <ShieldCheck /> {verify.isPending ? 'Vérification…' : 'Vérifier l’intégrité'}
            </Button>
            <PermissionGate permission="export.run">
              {canReadDocuments && <ExportMenu label="Rapport des consultations" pending={consultations.isPending} onExport={(format) => consultations.mutate(format)} />}
              <ExportMenu pending={exporting.isPending} onExport={(format) => exporting.mutate(format)} />
            </PermissionGate>
          </>
        }
      />
      {verify.data && (
        <p role="status" className={`mb-4 rounded-md px-4 py-3 text-sm ${verify.data.ok ? 'bg-success-soft text-success' : 'bg-danger-soft text-danger'}`}>
          {verify.data.ok ? 'Chaîne d’audit intègre' : 'Rupture de chaîne détectée'} — {formatNumber(verify.data.checked)} évènements vérifiés le {formatDateTime(verify.data.verified_at)}. Dernière empreinte : <span className="ref break-all">{verify.data.last_hash}</span>
        </p>
      )}
      <Card className="pt-4">
        <DataTable
          id="audit"
          caption="Évènements du journal d’audit"
          columns={columns}
          data={query.data?.data}
          isPending={query.isPending}
          error={query.error}
          onRetry={() => void query.refetch()}
          dimmed={query.isPlaceholderData}
          sort={values.sort}
          onSortChange={(sort) => set({ sort })}
          emptyMessage="Aucun évènement ne correspond à ces filtres."
          toolbar={
            <>
              <form
                role="search"
                className="relative w-full sm:w-56"
                onSubmit={(e) => {
                  e.preventDefault()
                  set({ q: draft.trim() })
                }}
              >
                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-3" aria-hidden />
                <Input value={draft} onChange={(e) => setDraft(e.target.value)} onBlur={() => draft !== values.q && set({ q: draft.trim() })} placeholder="Texte, IP, référence…" aria-label="Rechercher dans le journal" className="h-11 pl-9 text-sm" />
              </form>
              <Select aria-label="Utilisateur" value={values.actor} onChange={(e) => set({ actor: e.target.value })} className="h-11">
                <option value="">Tous les utilisateurs</option>
                {facets.data?.actors.map((a) => (
                  <option key={a}>{a}</option>
                ))}
              </Select>
              <Select aria-label="Action" value={values.action} onChange={(e) => set({ action: e.target.value })} className="h-11 max-w-56">
                <option value="">Toutes les actions</option>
                {facets.data?.actions.map((a) => (
                  <option key={a.value} value={a.value}>
                    {a.label}
                  </option>
                ))}
              </Select>
              <Select aria-label="Type d’objet" value={values.object_type} onChange={(e) => set({ object_type: e.target.value })} className="h-11">
                <option value="">Tous les objets</option>
                {facets.data?.object_types.map((t) => (
                  <option key={t} value={t}>
                    {OBJECT_TYPES[t] ?? t}
                  </option>
                ))}
              </Select>
              <Select aria-label="Résultat" value={values.result} onChange={(e) => set({ result: e.target.value })} className="h-11">
                <option value="">Tous les résultats</option>
                <option value="succes">Succès</option>
                <option value="echec">Échec</option>
                <option value="refuse">Refusé</option>
              </Select>
              <label className="flex items-center gap-1 text-sm text-ink-3">
                Du
                <Input type="date" value={values.from} onChange={(e) => set({ from: e.target.value })} className="h-11 w-36 text-sm" aria-label="Date de début" />
              </label>
              <label className="flex items-center gap-1 text-sm text-ink-3">
                au
                <Input type="date" value={values.to} min={values.from || undefined} onChange={(e) => set({ to: e.target.value })} className="h-11 w-36 text-sm" aria-label="Date de fin" />
              </label>
              {values.object_reference && (
                <Badge tone="primary" className="gap-1">
                  Objet : <span className="ref">{values.object_reference}</span>
                  <button type="button" onClick={() => set({ object_reference: null })} aria-label="Retirer le filtre d’objet">
                    <X className="size-3" />
                  </button>
                </Badge>
              )}
              {activeFilters.length > 0 && (
                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() => {
                    setDraft('')
                    set(Object.fromEntries(activeFilters.map((k) => [k, null])))
                  }}
                >
                  Réinitialiser
                </Button>
              )}
            </>
          }
        />
        {query.data && <Pagination page={query.data.meta.page} last={query.data.meta.last_page} total={query.data.meta.total} onPage={(p) => set({ page: p })} />}
      </Card>

      <Dialog open={!!detail} onOpenChange={(o) => !o && setDetail(null)}>
        {detail && (
          <DialogContent title={detail.action_label} description={formatDateTime(detail.occurred_at)} className="max-w-xl">
            <dl className="grid grid-cols-[9rem_minmax(0,1fr)] gap-x-4 gap-y-2 text-sm">
              <dt className="text-ink-3">Utilisateur</dt>
              <dd>{detail.actor}</dd>
              <dt className="text-ink-3">Action</dt>
              <dd className="ref">{detail.action}</dd>
              <dt className="text-ink-3">Objet</dt>
              <dd>
                {OBJECT_TYPES[detail.object_type] ?? detail.object_type} {detail.object_reference && <span className="ref">{detail.object_reference}</span>}
              </dd>
              <dt className="text-ink-3">Résultat</dt>
              <dd>
                <Badge tone={RESULT[detail.result][1]}>{RESULT[detail.result][0]}</Badge>
              </dd>
              <dt className="text-ink-3">Adresse IP</dt>
              <dd className="ref">{detail.ip}</dd>
              <dt className="text-ink-3">Navigateur</dt>
              <dd className="break-words">{detail.user_agent}</dd>
              {Object.entries(detail.context).map(([k, v]) => (
                <div key={k} className="contents">
                  <dt className="text-ink-3 capitalize">{k.replaceAll('_', ' ')}</dt>
                  <dd className="break-words">{v}</dd>
                </div>
              ))}
              <dt className="text-ink-3">Empreinte</dt>
              <dd className="ref text-xs break-all">{detail.hash}</dd>
            </dl>
            {detail.object_reference && (
              <div className="mt-4 flex justify-end">
                <Button
                  variant="outline"
                  size="sm"
                  onClick={() => {
                    set({ object_reference: detail.object_reference })
                    setDetail(null)
                  }}
                >
                  Tout l’historique de cet objet
                </Button>
              </div>
            )}
          </DialogContent>
        )}
      </Dialog>
    </div>
  )
}

