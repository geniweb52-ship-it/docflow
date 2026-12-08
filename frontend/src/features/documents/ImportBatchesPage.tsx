import { useQuery } from '@tanstack/react-query'
import { Upload } from 'lucide-react'
import { Link } from 'react-router'
import { PageHeader } from '@/components/PageHeader'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Table, Td, Th } from '@/components/ui/table'
import { api } from '@/lib/api/client'
import type { ImportBatch, ListResponse } from '@/lib/api/types'
import { formatDateTime } from '@/lib/format'
import { cn } from '@/lib/utils'

/** Mes lots d'import (DIG-008), les plus récents d'abord. */
export default function ImportBatchesPage() {
  const query = useQuery({
    queryKey: ['import-batches', 'list'],
    queryFn: ({ signal }) => api.get<ListResponse<ImportBatch>>('/import-batches', { per_page: 50 }, signal),
  })

  return (
    <div className="mx-auto max-w-7xl">
      <PageHeader
        title="Imports par lot"
        subtitle="Vos lots de documents numérisés : un lot interrompu se reprend en redéposant ses fichiers."
        actions={
          <Button asChild>
            <Link to="/documents/depot">
              <Upload /> Nouveau dépôt
            </Link>
          </Button>
        }
      />
      <Card>
        {query.isPending ? (
          <Loading />
        ) : query.isError ? (
          <ErrorState error={query.error} onRetry={() => void query.refetch()} />
        ) : query.data.data.length === 0 ? (
          <EmptyState>Aucun lot. Sur la page de dépôt, cochez « Enregistrer comme lot d’import » pour suivre un dépôt de plusieurs fichiers.</EmptyState>
        ) : (
          <Table>
            <thead>
              <tr>
                <Th>Lot</Th>
                <Th>Libellé</Th>
                <Th>Type · service</Th>
                <Th>Ouvert le</Th>
                <Th>Résultat</Th>
                <Th>Statut</Th>
              </tr>
            </thead>
            <tbody>
              {query.data.data.map((b) => (
                <tr key={b.id} className="hover:bg-paper-hover">
                  <Td>
                    <Link to={`/documents/lots/${b.id}`} className="ref text-brand hover:underline">
                      {b.reference}
                    </Link>
                  </Td>
                  <Td>{b.label}</Td>
                  <Td className="text-ink-2">
                    {b.type.label} · {b.service.name}
                  </Td>
                  <Td className="whitespace-nowrap tabular-nums">{formatDateTime(b.created_at)}</Td>
                  <Td className="whitespace-nowrap text-sm tabular-nums">
                    {b.counts.importe}/{b.counts.total} importé(s)
                    {b.counts.doublon > 0 && <span className="text-warning"> · {b.counts.doublon} doublon(s)</span>}
                    <span className={cn(b.counts.erreur > 0 && 'text-danger')}>{b.counts.erreur > 0 && ` · ${b.counts.erreur} erreur(s)`}</span>
                  </Td>
                  <Td>{b.status === 'en_cours' ? <Badge tone="primary">En cours</Badge> : <Badge>Clos</Badge>}</Td>
                </tr>
              ))}
            </tbody>
          </Table>
        )}
      </Card>
    </div>
  )
}
