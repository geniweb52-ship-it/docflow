import { zodResolver } from '@hookform/resolvers/zod'
import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { RowSelectionState } from '@tanstack/react-table'
import { AlertTriangle, Plus, Printer, Search } from 'lucide-react'
import { useState } from 'react'
import { Controller, useForm } from 'react-hook-form'
import { Link, useNavigate } from 'react-router'
import { z } from 'zod'
import { DataTable, type DataColumn } from '@/components/DataTable'
import { ExportMenu, type ExportFormat } from '@/components/ExportMenu'
import { LocationPicker } from '@/components/LocationPicker'
import { PageHeader } from '@/components/PageHeader'
import { Pagination } from '@/components/Pagination'
import { PermissionGate } from '@/components/PermissionGate'
import { BoxStatusBadge, ConfidentialityBadge } from '@/components/StatusBadge'
import { toast } from '@/components/toast'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Input, Label, Select } from '@/components/ui/input'
import { servicesQuery } from '@/features/common/referentials'
import { usePageSize } from '@/lib/usePageSize'
import { api } from '@/lib/api/client'
import { errorMessage, isApiError } from '@/lib/api/errors'
import { downloadFile } from '@/lib/api/files'
import type { Box, BoxSummary, ListResponse } from '@/lib/api/types'
import { formatDateTime } from '@/lib/format'
import { useUrlState } from '@/lib/useUrlState'
import { locationsQuery } from './locationsApi'

const STATUSES = [
  ['disponible', 'Disponible'],
  ['prete', 'Prêtée'],
  ['en_transfert', 'En transfert'],
  ['bloquee', 'Bloquée'],
] as const

const columns: DataColumn<BoxSummary>[] = [
  {
    id: 'reference',
    accessorKey: 'reference',
    header: 'Référence',
    enableHiding: false,
    cell: ({ row }) => (
      <Link to={`/archives/boites/${row.original.id}`} className="ref whitespace-nowrap hover:text-brand hover:underline">
        {row.original.reference}
      </Link>
    ),
  },
  {
    id: 'title',
    accessorKey: 'title',
    header: 'Intitulé',
    enableHiding: false,
    cell: ({ row }) => (
      <span className="flex min-w-56 items-center gap-2">
        {row.original.title} <ConfidentialityBadge level={row.original.confidentiality} />
      </span>
    ),
  },
  { id: 'service', accessorKey: 'service', header: 'Service' },
  { id: 'date_from', accessorKey: 'date_from', header: 'Dates', cell: ({ row }) => <span className="tabular-nums">{row.original.date_from.slice(0, 4)}</span> },
  { id: 'location', accessorKey: 'location_label', header: 'Emplacement', cell: ({ getValue }) => <span className="whitespace-nowrap">{getValue() as string}</span> },
  { id: 'folders', accessorKey: 'folders_count', header: 'Dossiers', enableSorting: false, cell: ({ getValue }) => <span className="tabular-nums">{getValue() as number}</span> },
  {
    id: 'status',
    accessorKey: 'status',
    header: 'Statut',
    cell: ({ row }) => (
      <span className="inline-flex items-center gap-1.5">
        <BoxStatusBadge status={row.original.status} />
        {row.original.open_incidents > 0 && (
          <span title={`${row.original.open_incidents} incident(s) matériel(s) ouvert(s)`} className="inline-flex items-center text-warning">
            <AlertTriangle className="size-4" aria-hidden />
            <span className="sr-only">{row.original.open_incidents} incident(s) matériel(s) ouvert(s)</span>
          </span>
        )}
      </span>
    ),
  },
  { id: 'updated_at', accessorKey: 'updated_at', header: 'Modifiée le', cell: ({ getValue }) => <span className="whitespace-nowrap tabular-nums">{formatDateTime(getValue() as string)}</span> },
]

