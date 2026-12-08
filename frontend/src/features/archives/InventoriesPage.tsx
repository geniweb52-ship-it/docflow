import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link, useNavigate } from 'react-router'
import { PageHeader } from '@/components/PageHeader'
import { PermissionGate } from '@/components/PermissionGate'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { toast } from '@/components/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Label, Select } from '@/components/ui/input'
import { Table, Td, Th } from '@/components/ui/table'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import { applyApiErrors } from '@/lib/forms'
import type { InventoryCampaign, ListResponse } from '@/lib/api/types'
import { formatDateTime } from '@/lib/format'
import { cn } from '@/lib/utils'
import { locationsQuery } from './locationsApi'
import { campaignSchema, type CampaignForm } from './schemas'

/** Campagnes d'inventaire par zone (PHY-007). */
export default function InventoriesPage() {
  const query = useQuery({ queryKey: ['inventories'], queryFn: ({ signal }) => api.get<ListResponse<InventoryCampaign>>('/inventories', { sort: '-started_at' }, signal) })
  const [open, setOpen] = useState(false)

  return (
    <div className="mx-auto max-w-7xl">
      <PageHeader
        title="Campagnes d’inventaire"
        subtitle="Rapprochement entre l’emplacement théorique des boîtes et ce qui est constaté dans le Store."
        actions={
          <PermissionGate permission="inventory.manage">
            <Button onClick={() => setOpen(true)}>
              <Plus /> Nouvelle campagne
            </Button>
          </PermissionGate>
        }
      />
      <Card>
        {query.isPending ? (
          <Loading />
        ) : query.isError ? (
          <ErrorState error={query.error} onRetry={() => void query.refetch()} />
        ) : query.data.data.length === 0 ? (
          <EmptyState>Aucune campagne pour le moment.</EmptyState>
        ) : (
          <Table>
            <thead>
              <tr>
                <Th>Campagne</Th>
                <Th>Zone</Th>
                <Th>Ouverte le</Th>
                <Th>Avancement</Th>
                <Th>Écarts</Th>
                <Th>Statut</Th>
                <Th>Responsable</Th>
              </tr>
            </thead>
            <tbody>
              {query.data.data.map((c) => {
                const pct = c.expected ? Math.round((c.found / c.expected) * 100) : 0
                return (
                  <tr key={c.id} className="hover:bg-paper-hover">
                    <Td>
                      <Link to={`/archives/inventaires/${c.id}`} className="ref text-brand hover:underline">
                        {c.reference}
                      </Link>
                    </Td>
                    <Td>{c.zone_label}</Td>
                    <Td className="whitespace-nowrap tabular-nums">{formatDateTime(c.started_at)}</Td>
                    <Td className="min-w-48">
                      <div className="flex items-center gap-2">
                        <div className="h-1.5 flex-1 rounded-full bg-paper-hover" role="meter" aria-valuemin={0} aria-valuemax={100} aria-valuenow={pct} aria-label={`Avancement ${c.reference}`}>
                          <div className="h-full rounded-full bg-ink" style={{ width: `${pct}%` }} />
                        </div>
                        <span className="text-xs tabular-nums">
                          {c.found}/{c.expected}
                        </span>
                      </div>
                    </Td>
                    <Td className={cn('tabular-nums', c.discrepancies > 0 && 'font-medium text-danger')}>{c.discrepancies}</Td>
                    <Td>{c.status === 'en_cours' ? <Badge tone="primary">En cours</Badge> : <Badge>Clôturée</Badge>}</Td>
                    <Td className="whitespace-nowrap">{c.created_by}</Td>
                  </tr>
                )
              })}
            </tbody>
          </Table>
        )}
      </Card>
      {open && <NewCampaignDialog onClose={() => setOpen(false)} />}
    </div>
  )
}

function NewCampaignDialog({ onClose }: { onClose: () => void }) {
  const qc = useQueryClient()
  const navigate = useNavigate()
  const locations = useQuery(locationsQuery)
  const { register, handleSubmit, setError, formState } = useForm<CampaignForm>({ resolver: zodResolver(campaignSchema), defaultValues: { zone: '' } })
  const fe = formState.errors
  const m = useMutation({
    mutationFn: (v: CampaignForm) => api.post<{ data: InventoryCampaign }>('/inventories', v),
    onSuccess: (r) => {
      void qc.invalidateQueries({ queryKey: ['inventories'] })
      toast(`Campagne ${r.data.reference} ouverte : ${r.data.expected} boîtes attendues.`)
      navigate(`/archives/inventaires/${r.data.id}`)
    },
    onError: (err) => applyApiErrors(err, setError),
  })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title="Nouvelle campagne d’inventaire" description="La liste théorique des boîtes de la zone est figée à l’ouverture.">
        <form noValidate className="space-y-4" onSubmit={handleSubmit((v) => m.mutate(v))}>
          <div>
            <Label htmlFor="inv-zone">Zone</Label>
            <Select id="inv-zone" className="mt-1 w-full" aria-invalid={!!fe.zone} aria-describedby="inv-zone-err" {...register('zone')}>
              <option value="">Choisir une zone…</option>
              {locations.data
                ?.filter((l) => l.type === 'zone')
                .map((z) => (
                  <option key={z.id} value={z.code}>
                    {z.label} · {z.boxes_count} boîtes
                  </option>
                ))}
            </Select>
            <FieldError id="inv-zone-err" message={fe.zone?.message} />
          </div>
          {m.isError && !Object.keys(fe).length && <p className="text-sm text-danger">{errorMessage(m.error)}</p>}
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose}>
              Annuler
            </Button>
            <Button type="submit" disabled={m.isPending}>
              Ouvrir la campagne
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
