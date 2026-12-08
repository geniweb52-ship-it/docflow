import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeftRight, Pencil, Printer, RefreshCw } from 'lucide-react'
import { zodResolver } from '@hookform/resolvers/zod'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link, useParams } from 'react-router'
import { Breadcrumb } from '@/components/Breadcrumb'
import { PermissionGate } from '@/components/PermissionGate'
import { ErrorState, Loading } from '@/components/QueryState'
import { BoxStatusBadge, FolderStatusBadge } from '@/components/StatusBadge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Input, Label } from '@/components/ui/input'
import { Table, Td, Th } from '@/components/ui/table'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import { applyApiErrors } from '@/lib/forms'
import { toast } from '@/components/toast'
import type { Box } from '@/lib/api/types'
import { formatDate, formatDateTime } from '@/lib/format'
import { cn } from '@/lib/utils'
import { boxLabelUrl, boxQrUrl, boxQuery } from './api'
import { BoxStatusDialog, EditBoxDialog } from './BoxEditDialogs'
import { BoxIncidentsCard } from './BoxIncidents'
import { LoanRequestDialog } from './LoanRequestDialog'
import { folderSchema, type FolderForm } from './schemas'

const LOCATION_LABELS: Record<Box['location_path'][number]['type'], string> = {
  site: 'Site',
  local: 'Local',
  zone: 'Zone',
  rayonnage: 'Rayonnage',
  travee: 'Travée',
  tablette: 'Tablette',
}

