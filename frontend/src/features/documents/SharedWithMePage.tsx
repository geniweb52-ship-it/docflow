import { useQuery } from '@tanstack/react-query'
import { Link } from 'react-router'
import { PageHeader } from '@/components/PageHeader'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { ConfidentialityBadge } from '@/components/StatusBadge'
import { Card } from '@/components/ui/card'
import { Table, Td, Th } from '@/components/ui/table'
import { api } from '@/lib/api/client'
import type { SharedWithMe } from '@/lib/api/types'
import { formatDate, formatDateTime } from '@/lib/format'

/** Documents qu'un collègue m'a partagés (GED-005) : consultation seule, jusqu'à la date indiquée. */
export default function SharedWithMePage() {
  const query = useQuery({
    queryKey: ['documents', 'shared-with-me'],
    queryFn: ({ signal }) => api.get<{ data: SharedWithMe[] }>('/documents/shared-with-me', undefined, signal).then((r) => r.data),
  })

  return (
    <div className="mx-auto max-w-7xl">
      <PageHeader title="Partagés avec moi" subtitle="Documents hors de votre périmètre qu’un collègue vous a partagés, en consultation seule." />
      <Card>
        {query.isPending ? (
          <Loading />
        ) : query.isError ? (
          <ErrorState error={query.error} onRetry={() => void query.refetch()} />
        ) : query.data.length === 0 ? (
          <EmptyState>Aucun document ne vous est partagé en ce moment.</EmptyState>
        ) : (
          <Table>
            <thead>
              <tr>
                <Th>Référence</Th>
                <Th>Intitulé</Th>
                <Th>Service</Th>
                <Th>Partagé par</Th>
                <Th>Jusqu’au</Th>
              </tr>
            </thead>
            <tbody>
              {query.data.map((s) => (
                <tr key={s.id} className="hover:bg-paper-hover">
                  <Td className="whitespace-nowrap">
                    <Link to={`/documents/${s.document.id}`} className="ref hover:text-brand hover:underline">
                      {s.document.reference}
                    </Link>
                  </Td>
                  <Td className="min-w-56">
                    <div className="flex items-center gap-2">
                      {s.document.title} <ConfidentialityBadge level={s.document.confidentiality} />
                    </div>
                    <div className="text-xs text-ink-3">{s.document.type}</div>
                    {s.message && <div className="mt-1 text-sm text-ink-2">« {s.message} »</div>}
                  </Td>
                  <Td className="whitespace-nowrap">{s.document.service}</Td>
                  <Td className="whitespace-nowrap">
                    {s.shared_by}
                    <div className="text-xs text-ink-3 tabular-nums">{formatDateTime(s.created_at)}</div>
                  </Td>
                  <Td className="whitespace-nowrap tabular-nums">{formatDate(s.expires_at)}</Td>
                </tr>
              ))}
            </tbody>
          </Table>
        )}
      </Card>
    </div>
  )
}
