import { zodResolver } from '@hookform/resolvers/zod'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { RowSelectionState } from '@tanstack/react-table'
import { Check, FileDown, Lock, Trash2, X } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { ConfirmDialog } from '@/components/ConfirmDialog'
import { DataTable, type DataColumn } from '@/components/DataTable'
import { ExportMenu, type ExportFormat } from '@/components/ExportMenu'
import { PageHeader } from '@/components/PageHeader'
import { Pagination } from '@/components/Pagination'
import { PermissionGate } from '@/components/PermissionGate'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { DisposalStatusBadge } from '@/components/StatusBadge'
import { Tabs } from '@/components/Tabs'
import { toast } from '@/components/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Input, Label } from '@/components/ui/input'
import { Table, Td, Th } from '@/components/ui/table'
import { useMe } from '@/features/auth/api'
import { usePageSize } from '@/lib/usePageSize'
import { api } from '@/lib/api/client'
import { errorMessage, isApiError } from '@/lib/api/errors'
import { applyApiErrors } from '@/lib/forms'
import { downloadFile } from '@/lib/api/files'
import type { DisposalProposal, ListResponse, RetentionDueItem, RetentionRule } from '@/lib/api/types'
import { formatDate, formatDateTime } from '@/lib/format'
import { useUrlState } from '@/lib/useUrlState'

const proposalSchema = z.object({ title: z.string().trim().max(120, '120 caractères maximum.') })
type ProposalForm = z.infer<typeof proposalSchema>

type Tab = 'echues' | 'a_venir' | 'propositions' | 'regles'
const DISPOSITION: Record<RetentionRule['final_disposition'], string> = { elimination: 'Élimination', conservation: 'Conservation définitive', tri: 'Tri' }

/** Sort final (CDC 4.12) : échéances, propositions d'élimination, double validation, bordereau. */
export default function RetentionPage() {
  const { values, page, set } = useUrlState(['tab', 'sort'] as const, { tab: 'echues', sort: 'due_at' })
  const tab = values.tab as Tab
  return (
    <div className="mx-auto max-w-7xl">
      <PageHeader title="Conservation et sort final" subtitle="Une élimination exige deux validations distinctes, puis un bordereau signé." />
      <Tabs
        label="Sections de la conservation"
        value={tab}
        onChange={(k) => set({ tab: k, sort: null })}
        tabs={[
          { key: 'echues', label: 'Échéances atteintes' },
          { key: 'a_venir', label: 'À venir' },
          { key: 'propositions', label: 'Propositions et bordereaux' },
          { key: 'regles', label: 'Règles' },
        ]}
      />
      {(tab === 'echues' || tab === 'a_venir') && <DueTab scope={tab} page={page} sort={values.sort} onSort={(sort) => set({ sort })} onPage={(p) => set({ page: p })} onProposed={() => set({ tab: 'propositions' })} />}
      {tab === 'propositions' && <ProposalsTab />}
      {tab === 'regles' && <RulesTab />}
    </div>
  )
}

const dueColumns: DataColumn<RetentionDueItem>[] = [
  { id: 'reference', accessorKey: 'reference', header: 'Référence', enableHiding: false, cell: ({ getValue }) => <span className="ref whitespace-nowrap">{getValue() as string}</span> },
  {
    id: 'title',
    accessorKey: 'title',
    header: 'Intitulé',
    enableSorting: false,
    enableHiding: false,
    cell: ({ row }) => (
      <span className="flex min-w-56 flex-wrap items-center gap-2">
        {row.original.title}
        {row.original.legal_hold && (
          <Badge tone="danger">
            <Lock className="mr-1 size-3" />
            Gel juridique
          </Badge>
        )}
        {row.original.in_proposal && <Badge tone="warning">En proposition</Badge>}
      </span>
    ),
  },
  { id: 'service', accessorKey: 'service', header: 'Service' },
  { id: 'rule', accessorKey: 'rule', header: 'Règle', enableSorting: false },
  { id: 'due_at', accessorKey: 'due_at', header: 'Échéance', cell: ({ getValue }) => <span className="whitespace-nowrap tabular-nums">{formatDate(getValue() as string)}</span> },
  { id: 'final', accessorKey: 'final_disposition', header: 'Sort final', enableSorting: false, cell: ({ getValue }) => DISPOSITION[getValue() as RetentionRule['final_disposition']] },
]

