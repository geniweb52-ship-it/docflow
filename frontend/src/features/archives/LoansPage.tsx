import { zodResolver } from '@hookform/resolvers/zod'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BellRing, Search } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link } from 'react-router'
import { ConfirmDialog } from '@/components/ConfirmDialog'
import { DataTable, type DataColumn } from '@/components/DataTable'
import { ExportMenu, type ExportFormat } from '@/components/ExportMenu'
import { PageHeader } from '@/components/PageHeader'
import { Pagination } from '@/components/Pagination'
import { PermissionGate } from '@/components/PermissionGate'
import { LoanStatusBadge } from '@/components/StatusBadge'
import { Tabs } from '@/components/Tabs'
import { toast } from '@/components/toast'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Input, Label, Select } from '@/components/ui/input'
import { useCan } from '@/features/auth/api'
import { usePageSize } from '@/lib/usePageSize'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import { downloadFile } from '@/lib/api/files'
import type { ListResponse, Loan } from '@/lib/api/types'
import { formatDate, formatDateTime } from '@/lib/format'
import { useUrlState } from '@/lib/useUrlState'
import { cn } from '@/lib/utils'
import { returnSchema, type ReturnForm } from './schemas'

type Tab = 'demandes' | 'en_cours' | 'retard' | 'historique' | 'miennes'
type Action = { loan: Loan; kind: 'approve' | 'reject' | 'checkout' | 'return' }

const ACTION_LABELS: Record<Action['kind'], string> = { approve: 'Approuver', reject: 'Refuser', checkout: 'Remettre', return: 'Enregistrer le retour' }