export default function BoxDetailPage() {
  const { id = '' } = useParams()
  const query = useQuery(boxQuery(id))

  if (query.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />
  return <BoxDetail box={query.data} />
}

function BoxDetail({ box }: { box: Box }) {
  const [loanOpen, setLoanOpen] = useState(false)
  const [folderOpen, setFolderOpen] = useState(false)
  const [editOpen, setEditOpen] = useState(false)
  const [statusOpen, setStatusOpen] = useState(false)
  const queryClient = useQueryClient()

  return (
    <div className="mx-auto max-w-7xl">
      <Breadcrumb items={[{ label: 'Archives physiques', to: '/archives/emplacements' }, { label: 'Boîtes', to: '/archives/boites' }, { label: box.reference }]} />

      <header className="mb-6 flex flex-wrap items-start justify-between gap-4">
        <div className="min-w-0">
          <div className="flex flex-wrap items-center gap-3">
            <h1 className="text-title font-semibold tracking-[-0.02em]">{box.title}</h1>
            <BoxStatusBadge status={box.status} />
          </div>
          <p className="mt-1 text-sm text-ink-3">
            <span className="ref font-semibold text-ink">{box.reference}</span> · Service {box.service.name} · modifiée le{' '}
            {formatDateTime(box.updated_at).replace(' ', ' à ')} par {box.updated_by}
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          {box.status !== 'eliminee' && (
            <PermissionGate permission="box.update">
              <Button variant="outline" onClick={() => setEditOpen(true)}>
                <Pencil />
                Modifier
              </Button>
            </PermissionGate>
          )}
          {box.allowed_statuses.length > 0 && (
            <Button variant="outline" onClick={() => setStatusOpen(true)}>
              <RefreshCw />
              Changer l’état
            </Button>
          )}
          <PermissionGate permission="label.print">
            <Button variant="outline" asChild>
              <a href={boxLabelUrl(box.id)} target="_blank" rel="noopener">
                <Printer />
                Étiquette
              </a>
            </Button>
          </PermissionGate>
          <PermissionGate permission="movement.create">
            <Button variant="outline" asChild>
              <Link to={`/archives/mouvements/scan?box=${encodeURIComponent(box.qr_code)}`}>
                <ArrowLeftRight />
                Déplacer
              </Link>
            </Button>
          </PermissionGate>
          <PermissionGate permission="loan.request">
            <Button onClick={() => setLoanOpen(true)} disabled={box.status !== 'disponible'}>
              Demander un prêt
            </Button>
          </PermissionGate>
        </div>
      </header>

      <div className="grid gap-6 xl:grid-cols-[minmax(0,1.85fr)_minmax(0,1fr)]">
        <div className="min-w-0 space-y-6">
          <Card aria-labelledby="desc-title">
            <CardHeader titleId="desc-title" title="Description" />
            <dl className="grid gap-x-6 gap-y-4 px-5 pb-5 sm:grid-cols-2 lg:grid-cols-3">
              <Field label="Service producteur" value={box.service.name} />
              <Field label="Typologie" value={box.typology} />
              <Field label="Dates extrêmes" value={`${formatDate(box.date_from)} – ${formatDate(box.date_to)}`} />
              <Field label="Métrage linéaire" value={`${box.volume_ml.toLocaleString('fr-FR')} m${box.volume_estimated ? ' (estimé)' : ''} · ${box.folders_count} dossiers`} />
              <Field label="État matériel" value={box.condition} />
              <Field label="Confidentialité" value={box.confidentiality.label} />
              <Field label="Conservation" value={box.retention.rule} />
              <Field label="Sort final" value={box.retention.final_disposition} />
              <Field label="Propriétaire" value={box.owner} />
              <Field label="Créée le" value={formatDateTime(box.created_at)} />
            </dl>
          </Card>

          <Card aria-labelledby="folders-title">
            <CardHeader
              titleId="folders-title"
              title="Dossiers contenus"
              action={
                <PermissionGate permission="box.update">
                  <Button variant="outline" size="sm" onClick={() => setFolderOpen(true)}>
                    Ajouter un dossier
                  </Button>
                </PermissionGate>
              }
            />
            <Table>
              <thead>
                <tr>
                  <Th>Référence</Th>
                  <Th>Intitulé</Th>
                  <Th>Dates</Th>
                  <Th>Numérisé</Th>
                  <Th>Statut</Th>
                </tr>
              </thead>
              <tbody>
                {box.folders.map((f) => (
                  <tr key={f.id} className="hover:bg-paper-hover">
                    <Td className="whitespace-nowrap">
                      <Link to={`/archives/dossiers/${f.id}`} className="ref hover:text-brand hover:underline">
                        {f.reference}
                      </Link>
                    </Td>
                    <Td className="min-w-56">{f.title}</Td>
                    <Td className="whitespace-nowrap tabular-nums">{f.dates_label}</Td>
                    <Td className="whitespace-nowrap">{f.digitized_pages ? `${f.digitized_pages} pages` : 'Non'}</Td>
                    <Td>
                      <FolderStatusBadge status={f.status} />
                    </Td>
                  </tr>
                ))}
              </tbody>
            </Table>
          </Card>

          <BoxIncidentsCard box={box} />
        </div>

        <div className="min-w-0 space-y-6">
          <Card aria-labelledby="loc-title">
            <CardHeader titleId="loc-title" title="Localisation" />
            <div className="flex gap-4 px-5 pb-5">
              <ol className="flex-1">
                {box.location_path.map((n, i) => {
                  const last = i === box.location_path.length - 1
                  return (
                    <li key={n.type} className="relative pb-3 pl-5 last:pb-0">
                      {!last && <span aria-hidden className="absolute top-3 bottom-0 left-[4.5px] w-px bg-line-strong" />}
                      <span
                        aria-hidden
                        className={cn('absolute top-1.5 left-0 size-2.5 rounded-full border border-ink-3 bg-paper-surface', last && 'border-brand bg-brand')}
                      />
                      <div className="text-xs text-ink-3">{LOCATION_LABELS[n.type]}</div>
                      <div className={cn(last && 'font-semibold text-brand')}>{n.label}</div>
                    </li>
                  )
                })}
              </ol>
              <figure className="shrink-0 text-center">
                <img src={boxQrUrl(box.id)} alt={`QR code de ${box.reference}`} className="size-28 rounded-md border border-line bg-white p-1.5" />
                <figcaption className="mt-1.5 text-xs text-ink-3">Scanner pour ouvrir</figcaption>
              </figure>
            </div>
          </Card>

          <Card aria-labelledby="hist-title">
            <CardHeader titleId="hist-title" title="Historique" />
            <ol className="mx-5 border-t border-line">
              {box.history.map((h) => (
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
            <div className="px-5 pt-1 pb-4">
              <Link to={`/audit?object_type=box&object_id=${box.id}`} className="text-sm text-brand hover:underline">
                Voir le journal complet
              </Link>
            </div>
          </Card>
        </div>
      </div>

      {loanOpen && <LoanRequestDialog target={{ box_id: box.id }} description={`${box.reference} · ${box.title}`} onClose={() => setLoanOpen(false)} onDone={() => void queryClient.invalidateQueries({ queryKey: ['boxes', box.id] })} />}
      {folderOpen && <AddFolderDialog box={box} onClose={() => setFolderOpen(false)} />}
      {editOpen && <EditBoxDialog box={box} onClose={() => setEditOpen(false)} />}
      {statusOpen && <BoxStatusDialog box={box} onClose={() => setStatusOpen(false)} />}
    </div>
  )
}

function Field({ label, value }: { label: string; value: string }) {
  return (
    <div>
      <dt className="text-xs text-ink-3">{label}</dt>
      <dd className="mt-0.5">{value}</dd>
    </div>
  )
}


function AddFolderDialog({ box, onClose }: { box: Box; onClose: () => void }) {
  const queryClient = useQueryClient()
  const { register, handleSubmit, setError, formState } = useForm<FolderForm>({ resolver: zodResolver(folderSchema), defaultValues: { title: '', dates_label: '' } })
  const e = formState.errors
  const mutation = useMutation({
    mutationFn: (v: FolderForm) => api.post<{ data: { reference: string } }>(`/boxes/${box.id}/folders`, v),
    onSuccess: (r) => {
      void queryClient.invalidateQueries({ queryKey: ['boxes', box.id] })
      toast(`Dossier ${r.data.reference} ajouté.`)
      onClose()
    },
    onError: (err) => applyApiErrors(err, setError),
  })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title="Ajouter un dossier" description={`Dans ${box.reference}`}>
        <form noValidate className="space-y-4" onSubmit={handleSubmit((v) => mutation.mutate(v))}>
          <div>
            <Label htmlFor="nf-title">Intitulé</Label>
            <Input id="nf-title" className="mt-1 h-11" aria-invalid={!!e.title} aria-describedby="nf-title-err" {...register('title')} />
            <FieldError id="nf-title-err" message={e.title?.message} />
          </div>
          <div>
            <Label htmlFor="nf-dates">Dates (ex. 01–12/2019)</Label>
            <Input id="nf-dates" className="mt-1 h-11" aria-invalid={!!e.dates_label} aria-describedby="nf-dates-err" {...register('dates_label')} />
            <FieldError id="nf-dates-err" message={e.dates_label?.message} />
          </div>
          {mutation.isError && !e.title && !e.dates_label && <p className="text-sm text-danger">{errorMessage(mutation.error)}</p>}
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose}>
              Annuler
            </Button>
            <Button type="submit" disabled={mutation.isPending}>
              Ajouter
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
