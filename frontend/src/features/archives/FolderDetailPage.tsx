import { useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { Link, useParams } from 'react-router'
import { AuditTimeline } from '@/components/AuditTimeline'
import { Breadcrumb } from '@/components/Breadcrumb'
import { DescriptionList, PageHeader } from '@/components/PageHeader'
import { PermissionGate } from '@/components/PermissionGate'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { ConfidentialityBadge, DocumentStatusBadge, FolderStatusBadge, LoanStatusBadge } from '@/components/StatusBadge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Table, Td, Th } from '@/components/ui/table'
import { api } from '@/lib/api/client'
import type { Folder } from '@/lib/api/types'
import { formatDate, formatDateTime } from '@/lib/format'
import { LoanRequestDialog } from './LoanRequestDialog'

export default function FolderDetailPage() {
  const { id = '' } = useParams()
  const query = useQuery({ queryKey: ['folders', id], queryFn: ({ signal }) => api.get<{ data: Folder }>(`/folders/${encodeURIComponent(id)}`, undefined, signal).then((r) => r.data) })
  const [loanOpen, setLoanOpen] = useState(false)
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
          <PermissionGate permission="loan.request">
            <Button onClick={() => setLoanOpen(true)} disabled={!!activeLoan || f.status !== 'en_place'} title={activeLoan ? `Prêt ${activeLoan.reference} en cours` : undefined}>
              Demander un prêt
            </Button>
          </PermissionGate>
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
      {loanOpen && <LoanRequestDialog target={{ folder_id: f.id }} description={`${f.reference} · ${f.title}`} onClose={() => setLoanOpen(false)} onDone={() => void query.refetch()} />}
    </div>
  )
}