function DueTab({ scope, page, sort, onSort, onPage, onProposed }: { scope: 'echues' | 'a_venir'; page: number; sort: string; onSort: (s: string) => void; onPage: (p: number) => void; onProposed: () => void }) {
  const qc = useQueryClient()
  const [selection, setSelection] = useState<RowSelectionState>({})
  const [open, setOpen] = useState(false)
  const { register, handleSubmit, setError, reset, formState } = useForm<ProposalForm>({ resolver: zodResolver(proposalSchema), defaultValues: { title: '' } })
  const perPage = usePageSize(25)
  const query = useQuery({
    queryKey: ['retention', 'due', scope, sort, page, perPage],
    queryFn: ({ signal }) => api.get<ListResponse<RetentionDueItem>>('/retention/due', { scope, sort, page, per_page: perPage }, signal),
    placeholderData: keepPreviousData,
  })
  const ids = Object.keys(selection).filter((k) => selection[k])
  const exporting = useMutation({
    mutationFn: (format: ExportFormat) => downloadFile('/retention/due/export', { query: { scope, sort, format }, filename: `echeances-${scope}.${format}` }),
    onSuccess: () => toast('Rapport des échéances exporté.'),
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  const propose = useMutation({
    mutationFn: (v: ProposalForm) => api.post<{ data: DisposalProposal }>('/disposals', { item_ids: ids, title: v.title || `Élimination — ${ids.length} éléments` }),
    onSuccess: (r) => {
      void qc.invalidateQueries({ queryKey: ['retention'] })
      void qc.invalidateQueries({ queryKey: ['disposals'] })
      toast(`Proposition ${r.data.reference} créée : deux validations sont maintenant requises.`)
      setSelection({})
      setOpen(false)
      reset()
      onProposed()
    },
    onError: (e) => {
      applyApiErrors(e, setError)
      // Les erreurs sur la sélection (gel juridique, conservation définitive…) ne correspondent à aucun champ du formulaire
      toast((isApiError(e) && e.fieldErrors.item_ids?.[0]) || errorMessage(e), 'error')
    },
  })
  return (
    <Card className="pt-4">
      <DataTable
        id="retention-due"
        caption="Échéances de conservation"
        columns={dueColumns}
        data={query.data?.data}
        isPending={query.isPending}
        error={query.error}
        onRetry={() => void query.refetch()}
        dimmed={query.isPlaceholderData}
        sort={sort}
        onSortChange={onSort}
        selectable={scope === 'echues'}
        selection={selection}
        onSelectionChange={setSelection}
        emptyMessage={scope === 'echues' ? 'Aucune échéance atteinte.' : 'Aucune échéance à venir.'}
        toolbar={
          <>
            {scope === 'echues' ? (
              <>
                <span className="text-sm text-ink-3">{ids.length ? `${ids.length} élément(s) sélectionné(s)` : 'Sélectionnez les éléments à proposer à l’élimination.'}</span>
                {ids.length > 0 && (
                  <Button size="sm" onClick={() => setOpen(true)}>
                    <Trash2 /> Proposer l’élimination
                  </Button>
                )}
              </>
            ) : (
              <span className="text-sm text-ink-3">Échéances calculées chaque semaine à partir des règles de conservation.</span>
            )}
            <PermissionGate permission="export.run">
              <span className="ml-auto">
                <ExportMenu size="sm" pending={exporting.isPending} onExport={(format) => exporting.mutate(format)} />
              </span>
            </PermissionGate>
          </>
        }
      />
      {query.data && <Pagination page={query.data.meta.page} last={query.data.meta.last_page} total={query.data.meta.total} onPage={onPage} />}
      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="Proposer l’élimination" description={`${ids.length} élément(s). La proposition devra être validée par deux personnes distinctes de vous.`}>
          <form noValidate className="space-y-4" onSubmit={handleSubmit((v) => propose.mutate(v))}>
            <div>
              <Label htmlFor="prop-title">Intitulé de la proposition</Label>
              <Input id="prop-title" className="mt-1 h-11" placeholder={`Élimination — ${ids.length} éléments`} aria-invalid={!!formState.errors.title} aria-describedby="prop-title-err" {...register('title')} />
              <FieldError id="prop-title-err" message={formState.errors.title?.message} />
            </div>
            <div className="flex justify-end gap-2">
              <Button variant="outline" onClick={() => setOpen(false)}>
                Annuler
              </Button>
              <Button type="submit" disabled={propose.isPending}>
                Créer la proposition
              </Button>
            </div>
          </form>
        </DialogContent>
      </Dialog>
    </Card>
  )
}

function ProposalsTab() {
  const qc = useQueryClient()
  const { data: me } = useMe()
  const query = useQuery({ queryKey: ['disposals'], queryFn: ({ signal }) => api.get<ListResponse<DisposalProposal>>('/disposals', { sort: '-created_at', per_page: 50 }, signal) })
  const [decision, setDecision] = useState<{ p: DisposalProposal; kind: 'approve' | 'reject' | 'execute' } | null>(null)
  const [expanded, setExpanded] = useState<string | null>(null)
  const decide = useMutation({
    mutationFn: ({ p, kind, comment }: { p: DisposalProposal; kind: string; comment: string }) => api.post<{ data: DisposalProposal }>(`/disposals/${p.id}/${kind}`, { comment }),
    onSuccess: (r) => {
      void qc.invalidateQueries({ queryKey: ['disposals'] })
      void qc.invalidateQueries({ queryKey: ['retention'] })
      void qc.invalidateQueries({ queryKey: ['reports'] })
      const s = r.data.status
      toast(s === 'validee' ? `${r.data.reference} validée : le bordereau est disponible.` : s === 'refusee' ? `${r.data.reference} refusée.` : s === 'executee' ? `Élimination ${r.data.reference} enregistrée.` : `Votre validation est enregistrée ; une seconde validation est requise.`)
      setDecision(null)
    },
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  const bordereau = useMutation({ mutationFn: (p: DisposalProposal) => downloadFile(`/disposals/${p.id}/bordereau.pdf`, { filename: `bordereau-${p.reference}.pdf`, open: true }), onError: (e) => toast(errorMessage(e), 'error') })

  if (query.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />
  if (!query.data.data.length) return <EmptyState>Aucune proposition.</EmptyState>

  return (
    <div className="space-y-4">
      {query.data.data.map((p) => {
        const approved = p.approvals.filter((a) => a.decision === 'approuve').length
        const alreadyDecided = p.approvals.some((a) => a.approver === me?.name)
        const isAuthor = p.created_by_id === me?.id
        return (
          <Card key={p.id} className="px-5 py-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
              <div className="min-w-0">
                <div className="flex flex-wrap items-center gap-2">
                  <span className="ref text-ink-3">{p.reference}</span>
                  <DisposalStatusBadge status={p.status} />
                </div>
                <h3 className="mt-1 font-semibold">{p.title}</h3>
                <p className="text-sm text-ink-3">
                  {p.items_count} élément(s) · proposée par {p.created_by} le {formatDateTime(p.created_at)}
                </p>
              </div>
              <div className="flex flex-wrap gap-2">
                {p.status === 'en_validation' && (
                  <PermissionGate permission="disposal.approve">
                    <Button variant="outline" size="sm" disabled={alreadyDecided || isAuthor} title={isAuthor ? 'L’auteur ne peut pas valider sa propre proposition' : alreadyDecided ? 'Vous avez déjà donné votre avis' : undefined} onClick={() => setDecision({ p, kind: 'reject' })}>
                      <X /> Refuser
                    </Button>
                    <Button size="sm" disabled={alreadyDecided || isAuthor} title={isAuthor ? 'L’auteur ne peut pas valider sa propre proposition' : alreadyDecided ? 'Vous avez déjà donné votre avis' : undefined} onClick={() => setDecision({ p, kind: 'approve' })}>
                      <Check /> Valider ({approved + 1}/{p.required_approvals})
                    </Button>
                  </PermissionGate>
                )}
                {(p.status === 'validee' || p.status === 'executee') && (
                  <Button variant="outline" size="sm" onClick={() => bordereau.mutate(p)}>
                    <FileDown /> Bordereau
                  </Button>
                )}
                {p.status === 'validee' && (
                  <PermissionGate permission="disposal.approve">
                    <Button variant="danger" size="sm" onClick={() => setDecision({ p, kind: 'execute' })}>
                      <Trash2 /> Constater l’élimination
                    </Button>
                  </PermissionGate>
                )}
              </div>
            </div>

            <ol className="mt-4 grid gap-2 sm:grid-cols-2" aria-label="Validations">
              {Array.from({ length: p.required_approvals }, (_, k) => {
                const a = p.approvals[k]
                return (
                  <li key={k} className="rounded-md border border-line px-3 py-2 text-sm">
                    <div className="text-xs text-ink-3">Validation {k + 1}</div>
                    {a ? (
                      <>
                        <div className={a.decision === 'approuve' ? 'font-medium text-success' : 'font-medium text-danger'}>
                          {a.decision === 'approuve' ? 'Approuvée' : 'Refusée'} par {a.approver} · {formatDateTime(a.decided_at)}
                        </div>
                        <div className="text-ink-2">« {a.comment} »</div>
                      </>
                    ) : (
                      <div className="text-ink-3">En attente</div>
                    )}
                  </li>
                )
              })}
            </ol>

            <button type="button" className="mt-3 text-sm text-brand hover:underline" onClick={() => setExpanded(expanded === p.id ? null : p.id)} aria-expanded={expanded === p.id}>
              {expanded === p.id ? 'Masquer les éléments' : `Voir les ${p.items_count} éléments`}
            </button>
            {expanded === p.id && (
              <div className="mt-3 max-h-80 overflow-y-auto rounded-md border border-line">
                <Table>
                  <thead>
                    <tr>
                      <Th>Référence</Th>
                      <Th>Intitulé</Th>
                      <Th>Service</Th>
                      <Th>Échéance</Th>
                    </tr>
                  </thead>
                  <tbody>
                    {p.items.map((i) => (
                      <tr key={i.reference}>
                        <Td className="ref">{i.reference}</Td>
                        <Td>{i.title}</Td>
                        <Td>{i.service}</Td>
                        <Td className="tabular-nums">{formatDate(i.due_at)}</Td>
                      </tr>
                    ))}
                  </tbody>
                </Table>
              </div>
            )}
          </Card>
        )
      })}
      {decision && (
        <ConfirmDialog
          open
          onOpenChange={(o) => !o && setDecision(null)}
          title={decision.kind === 'approve' ? `Valider ${decision.p.reference}` : decision.kind === 'reject' ? `Refuser ${decision.p.reference}` : `Constater l’élimination ${decision.p.reference}`}
          description={
            decision.kind === 'execute'
              ? 'Confirmez que les éléments ont été physiquement détruits conformément au bordereau. Cette action est définitive.'
              : `${decision.p.items_count} élément(s). Votre décision et son motif sont inscrits au journal d’audit.`
          }
          confirmLabel={decision.kind === 'approve' ? 'Valider' : decision.kind === 'reject' ? 'Refuser' : 'Constater'}
          requireReason
          danger={decision.kind !== 'approve'}
          pending={decide.isPending}
          onConfirm={(comment) => decide.mutate({ p: decision.p, kind: decision.kind, comment })}
        />
      )}
    </div>
  )
}

function RulesTab() {
  const query = useQuery({ queryKey: ['retention', 'rules'], queryFn: ({ signal }) => api.get<{ data: RetentionRule[] }>('/retention/rules', undefined, signal).then((r) => r.data) })
  if (query.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} />
  return (
    <Card>
      <Table>
        <thead>
          <tr>
            <Th>Catégorie</Th>
            <Th>Durée</Th>
            <Th>Point de départ</Th>
            <Th>Sort final</Th>
            <Th>Approuvée par</Th>
          </tr>
        </thead>
        <tbody>
          {query.data.map((r) => (
            <tr key={r.id}>
              <Td className="font-medium">{r.category}</Td>
              <Td className="tabular-nums">{r.duration_months / 12} ans</Td>
              <Td>{r.trigger_event}</Td>
              <Td>{DISPOSITION[r.final_disposition]}</Td>
              <Td className="whitespace-nowrap">
                {r.approved_by} · {formatDate(r.approved_at)}
              </Td>
            </tr>
          ))}
        </tbody>
      </Table>
      <p className="px-5 py-3 text-xs text-ink-3">Les règles sont fournies par DCS et modifiées uniquement depuis l’administration des référentiels.</p>
    </Card>
  )
}
