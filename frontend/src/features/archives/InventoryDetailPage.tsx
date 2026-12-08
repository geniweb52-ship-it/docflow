import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Lock, ScanLine } from 'lucide-react'
import { useRef, useState } from 'react'
import { useParams } from 'react-router'
import { Breadcrumb } from '@/components/Breadcrumb'
import { ExportMenu, type ExportFormat } from '@/components/ExportMenu'
import { ConfirmDialog } from '@/components/ConfirmDialog'
import { PageHeader } from '@/components/PageHeader'
import { PermissionGate } from '@/components/PermissionGate'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { FindingBadge } from '@/components/StatusBadge'
import { Tabs } from '@/components/Tabs'
import { toast } from '@/components/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Input, Label } from '@/components/ui/input'
import { Table, Td, Th } from '@/components/ui/table'
import { useCan } from '@/features/auth/api'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import { downloadFile } from '@/lib/api/files'
import type { FindingResult, InventoryDetail, InventoryFinding } from '@/lib/api/types'
import { formatDateTime } from '@/lib/format'

type Filter = 'ecarts' | 'a_scanner' | 'tous'

/** Saisie d'inventaire par scan (douchette ou saisie clavier) et rapport d'écarts. */
export default function InventoryDetailPage() {
  const { id = '' } = useParams()
  const qc = useQueryClient()
  const canManage = useCan('inventory.manage')
  const query = useQuery({ queryKey: ['inventories', id], queryFn: ({ signal }) => api.get<{ data: InventoryDetail }>(`/inventories/${id}`, undefined, signal).then((r) => r.data) })
  const [filter, setFilter] = useState<Filter>('ecarts')
  const [shelf, setShelf] = useState('')
  const [code, setCode] = useState('')
  const [last, setLast] = useState<InventoryFinding | null>(null)
  const [closing, setClosing] = useState(false)
  const codeRef = useRef<HTMLInputElement>(null)

  const scan = useMutation({
    mutationFn: (c: string) => api.post<{ data: InventoryFinding }>(`/inventories/${id}/findings`, { code: c, location_code: shelf || undefined }),
    onSuccess: (r) => {
      setLast(r.data)
      setCode('')
      navigator.vibrate?.(r.data.result === 'conforme' ? 40 : [80, 60, 80])
      void qc.invalidateQueries({ queryKey: ['inventories'] })
      codeRef.current?.focus()
    },
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  const close = useMutation({
    mutationFn: () => api.post<{ data: InventoryDetail }>(`/inventories/${id}/close`),
    onSuccess: (r) => {
      void qc.invalidateQueries({ queryKey: ['inventories'] })
      toast(`Campagne clôturée : ${r.data.discrepancies} écart(s) au rapport.`)
      setClosing(false)
    },
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  const report = useMutation({
    mutationFn: (format: ExportFormat) => downloadFile(`/inventories/${id}/report`, { query: { format }, filename: `${query.data?.reference ?? 'inventaire'}-ecarts.${format}` }),
    onError: (e) => toast(errorMessage(e), 'error'),
  })

  if (query.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />
  const c = query.data
  const open = c.status === 'en_cours'
  const isGap = (f: InventoryFinding) => f.result !== 'conforme' && (!open || f.scanned_at !== null || f.result === 'inconnu')
  const rows = c.findings.filter((f) => (filter === 'tous' ? true : filter === 'ecarts' ? isGap(f) : f.scanned_at === null))
  const counts = { ecarts: c.findings.filter(isGap).length, a_scanner: c.findings.filter((f) => f.scanned_at === null).length, tous: c.findings.length }
  const pct = c.expected ? Math.round((c.found / c.expected) * 100) : 0

  return (
    <div className="mx-auto max-w-7xl">
      <Breadcrumb items={[{ label: 'Archives physiques', to: '/archives/emplacements' }, { label: 'Inventaires', to: '/archives/inventaires' }, { label: c.reference }]} />
      <PageHeader
        title={`${c.reference} · ${c.zone_label}`}
        badge={open ? <Badge tone="primary">En cours</Badge> : <Badge>Clôturée</Badge>}
        subtitle={`Ouverte le ${formatDateTime(c.started_at)} par ${c.created_by}${c.closed_at ? ` · clôturée le ${formatDateTime(c.closed_at)}` : ''}`}
        actions={
          <>
            <ExportMenu label="Rapport d’écarts" pending={report.isPending} onExport={(format) => report.mutate(format)} />
            {open && (
              <PermissionGate permission="inventory.manage">
                <Button variant="outline" onClick={() => setClosing(true)}>
                  <Lock /> Clôturer
                </Button>
              </PermissionGate>
            )}
          </>
        }
      />

      <div className="mb-6 grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-line bg-line lg:grid-cols-4">
        {[
          ['Attendues', c.expected],
          ['Constatées', c.found],
          ['Avancement', `${pct} %`],
          ['Écarts', c.discrepancies],
        ].map(([label, value]) => (
          <div key={label} className="bg-paper-surface px-5 py-4">
            <div className="text-[13px] text-ink-3">{label}</div>
            <div className={`mt-1 text-kpi font-semibold tabular-nums ${label === 'Écarts' && Number(value) > 0 ? 'text-danger' : ''}`}>{value}</div>
          </div>
        ))}
      </div>

      {open && canManage && (
        <Card className="mb-6" aria-labelledby="scan-title">
          <CardHeader titleId="scan-title" title="Saisie par scan" action={<span className="text-xs text-ink-3">douchette USB, caméra ou clavier</span>} />
          <form
            className="grid gap-4 px-5 pb-5 sm:grid-cols-[14rem_minmax(0,1fr)_auto] sm:items-end"
            onSubmit={(e) => {
              e.preventDefault()
              if (code.trim()) scan.mutate(code.trim().toUpperCase())
            }}
          >
            <div>
              <Label htmlFor="inv-shelf">Tablette en cours</Label>
              <Input id="inv-shelf" className="ref mt-1 h-11" placeholder="ex. B-R09-T3" value={shelf} onChange={(e) => setShelf(e.target.value.toUpperCase())} />
            </div>
            <div>
              <Label htmlFor="inv-code">Code de la boîte</Label>
              <Input id="inv-code" ref={codeRef} autoFocus className="ref mt-1 h-11" placeholder="Scannez l’étiquette…" value={code} onChange={(e) => setCode(e.target.value)} />
            </div>
            <Button type="submit" className="h-10" disabled={!code.trim() || scan.isPending}>
              <ScanLine /> Enregistrer
            </Button>
          </form>
          {last && (
            <p role="status" className={`mx-5 mb-5 rounded-md px-3 py-2 text-sm ${last.result === 'conforme' ? 'bg-success-soft text-success' : 'bg-warning-soft text-warning'}`}>
              <span className="ref font-semibold">{last.code}</span> — {resultText(last.result)}
              {last.result === 'hors_place' && last.expected_location && ` (attendue : ${last.expected_location})`}
            </p>
          )}
        </Card>
      )}

      <Tabs
        label="Filtre des constats"
        value={filter}
        onChange={setFilter}
        tabs={[
          { key: 'ecarts', label: 'Écarts', count: counts.ecarts, tone: 'danger' },
          { key: 'a_scanner', label: 'Non encore scannées', count: counts.a_scanner },
          { key: 'tous', label: 'Toutes', count: counts.tous },
        ]}
      />
      <Card>
        {rows.length === 0 ? (
          <EmptyState>{filter === 'ecarts' ? 'Aucun écart constaté.' : 'Rien à afficher.'}</EmptyState>
        ) : (
          <Table>
            <thead>
              <tr>
                <Th>Code</Th>
                <Th>Intitulé</Th>
                <Th>Emplacement théorique</Th>
                <Th>Constaté</Th>
                <Th>Résultat</Th>
                <Th>Scanné</Th>
              </tr>
            </thead>
            <tbody>
              {rows.slice(0, 300).map((f) => (
                <tr key={f.id}>
                  <Td className="ref whitespace-nowrap">{f.code}</Td>
                  <Td className="min-w-48">{f.title ?? <span className="text-ink-3">Inconnue du référentiel</span>}</Td>
                  <Td className="whitespace-nowrap">{f.expected_location ?? '—'}</Td>
                  <Td className="whitespace-nowrap">{f.found_location ?? '—'}</Td>
                  <Td>{f.scanned_at || !open ? <FindingBadge status={f.result} /> : <Badge>À scanner</Badge>}</Td>
                  <Td className="text-xs whitespace-nowrap text-ink-3">{f.scanned_at ? `${formatDateTime(f.scanned_at)} · ${f.scanned_by}` : '—'}</Td>
                </tr>
              ))}
            </tbody>
          </Table>
        )}
      </Card>

      <ConfirmDialog
        open={closing}
        onOpenChange={setClosing}
        title={`Clôturer ${c.reference}`}
        description={`${counts.a_scanner} boîte(s) non scannée(s) seront déclarées « non localisées ». Le rapport d’écarts sera figé.`}
        confirmLabel="Clôturer la campagne"
        requireReason
        pending={close.isPending}
        onConfirm={() => close.mutate()}
      />
    </div>
  )
}

function resultText(r: FindingResult) {
  return { conforme: 'conforme, à sa place.', hors_place: 'trouvée hors de sa place.', inconnu: 'code inconnu du référentiel.', manquant: 'non localisée.' }[r]
}