export default function BoxesPage() {
  const { values, page, set } = useUrlState(['q', 'service', 'status', 'zone', 'location', 'incident', 'sort'] as const, { sort: 'reference' })
  const [draft, setDraft] = useState(values.q)
  const [selection, setSelection] = useState<RowSelectionState>({})
  const [createOpen, setCreateOpen] = useState(false)
  const services = useQuery(servicesQuery)
  const locations = useQuery(locationsQuery)
  const perPage = usePageSize(25)
  const query = useQuery({
    queryKey: ['boxes', 'list', values, page, perPage],
    queryFn: ({ signal }) => api.get<ListResponse<BoxSummary>>('/boxes', { ...values, page, per_page: perPage }, signal),
    placeholderData: keepPreviousData,
  })
  const selectedIds = Object.keys(selection).filter((k) => selection[k])
  const printing = useMutation({
    mutationFn: () => downloadFile('/labels/batch', { method: 'POST', body: { box_ids: selectedIds }, filename: 'etiquettes.pdf', open: true }),
    onSuccess: () => toast(`Planche de ${selectedIds.length} étiquette(s) générée.`),
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  const exporting = useMutation({
    mutationFn: (format: ExportFormat) => downloadFile('/boxes/export', { query: { ...values, format }, filename: `boites.${format}` }),
    onSuccess: () => toast('Export terminé.'),
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  const location = locations.data?.find((l) => l.id === values.location)

  return (
    <div className="mx-auto max-w-7xl">
      <PageHeader
        title="Boîtes et dossiers"
        subtitle={location ? `Emplacement : ${location.path_label}` : 'Contenants référencés dans le Store, dans votre périmètre.'}
        actions={
          <>
            <PermissionGate permission="export.run">
              <ExportMenu pending={exporting.isPending} onExport={(format) => exporting.mutate(format)} />
            </PermissionGate>
            <PermissionGate permission="box.create">
              <Button onClick={() => setCreateOpen(true)}>
                <Plus /> Nouvelle boîte
              </Button>
            </PermissionGate>
          </>
        }
      />
      <Card className="pt-4">
        <DataTable
          id="boxes"
          caption="Liste des boîtes"
          columns={columns}
          data={query.data?.data}
          isPending={query.isPending}
          error={query.error}
          onRetry={() => void query.refetch()}
          dimmed={query.isPlaceholderData}
          sort={values.sort}
          onSortChange={(sort) => set({ sort })}
          selectable
          selection={selection}
          onSelectionChange={setSelection}
          emptyMessage="Aucune boîte ne correspond à ces filtres."
          toolbar={
            <>
              <form
                role="search"
                className="relative w-full sm:w-64"
                onSubmit={(e) => {
                  e.preventDefault()
                  set({ q: draft.trim() })
                }}
              >
                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-3" aria-hidden />
                <Input value={draft} onChange={(e) => setDraft(e.target.value)} onBlur={() => draft !== values.q && set({ q: draft.trim() })} placeholder="Référence, intitulé…" aria-label="Filtrer les boîtes" className="h-11 pl-9 text-sm" />
              </form>
              <Select aria-label="Service" value={values.service} onChange={(e) => set({ service: e.target.value })} className="h-11">
                <option value="">Tous les services</option>
                {services.data?.map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.name}
                  </option>
                ))}
              </Select>
              <Select aria-label="Zone" value={values.zone} onChange={(e) => set({ zone: e.target.value, location: null })} className="h-11">
                <option value="">Toutes les zones</option>
                {locations.data
                  ?.filter((l) => l.type === 'zone')
                  .map((z) => (
                    <option key={z.id} value={z.code}>
                      {z.label}
                    </option>
                  ))}
              </Select>
              <Select aria-label="Statut" value={values.status} onChange={(e) => set({ status: e.target.value })} className="h-11">
                <option value="">Tous les statuts</option>
                {STATUSES.map(([v, l]) => (
                  <option key={v} value={v}>
                    {l}
                  </option>
                ))}
              </Select>
              <label className="inline-flex h-11 items-center gap-2 text-sm">
                <input type="checkbox" checked={values.incident === 'ouvert'} onChange={(e) => set({ incident: e.target.checked ? 'ouvert' : null })} />
                Avec incident ouvert
              </label>
              {values.location && (
                <Button variant="link" size="sm" onClick={() => set({ location: null })}>
                  Retirer le filtre d’emplacement
                </Button>
              )}
              {selectedIds.length > 0 && (
                <PermissionGate permission="label.print">
                  <Button size="sm" onClick={() => printing.mutate()} disabled={printing.isPending}>
                    <Printer /> Imprimer {selectedIds.length} étiquette{selectedIds.length > 1 ? 's' : ''}
                  </Button>
                </PermissionGate>
              )}
            </>
          }
        />
        {query.data && <Pagination page={query.data.meta.page} last={query.data.meta.last_page} total={query.data.meta.total} onPage={(p) => set({ page: p })} />}
      </Card>
      {createOpen && <CreateBoxDialog onClose={() => setCreateOpen(false)} />}
    </div>
  )
}

const boxSchema = z
  .object({
    title: z.string().trim().min(5, 'L’intitulé doit comporter au moins 5 caractères.'),
    service_id: z.string().min(1, 'Service obligatoire.'),
    typology: z.string().trim().min(2, 'Typologie obligatoire.'),
    date_from: z.string().min(1, 'Date obligatoire.'),
    date_to: z.string().min(1, 'Date obligatoire.'),
    confidentiality: z.enum(['public', 'interne', 'confidentiel', 'secret']),
    condition: z.string().min(1),
    linear_meters: z
      .string()
      .trim()
      .refine((v) => v === '' || /^\d{1,4}([.,]\d{1,2})?$/.test(v), 'Métrage invalide (en mètres, ex. 0,12).'),
    location_id: z.string().min(1, 'Choisissez une tablette.'),
  })
  .refine((v) => !v.date_from || !v.date_to || v.date_to >= v.date_from, { path: ['date_to'], message: 'La date de fin précède la date de début.' })
type BoxForm = z.infer<typeof boxSchema>

function CreateBoxDialog({ onClose }: { onClose: () => void }) {
  const qc = useQueryClient()
  const navigate = useNavigate()
  const services = useQuery(servicesQuery)
  const form = useForm<BoxForm>({ resolver: zodResolver(boxSchema), defaultValues: { confidentiality: 'interne', condition: 'Bon', linear_meters: '', location_id: '' } })
  const { register, handleSubmit, control, setError, formState } = form
  const e = formState.errors
  const m = useMutation({
    mutationFn: (v: BoxForm) => api.post<{ data: Box }>('/boxes', { ...v, linear_meters: v.linear_meters === '' ? null : Number(v.linear_meters.replace(',', '.')) }),
    onSuccess: (r) => {
      void qc.invalidateQueries({ queryKey: ['boxes'] })
      void qc.invalidateQueries({ queryKey: locationsQuery.queryKey })
      toast(`Boîte ${r.data.reference} créée. Pensez à imprimer son étiquette.`)
      navigate(`/archives/boites/${r.data.id}`)
    },
    onError: (err) => {
      // Erreurs de l'API affichées champ par champ (CDC §4.4 règle 4)
      if (isApiError(err)) for (const [k, msgs] of Object.entries(err.fieldErrors)) setError(k as keyof BoxForm, { message: msgs[0] })
    },
  })
  const field = (id: keyof BoxForm, label: string, input: React.ReactNode) => (
    <div>
      <Label htmlFor={`box-${id}`}>{label}</Label>
      <div className="mt-1">{input}</div>
      <FieldError id={`box-${id}-err`} message={e[id]?.message} />
    </div>
  )
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title="Nouvelle boîte" description="La référence et le QR code sont attribués automatiquement." className="max-w-2xl">
        <form onSubmit={handleSubmit((v) => m.mutate(v))} noValidate className="space-y-4">
          {field('title', 'Intitulé', <Input id="box-title" className="h-11" aria-invalid={!!e.title} {...register('title')} />)}
          <div className="grid gap-4 sm:grid-cols-2">
            {field(
              'service_id',
              'Service producteur',
              <Select id="box-service_id" className="w-full" aria-invalid={!!e.service_id} {...register('service_id')}>
                <option value="">Choisir…</option>
                {services.data?.filter((s) => s.active).map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.name}
                  </option>
                ))}
              </Select>,
            )}
            {field('typology', 'Typologie', <Input id="box-typology" className="h-11" placeholder="Contrats et avenants" aria-invalid={!!e.typology} {...register('typology')} />)}
            {field('date_from', 'Date de début', <Input id="box-date_from" type="date" className="h-11" aria-invalid={!!e.date_from} {...register('date_from')} />)}
            {field('date_to', 'Date de fin', <Input id="box-date_to" type="date" className="h-11" aria-invalid={!!e.date_to} {...register('date_to')} />)}
            {field(
              'confidentiality',
              'Confidentialité',
              <Select id="box-confidentiality" className="w-full" {...register('confidentiality')}>
                <option value="public">Public</option>
                <option value="interne">Interne</option>
                <option value="confidentiel">Confidentiel</option>
                <option value="secret">Secret</option>
              </Select>,
            )}
            {field(
              'condition',
              'État matériel',
              <Select id="box-condition" className="w-full" {...register('condition')}>
                <option>Bon</option>
                <option>Moyen</option>
                <option>Dégradé</option>
              </Select>,
            )}
            {field('linear_meters', 'Métrage linéaire (m, facultatif)', <Input id="box-linear_meters" className="h-11" inputMode="decimal" placeholder="0,12" aria-invalid={!!e.linear_meters} {...register('linear_meters')} />)}
          </div>
          <fieldset>
            <legend className="text-sm font-medium text-ink-2">Emplacement</legend>
            <div className="mt-1">
              <Controller control={control} name="location_id" render={({ field: f }) => <LocationPicker value={f.value} onChange={f.onChange} invalid={!!e.location_id} />} />
            </div>
            <FieldError id="box-location-err" message={e.location_id?.message} />
          </fieldset>
          {m.isError && isApiError(m.error) && !Object.keys(m.error.fieldErrors).length && <p className="text-sm text-danger">{errorMessage(m.error)}</p>}
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose}>
              Annuler
            </Button>
            <Button type="submit" disabled={m.isPending}>
              Créer la boîte
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
