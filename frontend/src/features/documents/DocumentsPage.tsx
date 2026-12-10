import { keepPreviousData, useMutation, useQuery } from '@tanstack/react-query'
import { Search, Upload } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { DataTable, type DataColumn } from '@/components/DataTable'
import { ExportMenu, type ExportFormat } from '@/components/ExportMenu'
import { PageHeader } from '@/components/PageHeader'
import { Pagination } from '@/components/Pagination'
import { PermissionGate } from '@/components/PermissionGate'
import { ConfidentialityBadge, DocumentStatusBadge } from '@/components/StatusBadge'
import { toast } from '@/components/toast'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input, Select } from '@/components/ui/input'
import { documentTypesQuery, servicesQuery } from '@/features/common/referentials'
import { usePageSize } from '@/lib/usePageSize'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import { downloadFile } from '@/lib/api/files'
import type { DocumentSummary, ListResponse } from '@/lib/api/types'
import { formatBytes, formatDateTime } from '@/lib/format'
import { useUrlState } from '@/lib/useUrlState'

const columns: DataColumn<DocumentSummary>[] = [
  {
    id: 'reference',
    accessorKey: 'reference',
    header: 'Référence',
    enableHiding: false,
    cell: ({ row }) => (
      <Link to={`/documents/${row.original.id}`} className="ref whitespace-nowrap hover:text-brand hover:underline">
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
      <span className="flex min-w-60 items-center gap-2">
        {row.original.title} <ConfidentialityBadge level={row.original.confidentiality} />
      </span>
    ),
  },
  { id: 'type', accessorKey: 'type', header: 'Type' },
  { id: 'service', accessorKey: 'service', header: 'Service' },
  { id: 'date', accessorKey: 'date', header: 'Année', cell: ({ getValue }) => <span className="tabular-nums">{getValue() as string}</span> },
  { id: 'version', accessorKey: 'version', header: 'Version', enableSorting: false, cell: ({ getValue }) => <span className="tabular-nums">v{getValue() as number}</span> },
  { id: 'size', accessorKey: 'size', header: 'Taille', cell: ({ getValue }) => <span className="whitespace-nowrap tabular-nums">{formatBytes(getValue() as number)}</span> },
  { id: 'status', accessorKey: 'status', header: 'Statut', enableSorting: false, cell: ({ row }) => <DocumentStatusBadge status={row.original.status} /> },
  { id: 'updated_at', accessorKey: 'updated_at', header: 'Modifié le', cell: ({ getValue }) => <span className="whitespace-nowrap tabular-nums">{formatDateTime(getValue() as string)}</span> },
]

export default function DocumentsPage() {
  const { values, page, set } = useUrlState(['q', 'type', 'service', 'status', 'confidentiality', 'sort'] as const, { sort: '-updated_at' })
  const [draft, setDraft] = useState(values.q)
  const types = useQuery(documentTypesQuery)
  const services = useQuery(servicesQuery)
  const perPage = usePageSize(25)
  const query = useQuery({
    queryKey: ['documents', 'list', values, page, perPage],
    queryFn: ({ signal }) => api.get<ListResponse<DocumentSummary>>('/documents', { ...values, page, per_page: perPage }, signal),
    placeholderData: keepPreviousData,
  })
  const exporting = useMutation({
    mutationFn: (format: ExportFormat) => downloadFile('/documents/export', { query: { ...values, format }, filename: `documents.${format}` }),
    onSuccess: () => toast('Export terminé.'),
    onError: (e) => toast(errorMessage(e), 'error'),
  })

  return (
    <div className="mx-auto max-w-7xl">
      <PageHeader
        title="Documents"
        subtitle="Documents numériques de votre périmètre."
        actions={
          <>
            <PermissionGate permission="export.run">
              <ExportMenu pending={exporting.isPending} onExport={(format) => exporting.mutate(format)} />
            </PermissionGate>
            <PermissionGate permission="document.create">
              <Button asChild>
                <Link to="/documents/depot">
                  <Upload /> Déposer
                </Link>
              </Button>
            </PermissionGate>
          </>
        }
      />
      <Card className="pt-4">
        <DataTable
          id="documents"
          caption="Liste des documents"
          columns={columns}
          data={query.data?.data}
          isPending={query.isPending}
          error={query.error}
          onRetry={() => void query.refetch()}
          dimmed={query.isPlaceholderData}
          sort={values.sort}
          onSortChange={(sort) => set({ sort })}
          emptyMessage="Aucun document ne correspond à ces filtres."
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
                <Input value={draft} onChange={(e) => setDraft(e.target.value)} onBlur={() => draft !== values.q && set({ q: draft.trim() })} placeholder="Référence, intitulé…" aria-label="Filtrer les documents" className="h-11 pl-9 text-sm" />
              </form>
              <Select aria-label="Type" value={values.type} onChange={(e) => set({ type: e.target.value })} className="h-11">
                <option value="">Tous les types</option>
                {types.data?.map((t) => (
                  <option key={t.id} value={t.id}>
                    {t.label}
                  </option>
                ))}
              </Select>
              <Select aria-label="Service" value={values.service} onChange={(e) => set({ service: e.target.value })} className="h-11">
                <option value="">Tous les services</option>
                {services.data?.map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.name}
                  </option>
                ))}
              </Select>
              <Select aria-label="Statut" value={values.status} onChange={(e) => set({ status: e.target.value })} className="h-11">
                <option value="">Tous les statuts</option>
                <option value="valide">Validé</option>
                <option value="brouillon">Brouillon</option>
                <option value="quarantaine">Quarantaine</option>
              </Select>
              <Select aria-label="Confidentialité" value={values.confidentiality} onChange={(e) => set({ confidentiality: e.target.value })} className="h-11">
                <option value="">Toute confidentialité</option>
                <option value="interne">Interne</option>
                <option value="confidentiel">Confidentiel</option>
              </Select>
            </>
          }
        />
        {query.data && <Pagination page={query.data.meta.page} last={query.data.meta.last_page} total={query.data.meta.total} onPage={(p) => set({ page: p })} />}
      </Card>
    </div>
  )
}