/** Cycle de prêt : demande → validation → remise → retour ; retards (PHY-006). */
export default function LoansPage() {
  const canApprove = useCan('loan.approve')
  const { values, page, set } = useUrlState(['tab', 'q', 'sort'] as const, { tab: canApprove ? 'demandes' : 'miennes', sort: '-requested_at' })
  const tab = values.tab as Tab
  const [draft, setDraft] = useState(values.q)
  const [action, setAction] = useState<Action | null>(null)
  const qc = useQueryClient()

  const perPage = usePageSize(20)
  const query = useQuery({
    queryKey: ['loans', values, page, perPage],
    queryFn: ({ signal }) => api.get<ListResponse<Loan> & { counts: Record<Tab, number> }>('/loans', { ...values, page, per_page: perPage }, signal),
    placeholderData: keepPreviousData,
  })
  const remind = useMutation({
    mutationFn: () => api.post<{ data: { sent: number } }>('/loans/remind-overdue'),
    onSuccess: (r) => toast(`${r.data.sent} relance(s) envoyée(s) aux emprunteurs.`),
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  const exporting = useMutation({
    mutationFn: (format: ExportFormat) => downloadFile('/loans/export', { query: { tab, q: values.q, format }, filename: `prets-${tab}.${format}` }),
    onSuccess: () => toast('Rapport des prêts exporté.'),
    onError: (e) => toast(errorMessage(e), 'error'),
  })

  const counts = query.data?.counts
  const tabs: { key: Tab; label: string; count?: number; tone?: 'danger' }[] = canApprove
    ? [
        { key: 'demandes', label: 'Demandes', count: counts?.demandes },
        { key: 'en_cours', label: 'En cours', count: counts?.en_cours },
        { key: 'retard', label: 'En retard', count: counts?.retard, tone: 'danger' },
        { key: 'historique', label: 'Historique', count: counts?.historique },
        { key: 'miennes', label: 'Mes demandes', count: counts?.miennes },
      ]
    : [{ key: 'miennes', label: 'Mes demandes', count: counts?.miennes }]

  const columns: DataColumn<Loan>[] = [
    { id: 'reference', accessorKey: 'reference', header: 'Prêt', enableHiding: false, cell: ({ getValue }) => <span className="ref whitespace-nowrap">{getValue() as string}</span> },
    {
      id: 'object',
      header: 'Objet',
      enableSorting: false,
      enableHiding: false,
      cell: ({ row }) => (
        <div className="min-w-52">
          <Link to={row.original.object_type === 'box' ? `/archives/boites/${row.original.object_id}` : `/archives/dossiers/${row.original.object_id}`} className="ref text-brand hover:underline">
            {row.original.object_reference}
          </Link>
          <div className="text-xs text-ink-3">{row.original.object_title}</div>
        </div>
      ),
    },
    {
      id: 'requester',
      accessorKey: 'requester',
      header: 'Emprunteur',
      cell: ({ row }) => (
        <span className="whitespace-nowrap">
          {row.original.requester} <span className="text-ink-3">· {row.original.requester_service}</span>
        </span>
      ),
    },
    { id: 'reason', accessorKey: 'reason', header: 'Motif', enableSorting: false, cell: ({ row }) => <span className="block max-w-64 truncate" title={row.original.decision_comment ?? row.original.reason}>{row.original.reason}</span> },
    { id: 'requested_at', accessorKey: 'requested_at', header: 'Demandé le', cell: ({ getValue }) => <span className="whitespace-nowrap tabular-nums">{formatDateTime(getValue() as string)}</span> },
    {
      id: 'due_at',
      accessorKey: 'due_at',
      header: 'Échéance',
      cell: ({ row }) => <span className={cn('whitespace-nowrap tabular-nums', row.original.status === 'en_retard' && 'font-medium text-danger')}>{formatDate(row.original.due_at)}</span>,
    },
    {
      id: 'returned',
      header: 'Retour',
      enableSorting: false,
      cell: ({ row }) => (row.original.returned_at ? <span className="text-xs whitespace-nowrap">{formatDate(row.original.returned_at)} · {row.original.return_condition}</span> : <span className="text-ink-3">—</span>),
    },
    { id: 'status', accessorKey: 'status', header: 'Statut', enableSorting: false, cell: ({ row }) => <LoanStatusBadge status={row.original.status} /> },
    {
      id: 'actions',
      header: () => <span className="sr-only">Actions</span>,
      enableSorting: false,
      enableHiding: false,
      cell: ({ row }) => {
        const l = row.original
        if (!canApprove || tab === 'miennes') return null
        const btn = (kind: Action['kind'], variant: 'primary' | 'outline' = 'outline') => (
          <Button key={kind} size="sm" variant={variant} onClick={() => setAction({ loan: l, kind })}>
            {ACTION_LABELS[kind]}
          </Button>
        )
        return (
          <div className="flex justify-end gap-2 whitespace-nowrap">
            {l.status === 'demande' && [btn('reject'), btn('approve', 'primary')]}
            {l.status === 'approuve' && [btn('reject'), btn('checkout', 'primary')]}
            {(l.status === 'sorti' || l.status === 'en_retard') && btn('return', 'primary')}
          </div>
        )
      },
    },
  ]

  const transition = useMutation({
    mutationFn: ({ loan, kind, payload }: Action & { payload: Record<string, string> }) => api.post<{ data: Loan }>(`/loans/${loan.id}/${kind}`, payload),
    onSuccess: (r, v) => {
      void qc.invalidateQueries({ queryKey: ['loans'] })
      void qc.invalidateQueries({ queryKey: ['me'] })
      void qc.invalidateQueries({ queryKey: ['reports'] })
      void qc.invalidateQueries({ queryKey: ['folders'] })
      void qc.invalidateQueries({ queryKey: ['boxes'] })
      const msg = { approve: 'approuvé', reject: 'refusé', checkout: 'remis à l’emprunteur', return: 'retourné' }[v.kind]
      toast(`Prêt ${r.data.reference} ${msg}.`)
      setAction(null)
    },
    onError: (e) => toast(errorMessage(e), 'error'),
  })

  return (
    <div className="mx-auto max-w-7xl">
      <PageHeader
        title="Prêts"
        subtitle={canApprove ? 'Demandes, validation, remise et retour des dossiers et boîtes.' : 'Vos demandes de prêt et leur suivi.'}
        actions={
          <>
            {canApprove && tab !== 'miennes' && (
              <PermissionGate permission="export.run">
                <ExportMenu label="Exporter cet onglet" pending={exporting.isPending} onExport={(format) => exporting.mutate(format)} />
              </PermissionGate>
            )}
            {tab === 'retard' && (counts?.retard ?? 0) > 0 && (
              <PermissionGate permission="loan.approve">
                <Button variant="outline" onClick={() => remind.mutate()} disabled={remind.isPending}>
                  <BellRing /> Relancer les retardataires
                </Button>
              </PermissionGate>
            )}
          </>
        }
      />
      <Tabs label="Catégories de prêts" tabs={tabs} value={tab} onChange={(k) => set({ tab: k })} />
      <Card className="pt-4">
        <DataTable
          id={`loans-${tab}`}
          caption="Prêts"
          columns={columns}
          data={query.data?.data}
          isPending={query.isPending}
          error={query.error}
          onRetry={() => void query.refetch()}
          dimmed={query.isPlaceholderData}
          sort={values.sort}
          onSortChange={(sort) => set({ sort })}
          emptyMessage="Aucun prêt dans cette catégorie."
          toolbar={
            <form
              role="search"
              className="relative w-full sm:w-72"
              onSubmit={(e) => {
                e.preventDefault()
                set({ q: draft.trim() })
              }}
            >
              <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-3" aria-hidden />
              <Input value={draft} onChange={(e) => setDraft(e.target.value)} placeholder="Référence, emprunteur…" aria-label="Filtrer les prêts" className="h-11 pl-9 text-sm" />
            </form>
          }
        />
        {query.data && <Pagination page={query.data.meta.page} last={query.data.meta.last_page} total={query.data.meta.total} onPage={(p) => set({ page: p })} />}
      </Card>

      {action?.kind === 'reject' && (
        <ConfirmDialog
          open
          onOpenChange={(o) => !o && setAction(null)}
          title={`Refuser ${action.loan.reference}`}
          description={`${action.loan.object_reference} · demandé par ${action.loan.requester}`}
          confirmLabel="Refuser la demande"
          requireReason
          danger
          pending={transition.isPending}
          onConfirm={(comment) => transition.mutate({ ...action, payload: { comment } })}
        />
      )}
      {(action?.kind === 'approve' || action?.kind === 'checkout') && (
        <ConfirmDialog
          open
          onOpenChange={(o) => !o && setAction(null)}
          title={action.kind === 'approve' ? `Approuver ${action.loan.reference}` : `Remettre ${action.loan.object_reference}`}
          description={action.kind === 'approve' ? `Motif : ${action.loan.reason}. Retour prévu le ${formatDate(action.loan.due_at)}.` : `Remise à ${action.loan.requester} (${action.loan.requester_service}). Retour prévu le ${formatDate(action.loan.due_at)}.`}
          confirmLabel={ACTION_LABELS[action.kind]}
          pending={transition.isPending}
          onConfirm={() => transition.mutate({ ...action, payload: {} })}
        />
      )}
      {action?.kind === 'return' && <ReturnDialog loan={action.loan} pending={transition.isPending} onClose={() => setAction(null)} onConfirm={(condition) => transition.mutate({ ...action, payload: { condition } })} />}
    </div>
  )
}


function ReturnDialog({ loan, pending, onClose, onConfirm }: { loan: Loan; pending: boolean; onClose: () => void; onConfirm: (condition: string) => void }) {
  const { register, handleSubmit, formState } = useForm<ReturnForm>({ resolver: zodResolver(returnSchema), defaultValues: { condition: 'Bon', note: '' } })
  const e = formState.errors
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title="Enregistrer le retour" description={`${loan.object_reference} · ${loan.requester} (${loan.requester_service})`}>
        <form noValidate className="space-y-4" onSubmit={handleSubmit((v) => onConfirm(v.note ? `${v.condition} — ${v.note}` : v.condition))}>
          <div>
            <Label htmlFor="ret-cond">État au retour</Label>
            <Select id="ret-cond" className="mt-1 w-full" {...register('condition')}>
              <option>Bon</option>
              <option>Incomplet</option>
              <option>Abîmé</option>
            </Select>
          </div>
          <div>
            <Label htmlFor="ret-note">Observation (obligatoire si l’état n’est pas bon)</Label>
            <Input id="ret-note" className="mt-1 h-11" aria-invalid={!!e.note} aria-describedby="ret-note-err" {...register('note')} />
            <FieldError id="ret-note-err" message={e.note?.message} />
          </div>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose}>
              Annuler
            </Button>
            <Button type="submit" disabled={pending}>
              Enregistrer le retour
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
