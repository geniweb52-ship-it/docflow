import { useMutation, useQuery } from '@tanstack/react-query'
import { ScanLine } from 'lucide-react'
import { useState } from 'react'
import { Link } from 'react-router'
import { ExportMenu, type ExportFormat } from '@/components/ExportMenu'
import { PermissionGate } from '@/components/PermissionGate'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { toast } from '@/components/toast'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Input, Select } from '@/components/ui/input'
import { Table, Td, Th } from '@/components/ui/table'
import { errorMessage } from '@/lib/api/errors'
import { downloadFile } from '@/lib/api/files'
import { formatDateTime } from '@/lib/format'
import { movementsQuery } from './api'
import { MOVEMENT_TYPES } from './schemas'

export default function MovementsPage() {
  const query = useQuery(movementsQuery)
  const [report, setReport] = useState({ from: '', to: '', type: '' })
  const exporting = useMutation({
    mutationFn: (format: ExportFormat) => downloadFile('/movements/export', { query: { ...report, format }, filename: `mouvements.${format}` }),
    onSuccess: () => toast('Rapport des mouvements exporté.'),
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  return (
    <div className="mx-auto max-w-7xl">
      <header className="mb-6 flex flex-wrap items-center justify-between gap-4">
        <h1 className="text-title font-semibold tracking-[-0.02em]">Mouvements</h1>
        <Button asChild>
          <Link to="/archives/mouvements/scan">
            <ScanLine />
            Nouveau déplacement
          </Link>
        </Button>
      </header>
      <PermissionGate permission="export.run">
        <Card aria-labelledby="report-title" className="mb-6">
          <CardHeader titleId="report-title" title="Rapport des mouvements" action={<span className="text-xs text-ink-3">boîtes de votre périmètre</span>} />
          <div className="flex flex-wrap items-center gap-3 px-5 pb-5">
            <label className="flex items-center gap-1 text-sm text-ink-3">
              Du
              <Input type="date" value={report.from} onChange={(e) => setReport({ ...report, from: e.target.value })} className="h-11 w-36 text-sm" aria-label="Date de début" />
            </label>
            <label className="flex items-center gap-1 text-sm text-ink-3">
              au
              <Input type="date" value={report.to} min={report.from || undefined} onChange={(e) => setReport({ ...report, to: e.target.value })} className="h-11 w-36 text-sm" aria-label="Date de fin" />
            </label>
            <Select aria-label="Type de mouvement" value={report.type} onChange={(e) => setReport({ ...report, type: e.target.value })} className="h-11">
              <option value="">Tous les types</option>
              {MOVEMENT_TYPES.map((t) => (
                <option key={t.value} value={t.value}>
                  {t.label}
                </option>
              ))}
            </Select>
            <ExportMenu label="Exporter le rapport" pending={exporting.isPending} onExport={(format) => exporting.mutate(format)} />
          </div>
        </Card>
      </PermissionGate>
      <Card aria-labelledby="journal-title">
        <CardHeader titleId="journal-title" title="Journal des mouvements" action={<span className="text-xs text-ink-3">non modifiable</span>} />
        {query.isPending ? (
          <Loading />
        ) : query.isError ? (
          <ErrorState error={query.error} onRetry={() => void query.refetch()} />
        ) : query.data.length === 0 ? (
          <EmptyState>Aucun mouvement enregistré.</EmptyState>
        ) : (
          <Table>
            <thead>
              <tr>
                <Th>Date</Th>
                <Th>Objet</Th>
                <Th>Origine</Th>
                <Th>Destination</Th>
                <Th>Type</Th>
                <Th>Motif</Th>
                <Th>Auteur</Th>
              </tr>
            </thead>
            <tbody>
              {query.data.map((m) => (
                <tr key={m.id}>
                  <Td className="whitespace-nowrap tabular-nums">{formatDateTime(m.moved_at)}</Td>
                  <Td>
                    <div className="ref">{m.object_reference}</div>
                    <div className="text-xs text-ink-3">{m.object_label}</div>
                  </Td>
                  <Td className="whitespace-nowrap">{m.from_label}</Td>
                  <Td className="whitespace-nowrap">{m.to_label}</Td>
                  <Td className="whitespace-nowrap">{m.type_label}</Td>
                  <Td>{m.reason}</Td>
                  <Td className="whitespace-nowrap">{m.actor}</Td>
                </tr>
              ))}
            </tbody>
          </Table>
        )}
      </Card>
    </div>
  )
}
