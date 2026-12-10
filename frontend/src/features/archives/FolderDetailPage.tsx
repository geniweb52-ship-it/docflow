import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link, useParams } from 'react-router'
import { AuditTimeline } from '@/components/AuditTimeline'
import { Breadcrumb } from '@/components/Breadcrumb'
import { DescriptionList, PageHeader } from '@/components/PageHeader'
import { PermissionGate } from '@/components/PermissionGate'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { ConfidentialityBadge, DocumentStatusBadge, FolderStatusBadge, LoanStatusBadge } from '@/components/StatusBadge'
import { toast } from '@/components/toast'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Input, Label } from '@/components/ui/input'
import { Table, Td, Th } from '@/components/ui/table'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import type { Folder } from '@/lib/api/types'
import { formatDate, formatDateTime } from '@/lib/format'
import { applyApiErrors } from '@/lib/forms'
import { LoanRequestDialog } from './LoanRequestDialog'
import { folderSchema, type FolderForm } from './schemas'

export default function FolderDetailPage() {
  const { id = '' } = useParams()
  const query = useQuery({ queryKey: ['folders', id], queryFn: ({ signal }) => api.get<{ data: Folder }>(`/folders/${encodeURIComponent(id)}`, undefined, signal).then((r) => r.data) })
  const [loanOpen, setLoanOpen] = useState(false)
  const [editOpen, setEditOpen] = useState(false)
  if (query.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />
  const f = query.data
  const activeLoan = f.loans.find((l) => ['demande', 'approuve', 'sorti', 'en_retard'].includes(l.status))

  return (
    <div className="mx-auto max-w-7xl">
      <Breadcrumb items={[{ label: 'Archives physiques', to: '/archives/emplacements' }, { label: 'Boîtes', to: '/archives/boites' }, { label: f.box.reference, to: `/archives/boites/${f.box.id}` }, { label: f.reference }]} />
      <PageHeader
        title={f.title}
        badge={
          <>
            <FolderStatusBadge status={f.status} />
            <ConfidentialityBadge level={f.confidentiality.code} />
          </>
        }
        subtitle={
          <>
            <span className="ref font-semibold text-ink">{f.reference}</span> · Service {f.service} · modifié le {formatDateTime(f.updated_at)} par {f.updated_by}
          </>
        }
        actions={
          <>
            <PermissionGate permission="box.update">
              <Button variant="outline" onClick={() => setEditOpen(true)}>
                <Pencil /> Modifier
              </Button>
            </PermissionGate>
            <PermissionGate permission="loan.request">
              <Button onClick={() => setLoanOpen(true)} disabled={!!activeLoan || f.status !== 'en_place'} title={activeLoan ? `Prêt ${activeLoan.reference} en cours` : undefined}>
                Demander un prêt
              </Button>
            </PermissionGate>
          </>
        }
      />

      <div className="grid gap-6 xl:grid-cols-[minmax(0,1.85fr)_minmax(0,1fr)]">
        <div className="min-w-0 space-y-6">
          <Card aria-labelledby="f-desc">
            <CardHeader titleId="f-desc" title="Description" />
            <DescriptionList
              items={[
                { label: 'Service producteur', value: f.service },
                { label: 'Plan de classement', value: f.classification },
                { label: 'Dates', value: f.dates_label },
                { label: 'Confidentialité', value: f.confidentiality.label },
                { label: 'Propriétaire', value: f.owner },
                { label: 'Créé le', value: formatDateTime(f.created_at) },
                {
                  label: 'Boîte',
                  value: (
                    <Link to={`/archives/boites/${f.box.id}`} className="text-brand hover:underline">
                      <span className="ref">{f.box.reference}</span>
                    </Link>
                  ),
                },
                { label: 'Localisation', value: f.location_label },
              ]}
            />
          </Card>

          <Card aria-labelledby="f-docs">
            <CardHeader titleId="f-docs" title={`Documents numériques liés (${f.documents.length})`} />
            {f.documents.length === 0 ? (
              <EmptyState>Ce dossier n’est pas encore numérisé.</EmptyState>
            ) : (
              <Table>
                <thead>
                  <tr>
                    <Th>Référence</Th>
                    <Th>Intitulé</Th>
                    <Th>Type</Th>
                    <Th>Version</Th>
                    <Th>Statut</Th>
                  </tr>
                </thead>
                <tbody>
                  {f.documents.map((d) => (
                    <tr key={d.id} className="hover:bg-paper-hover">
                      <Td className="whitespace-nowrap">
                        <Link to={`/documents/${d.id}`} className="ref hover:text-brand hover:underline">
                          {d.reference}
                        </Link>
                      </Td>
                      <Td className="min-w-48">{d.title}</Td>
                      <Td>{d.type}</Td>
                      <Td className="tabular-nums">v{d.version}</Td>
                      <Td>
                        <DocumentStatusBadge status={d.status} />
                      </Td>
                    </tr>
                  ))}
                </tbody>
              </Table>
            )}
          </Card>

          <Card aria-labelledby="f-loans">
            <CardHeader titleId="f-loans" title="Prêts" />
            {f.loans.length === 0 ? (
              <EmptyState>Aucun prêt pour ce dossier.</EmptyState>
            ) : (
              <Table>
                <thead>
                  <tr>
                    <Th>Prêt</Th>
                    <Th>Emprunteur</Th>
                    <Th>Sortie</Th>
                    <Th>Échéance</Th>
                    <Th>Statut</Th>
                  </tr>
                </thead>
                <tbody>
                  {f.loans.map((l) => (
                    <tr key={l.id}>
                      <Td className="ref">{l.reference}</Td>
                      <Td>
                        {l.requester} <span className="text-ink-3">· {l.requester_service}</span>
                      </Td>
                      <Td className="tabular-nums">{formatDate(l.out_at)}</Td>
                      <Td className="tabular-nums">{formatDate(l.due_at)}</Td>
                      <Td>
                        <LoanStatusBadge status={l.status} />
                      </Td>
                    </tr>
                  ))}
                </tbody>
              </Table>
            )}
          </Card>
        </div>

        <div className="min-w-0 space-y-6">
          <Card aria-labelledby="f-ret">
            <CardHeader titleId="f-ret" title="Conservation" />
            <DescriptionList
              cols={2}
              items={[
                { label: 'Règle', value: f.retention.rule },
                { label: 'Échéance', value: f.retention.due_label },
                { label: 'Sort final', value: f.retention.final_disposition },
              ]}
            />
          </Card>
          <Card aria-labelledby="f-hist">
            <CardHeader titleId="f-hist" title="Historique" />
            <AuditTimeline entries={f.history} />
            <div className="px-5 pt-1 pb-4">
              <Link to={`/audit?object_reference=${encodeURIComponent(f.reference)}`} className="text-sm text-brand hover:underline">
                Voir le journal complet
              </Link>
            </div>
          </Card>
        </div>
      </div>
      {editOpen && <EditFolderDialog folder={f} onClose={() => setEditOpen(false)} />}
      {loanOpen && <LoanRequestDialog target={{ folder_id: f.id }} description={`${f.reference} · ${f.title}`} onClose={() => setLoanOpen(false)} onDone={() => void query.refetch()} />}
    </div>
  )
}

function EditFolderDialog({ folder, onClose }: { folder: Folder; onClose: () => void }) {
  const queryClient = useQueryClient()
  const { register, handleSubmit, setError, formState } = useForm<FolderForm>({
    resolver: zodResolver(folderSchema),
    defaultValues: { title: folder.title, dates_label: folder.dates_label ?? '' },
  })
  const e = formState.errors
  const mutation = useMutation({
    mutationFn: (v: FolderForm) => api.patch<{ data: Folder }>(`/folders/${folder.id}`, v),
    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: ['folders', folder.id] })
      void queryClient.invalidateQueries({ queryKey: ['boxes', folder.box.id] })
      toast(`Dossier ${folder.reference} mis à jour.`)
      onClose()
    },
    onError: (err) => applyApiErrors(err, setError),
  })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title={`Modifier ${folder.reference}`} description={`Dans ${folder.box.reference}`}>
        <form noValidate className="space-y-4" onSubmit={handleSubmit((v) => mutation.mutate(v))}>
          <div>
            <Label htmlFor="ef-title">Intitulé</Label>
            <Input id="ef-title" className="mt-1 h-11" aria-invalid={!!e.title} aria-describedby="ef-title-err" {...register('title')} />
            <FieldError id="ef-title-err" message={e.title?.message} />
          </div>
          <div>
            <Label htmlFor="ef-dates">Dates (ex. 01–12/2019)</Label>
            <Input id="ef-dates" className="mt-1 h-11" aria-invalid={!!e.dates_label} aria-describedby="ef-dates-err" {...register('dates_label')} />
            <FieldError id="ef-dates-err" message={e.dates_label?.message} />
          </div>
          {mutation.isError && !e.title && !e.dates_label && <p className="text-sm text-danger">{errorMessage(mutation.error)}</p>}
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose}>
              Annuler
            </Button>
            <Button type="submit" disabled={mutation.isPending}>
              Enregistrer
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
