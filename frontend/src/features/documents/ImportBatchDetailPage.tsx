import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Loader2, Lock } from 'lucide-react'
import { useCallback, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router'
import { Breadcrumb } from '@/components/Breadcrumb'
import { ExportMenu, type ExportFormat } from '@/components/ExportMenu'
import { ConfirmDialog } from '@/components/ConfirmDialog'
import { FileDropzone } from '@/components/FileDropzone'
import { PageHeader } from '@/components/PageHeader'
import { ErrorState, Loading } from '@/components/QueryState'
import { ImportItemBadge } from '@/components/StatusBadge'
import { toast } from '@/components/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Table, Td, Th } from '@/components/ui/table'
import { uploadConfigQuery } from '@/features/common/referentials'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import { downloadFile } from '@/lib/api/files'
import type { ImportBatchDetail, ImportBatchItem } from '@/lib/api/types'
import { formatBytes, formatDateTime } from '@/lib/format'
import { isDone, matchFiles, sendBatchFiles, takeHandedOffFiles, type ItemProgress } from './importBatches'

/**
 * Suivi d'un lot d'import (DIG-008) : avancement fichier par fichier, reprise en redéposant les fichiers
 * (reconnus par nom et taille ; ceux déjà traités sont ignorés), clôture et rapport CSV.
 */
export default function ImportBatchDetailPage() {
  const { id = '' } = useParams()
  const qc = useQueryClient()
  const key = ['import-batches', id]
  const query = useQuery({ queryKey: key, queryFn: ({ signal }) => api.get<{ data: ImportBatchDetail }>(`/import-batches/${id}`, undefined, signal).then((r) => r.data) })
  const config = useQuery(uploadConfigQuery)
  const [progress, setProgress] = useState<Record<string, ItemProgress>>({})
  const [running, setRunning] = useState(false)
  const [notice, setNotice] = useState<string | null>(null)
  const [closing, setClosing] = useState(false)

  const send = useCallback(
    async (batch: ImportBatchDetail, files: File[], chunkSize: number) => {
      const { pairs, unmatched, alreadyDone } = matchFiles(batch.items, files)
      const notes = [
        unmatched.length > 0 && `${unmatched.length} fichier(s) absent(s) de ce lot ignoré(s) : ${unmatched.map((f) => f.name).join(', ')}.`,
        alreadyDone.length > 0 && `${alreadyDone.length} fichier(s) déjà traité(s) ignoré(s).`,
      ].filter(Boolean)
      setNotice(notes.length ? notes.join(' ') : null)
      if (!pairs.length) return
      setRunning(true)
      await sendBatchFiles(batch.id, pairs, chunkSize, {
        progress: (itemId, p) =>
          setProgress((all) => {
            const { [itemId]: _, ...rest } = all
            return p ? { ...rest, [itemId]: p } : rest
          }),
        done: (item) =>
          qc.setQueryData<ImportBatchDetail>(key, (b) => (b ? { ...b, items: b.items.map((i) => (i.id === item.id ? item : i)) } : b)),
      })
      setRunning(false)
      await qc.invalidateQueries({ queryKey: ['import-batches'] })
      void qc.invalidateQueries({ queryKey: ['documents'] })
    },
    // eslint-disable-next-line react-hooks/exhaustive-deps -- la clé dépend uniquement de id
    [qc, id],
  )

  // Fichiers transmis par la page de dépôt : l'envoi démarre dès l'ouverture du lot
  useEffect(() => {
    if (!query.data || !config.data || query.data.status !== 'en_cours') return
    const batch = query.data
    const chunkSize = config.data.chunk_size
    // Différé : en mode strict, le premier passage est annulé avant d'avoir pris les fichiers
    const timer = setTimeout(() => {
      const files = takeHandedOffFiles(id)
      if (files.length) void send(batch, files, chunkSize)
    })
    return () => clearTimeout(timer)
  }, [id, query.data, config.data, send])

  const close = useMutation({
    mutationFn: () => api.post<{ data: ImportBatchDetail }>(`/import-batches/${id}/close`),
    onSuccess: (r) => {
      qc.setQueryData(key, r.data)
      void qc.invalidateQueries({ queryKey: ['import-batches'] })
      toast(`Lot ${r.data.reference} clos : ${r.data.counts.importe} document(s) importé(s).`)
      setClosing(false)
    },
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  const report = useMutation({
    mutationFn: (format: ExportFormat) => downloadFile(`/import-batches/${id}/report`, { query: { format }, filename: `${query.data?.reference ?? 'lot'}-rapport.${format}` }),
    onError: (e) => toast(errorMessage(e), 'error'),
  })

  if (query.isPending || config.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />
  if (config.isError) return <ErrorState error={config.error} />
  const b = query.data
  const open = b.status === 'en_cours'
  const counts = {
    importe: b.items.filter((i) => i.status === 'importe').length,
    doublon: b.items.filter((i) => i.status === 'doublon').length,
    erreur: b.items.filter((i) => i.status === 'erreur').length,
  }
  const remaining = b.items.filter((i) => !isDone(i)).length
  const pct = b.items.length ? Math.round(((counts.importe + counts.doublon) / b.items.length) * 100) : 0

  return (
    <div className="mx-auto max-w-7xl">
      <Breadcrumb items={[{ label: 'Documents', to: '/documents' }, { label: 'Imports par lot', to: '/documents/lots' }, { label: b.reference }]} />
      <PageHeader
        title={`${b.reference} · ${b.label}`}
        badge={open ? <Badge tone="primary">En cours</Badge> : <Badge>Clos</Badge>}
        subtitle={`${b.type.label} · ${b.service.name} · ${b.confidentiality.label} · ouvert le ${formatDateTime(b.created_at)}${b.closed_at ? ` · clos le ${formatDateTime(b.closed_at)}` : ''}`}
        actions={
          <>
            <ExportMenu label="Rapport" pending={report.isPending} onExport={(format) => report.mutate(format)} />
            {open && (
              <Button variant="outline" onClick={() => setClosing(true)} disabled={running}>
                <Lock /> Clore le lot
              </Button>
            )}
          </>
        }
      />

      <div className="mb-6 grid grid-cols-2 gap-px overflow-hidden rounded-lg border border-line bg-line lg:grid-cols-5">
        {(
          [
            ['Fichiers', b.items.length, ''],
            ['Importés', counts.importe, ''],
            ['Doublons', counts.doublon, counts.doublon > 0 ? 'text-warning' : ''],
            ['Erreurs', counts.erreur, counts.erreur > 0 ? 'text-danger' : ''],
            ['Avancement', `${pct} %`, ''],
          ] as const
        ).map(([label, value, tone]) => (
          <div key={label} className="bg-paper-surface px-5 py-4">
            <div className="text-[13px] text-ink-3">{label}</div>
            <div className={`mt-1 text-kpi font-semibold tabular-nums ${tone}`}>{value}</div>
          </div>
        ))}
      </div>

      {open && remaining > 0 && (
        <Card className="mb-6" aria-labelledby="resume-title">
          <CardHeader titleId="resume-title" title={running ? 'Envoi en cours…' : `Reprendre l’import (${remaining} fichier(s) à envoyer)`} />
          <div className="space-y-3 px-5 pb-5">
            <p className="text-sm text-ink-2">Déposez à nouveau les fichiers du lot : ils sont reconnus par leur nom et leur taille, et seuls ceux qui n’ont pas abouti sont envoyés.</p>
            <FileDropzone allowedExtensions={config.data.allowed_extensions} maxSize={config.data.max_size} disabled={running} onFiles={(acc) => void send(b, acc, config.data.chunk_size)} />
            {notice && (
              <p role="status" className="rounded-md bg-warning-soft px-3 py-2 text-sm text-warning">
                {notice}
              </p>
            )}
          </div>
        </Card>
      )}

      <Card>
        <Table>
          <thead>
            <tr>
              <Th className="w-12">N°</Th>
              <Th>Fichier</Th>
              <Th>Intitulé</Th>
              <Th>Taille</Th>
              <Th>Résultat</Th>
            </tr>
          </thead>
          <tbody>
            {b.items.map((i) => (
              <tr key={i.id}>
                <Td className="tabular-nums text-ink-3">{i.position}</Td>
                <Td className="max-w-64 truncate">{i.file_name}</Td>
                <Td>{i.title}</Td>
                <Td className="whitespace-nowrap tabular-nums">{formatBytes(i.size)}</Td>
                <Td className="min-w-56">
                  <ItemResult item={i} progress={progress[i.id]} />
                </Td>
              </tr>
            ))}
          </tbody>
        </Table>
      </Card>

      <ConfirmDialog
        open={closing}
        onOpenChange={setClosing}
        title={`Clore le lot ${b.reference} ?`}
        description={
          remaining > 0
            ? `${remaining} fichier(s) n’ont pas abouti : ils resteront au rapport comme non importés et le lot ne recevra plus de fichier.`
            : 'Le lot ne recevra plus de fichier. Le rapport reste disponible.'
        }
        confirmLabel="Clore"
        pending={close.isPending}
        onConfirm={() => close.mutate()}
      />
    </div>
  )
}

function ItemResult({ item, progress }: { item: ImportBatchItem; progress?: ItemProgress }) {
  if (progress && !progress.error) {
    return (
      <div className="flex items-center gap-2">
        <Loader2 className="size-4 animate-spin text-brand" aria-hidden />
        <div className="h-1.5 flex-1 rounded-full bg-paper-hover" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={progress.progress} aria-label={`Envoi de ${item.file_name}`}>
          <div className="h-full rounded-full bg-brand transition-[width]" style={{ width: `${progress.progress}%` }} />
        </div>
        <span className="text-xs tabular-nums">{progress.progress} %</span>
      </div>
    )
  }
  const error = progress?.error ?? item.error
  return (
    <div className="flex flex-wrap items-center gap-2">
      <ImportItemBadge status={progress?.error ? 'erreur' : item.status} />
      {item.document && (
        <Link to={`/documents/${item.document.id}`} className="ref text-brand hover:underline">
          {item.document.reference}
        </Link>
      )}
      {item.duplicate_of && (
        <span className="text-sm text-ink-2">
          déjà déposé :{' '}
          <Link to={`/documents/${item.duplicate_of.id}`} className="ref text-brand hover:underline">
            {item.duplicate_of.reference}
          </Link>
        </span>
      )}
      {error && <span className="text-sm text-danger">{error}</span>}
    </div>
  )
}
