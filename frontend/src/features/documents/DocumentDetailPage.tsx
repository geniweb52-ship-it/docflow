import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, Copy, FileUp, Lock, Share2, ShieldAlert, ShieldCheck, Unlock } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { z } from 'zod'
import { Link, useParams, useSearchParams } from 'react-router'
import { AuditTimeline } from '@/components/AuditTimeline'
import { Breadcrumb } from '@/components/Breadcrumb'
import { ConfirmDialog } from '@/components/ConfirmDialog'
import { DocumentViewer } from '@/components/DocumentViewer'
import { FileDropzone } from '@/components/FileDropzone'
import { DescriptionList, PageHeader } from '@/components/PageHeader'
import { PermissionGate } from '@/components/PermissionGate'
import { ErrorState, Loading } from '@/components/QueryState'
import { AvStatusBadge, ConfidentialityBadge, DocumentStatusBadge, OcrStatusBadge } from '@/components/StatusBadge'
import { Tabs } from '@/components/Tabs'
import { toast } from '@/components/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Input, Label } from '@/components/ui/input'
import { Table, Td, Th } from '@/components/ui/table'
import { useCan } from '@/features/auth/api'
import { uploadConfigQuery } from '@/features/common/referentials'
import { api } from '@/lib/api/client'
import { errorMessage, isApiError } from '@/lib/api/errors'
import { uploadFile } from '@/lib/api/files'
import type { DocumentDetail } from '@/lib/api/types'
import { formatBytes, formatDateTime } from '@/lib/format'
import { applyApiErrors } from '@/lib/forms'
import { CommentsPanel } from './CommentsPanel'
import { KeywordsEditor } from './KeywordsEditor'
import { OcrTextPanel } from './OcrTextPanel'
import { RelationsPanel } from './RelationsPanel'
import { SharesPanel } from './SharesPanel'

type Tab = 'apercu' | 'ocr' | 'versions' | 'relations' | 'commentaires' | 'partages' | 'historique'
const TABS: Tab[] = ['apercu', 'ocr', 'versions', 'relations', 'commentaires', 'partages', 'historique']

/** Fiche document : visionneuse, métadonnées, versions, relations, empreinte, OCR, historique (GED-001 à 004). */
export default function DocumentDetailPage() {
  const { id = '' } = useParams()
  const qc = useQueryClient()
  const canDownload = useCan('document.download')
  const canShare = useCan('document.create')
  // Lien d'une notification : /documents/:id?onglet=commentaires
  const [searchParams] = useSearchParams()
  const wanted = searchParams.get('onglet') as Tab | null
  const [tab, setTab] = useState<Tab>(wanted && TABS.includes(wanted) ? wanted : 'apercu')
  const [versionOpen, setVersionOpen] = useState(false)
  const [holdOpen, setHoldOpen] = useState(false)
  const query = useQuery({
    queryKey: ['documents', id],
    queryFn: ({ signal }) => api.get<{ data: DocumentDetail }>(`/documents/${encodeURIComponent(id)}`, undefined, signal).then((r) => r.data),
    // Suit l'avancement de la quarantaine et de l'OCR
    refetchInterval: (q) => {
      const data = q.state.data
      if (!data) return false
      if (data.status === 'quarantaine' || data.current_file.ocr_status === 'en_cours') return 2000
      return data.current_file.ocr_status === 'en_attente' ? 10_000 : false
    },
  })
  const d = query.data
  const ready = !!d && d.current_file.av_status === 'sain'
  const preview = useQuery({
    queryKey: ['files', d?.current_file.id, 'preview'],
    queryFn: () => api.get<{ data: { url: string; mime: string } }>(`/files/${d!.current_file.id}/preview`).then((r) => r.data),
    enabled: ready,
    staleTime: 4 * 60_000, // URL signée valable 5 minutes
  })

  const update = useMutation({
    mutationFn: (body: Record<string, unknown>) => api.patch<{ data: DocumentDetail }>(`/documents/${id}`, body),
    onSuccess: (r) => {
      qc.setQueryData(['documents', id], r.data)
      void qc.invalidateQueries({ queryKey: ['documents', 'list'] })
    },
    onError: (e) => toast(errorMessage(e), 'error'),
  })

  async function download() {
    try {
      const r = await api.get<{ data: { url: string } }>(`/files/${d!.current_file.id}/download`)
      const a = document.createElement('a')
      a.href = r.data.url
      a.download = d!.current_file.original_name
      document.body.append(a)
      a.click()
      a.remove()
    } catch (e) {
      toast(errorMessage(e), 'error')
    }
  }

  if (query.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />
  const doc = query.data
  const f = doc.current_file

  return (
    <div className="mx-auto max-w-7xl">
      <Breadcrumb items={[{ label: 'Documents', to: '/documents' }, { label: doc.reference }]} />
      <PageHeader
        title={doc.title}
        badge={
          <>
            <DocumentStatusBadge status={doc.status} />
            <ConfidentialityBadge level={doc.confidentiality} />
            {doc.legal_hold && (
              <Badge tone="danger">
                <Lock className="mr-1 size-3" /> Gel juridique
              </Badge>
            )}
          </>
        }
        subtitle={
          <>
            <span className="ref font-semibold text-ink">{doc.reference}</span> · {doc.type} · Service {doc.service} · modifié le {formatDateTime(doc.updated_at)} par {doc.updated_by}
          </>
        }
        actions={
          doc.access === 'perimetre' && (
          <PermissionGate permission="document.create">
            {doc.status === 'brouillon' && (
              <Button variant="outline" onClick={() => update.mutate({ status: 'valide' }, { onSuccess: () => toast('Document validé.') })} disabled={update.isPending}>
                <CheckCircle2 /> Valider
              </Button>
            )}
            <Button variant="outline" onClick={() => setVersionOpen(true)} disabled={doc.status === 'quarantaine' || doc.legal_hold}>
              <FileUp /> Nouvelle version
            </Button>
            <PermissionGate permission="disposal.approve">
              <Button variant="outline" onClick={() => setHoldOpen(true)}>
                {doc.legal_hold ? <Unlock /> : <Lock />} {doc.legal_hold ? 'Lever le gel' : 'Gel juridique'}
              </Button>
            </PermissionGate>
          </PermissionGate>
          )
        }
      />

      {doc.access === 'partage' && (
        <div role="status" className="mb-6 flex items-center gap-3 rounded-lg border border-brand/30 bg-brand-soft px-4 py-3 text-sm text-brand-dark">
          <Share2 className="size-5 shrink-0" /> Ce document vous a été partagé : consultation seule, sans téléchargement ni modification. Vous pouvez le commenter.
        </div>
      )}

      {doc.status === 'quarantaine' && (
        <div role="status" className="mb-6 flex items-center gap-3 rounded-lg border border-warning/30 bg-warning-soft px-4 py-3 text-sm text-warning">
          <ShieldAlert className="size-5 shrink-0" /> Fichier en quarantaine : l’analyse antivirus est en cours. L’aperçu sera disponible dès le verdict.
        </div>
      )}
      {!f.integrity_ok && (
        <div role="alert" className="mb-6 flex items-center gap-3 rounded-lg border border-danger/30 bg-danger-soft px-4 py-3 text-sm text-danger">
          <ShieldAlert className="size-5 shrink-0" /> L’empreinte SHA-256 recalculée le {formatDateTime(f.integrity_checked_at)} ne correspond pas à l’empreinte enregistrée. Comparez avec la sauvegarde avant toute action.
        </div>
      )}

      <div className="grid gap-6 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <div className="min-w-0">
          <Tabs
            label="Sections du document"
            value={tab}
            onChange={setTab}
            tabs={[
              { key: 'apercu', label: 'Aperçu' },
              ...(f.ocr_status !== 'non_applicable' ? [{ key: 'ocr' as const, label: 'Texte OCR' }] : []),
              { key: 'versions', label: 'Versions', count: doc.versions.length },
              { key: 'relations', label: 'Relations', count: doc.relations.length },
              { key: 'commentaires', label: 'Commentaires' },
              ...(doc.access === 'perimetre' && canShare ? [{ key: 'partages' as const, label: 'Partages' }] : []),
              { key: 'historique', label: 'Historique' },
            ]}
          />
          {tab === 'apercu' &&
            (ready ? (
              preview.isError ? (
                <ErrorState error={preview.error} onRetry={() => void preview.refetch()} />
              ) : (
                <div className="h-[70vh]">
                  <DocumentViewer url={preview.data?.url} mime={preview.data?.mime ?? f.mime} title={doc.title} onDownload={canDownload && doc.access === 'perimetre' ? () => void download() : undefined} />
                </div>
              )
            ) : (
              <Card className="flex h-80 items-center justify-center text-sm text-ink-3">Aperçu indisponible pendant l’analyse antivirus.</Card>
            ))}
          {tab === 'versions' && (
            <Card>
              <Table>
                <thead>
                  <tr>
                    <Th>Version</Th>
                    <Th>Fichier</Th>
                    <Th>Commentaire</Th>
                    <Th>Auteur</Th>
                    <Th>Date</Th>
                  </tr>
                </thead>
                <tbody>
                  {doc.versions.map((v) => (
                    <tr key={v.id}>
                      <Td className="whitespace-nowrap">
                        v{v.version_no} {v.is_current && <Badge tone="success">Courante</Badge>}
                      </Td>
                      <Td>
                        <div className="break-all">{v.original_name}</div>
                        <div className="ref text-xs text-ink-3" title={v.sha256}>
                          {formatBytes(v.size)} · {v.sha256.slice(0, 16)}…
                        </div>
                      </Td>
                      <Td>{v.comment}</Td>
                      <Td className="whitespace-nowrap">{v.author}</Td>
                      <Td className="whitespace-nowrap tabular-nums">{formatDateTime(v.created_at)}</Td>
                    </tr>
                  ))}
                </tbody>
              </Table>
              <p className="px-5 py-3 text-xs text-ink-3">Aucune version n’est écrasée : chaque dépôt crée une nouvelle version, l’original est conservé.</p>
            </Card>
          )}
          {tab === 'ocr' && <OcrTextPanel doc={doc} />}
          {tab === 'relations' && <RelationsPanel doc={doc} />}
          {tab === 'commentaires' && <CommentsPanel doc={doc} />}
          {tab === 'partages' && <SharesPanel doc={doc} />}
          {tab === 'historique' && (
            <Card className="pt-2">
              <AuditTimeline entries={doc.history} />
            </Card>
          )}
        </div>

        <div className="min-w-0 space-y-6">
          <Card aria-labelledby="doc-meta">
            <CardHeader titleId="doc-meta" title="Métadonnées" />
            <div className="px-5 pt-4">
              <KeywordsEditor
                keywords={doc.keywords}
                locked={doc.legal_hold || doc.access === 'partage'}
                pending={update.isPending}
                onSave={(keywords, done) =>
                  update.mutate(
                    { keywords },
                    {
                      onSuccess: () => {
                        toast('Mots-clés enregistrés.')
                        done()
                      },
                    },
                  )
                }
              />
            </div>
            <DescriptionList
              cols={2}
              items={[
                { label: 'Type', value: doc.type },
                { label: 'Service', value: doc.service },
                { label: 'Classement', value: doc.classification },
                { label: 'Propriétaire', value: doc.owner },
                ...Object.entries(doc.metadata).map(([label, value]) => ({ label, value: value || '—' })),
                { label: 'Créé le', value: `${formatDateTime(doc.created_at)} par ${doc.created_by}` },
                { label: 'Modifié le', value: `${formatDateTime(doc.updated_at)} par ${doc.updated_by}` },
              ]}
            />
          </Card>

          <Card aria-labelledby="doc-file">
            <CardHeader titleId="doc-file" title="Fichier et intégrité" />
            <DescriptionList
              cols={2}
              items={[
                { label: 'Nom d’origine', value: <span className="break-all">{f.original_name}</span> },
                { label: 'Taille', value: formatBytes(f.size) },
                { label: 'Type détecté', value: <span className="ref">{f.mime}</span> },
                { label: 'Antivirus', value: <AvStatusBadge status={f.av_status} /> },
                { label: 'OCR', value: <OcrStatusBadge status={f.ocr_status} /> },
                {
                  label: 'Contrôle d’intégrité',
                  value: f.integrity_ok ? (
                    <span className="inline-flex items-center gap-1 text-success">
                      <ShieldCheck className="size-4" /> Conforme · {formatDateTime(f.integrity_checked_at)}
                    </span>
                  ) : (
                    <span className="inline-flex items-center gap-1 text-danger">
                      <ShieldAlert className="size-4" /> Écart détecté
                    </span>
                  ),
                },
              ]}
            />
            <div className="px-5 pb-5">
              <div className="text-xs text-ink-3">Empreinte SHA-256</div>
              <div className="mt-1 flex items-start gap-2">
                <code className="ref flex-1 rounded bg-paper p-2 text-xs break-all">{f.sha256}</code>
                <Button
                  variant="ghost"
                  size="icon"
                  aria-label="Copier l’empreinte"
                  onClick={() => {
                    void navigator.clipboard?.writeText(f.sha256)
                    toast('Empreinte copiée.')
                  }}
                >
                  <Copy />
                </Button>
              </div>
            </div>
          </Card>

          <Card aria-labelledby="doc-folder">
            <CardHeader titleId="doc-folder" title="Dossier physique lié" />
            {doc.folder ? (
              <div className="px-5 pb-5 text-sm">
                <Link to={`/archives/dossiers/${doc.folder.id}`} className="ref text-brand hover:underline">
                  {doc.folder.reference}
                </Link>
                <div className="mt-0.5">{doc.folder.title}</div>
                <div className="mt-0.5 text-ink-3">{doc.folder.location_label}</div>
              </div>
            ) : (
              <p className="px-5 pb-5 text-sm text-ink-3">Document nativement numérique, sans original papier.</p>
            )}
          </Card>
        </div>
      </div>

      {versionOpen && <NewVersionDialog doc={doc} onClose={() => setVersionOpen(false)} />}
      <ConfirmDialog
        open={holdOpen}
        onOpenChange={setHoldOpen}
        title={doc.legal_hold ? 'Lever le gel juridique' : 'Poser un gel juridique'}
        description={doc.legal_hold ? 'Le document redeviendra soumis aux règles de conservation.' : 'Le document ne pourra plus être modifié ni éliminé tant que le gel est actif.'}
        confirmLabel={doc.legal_hold ? 'Lever le gel' : 'Poser le gel'}
        requireReason
        danger={!doc.legal_hold}
        pending={update.isPending}
        onConfirm={(reason) =>
          update.mutate(
            { legal_hold: !doc.legal_hold, reason },
            {
              onSuccess: () => {
                setHoldOpen(false)
                toast(doc.legal_hold ? 'Gel juridique levé.' : 'Gel juridique posé.')
              },
            },
          )
        }
      />
    </div>
  )
}

const versionSchema = z.object({ comment: z.string().trim().min(3, 'Décrivez la modification (3 caractères minimum).').max(255, '255 caractères maximum.') })
type VersionForm = z.infer<typeof versionSchema>

function NewVersionDialog({ doc, onClose }: { doc: DocumentDetail; onClose: () => void }) {
  const qc = useQueryClient()
  const config = useQuery(uploadConfigQuery)
  const [file, setFile] = useState<File | null>(null)
  const [progress, setProgress] = useState<number | null>(null)
  const [error, setGlobalError] = useState<string | null>(null)
  const { register, handleSubmit, setError, formState } = useForm<VersionForm>({ resolver: zodResolver(versionSchema), defaultValues: { comment: '' } })
  const commentError = formState.errors.comment?.message

  async function send(v: VersionForm) {
    if (!file || !config.data) return
    setGlobalError(null)
    setProgress(0)
    try {
      const r = await uploadFile<{ data: DocumentDetail }>(`/documents/${doc.id}/versions`, file, v, { chunkSize: config.data.chunk_size, onProgress: setProgress }).promise
      qc.setQueryData(['documents', doc.id], r.data)
      toast(`Version ${r.data.versions.length} déposée, en cours d’analyse.`)
      onClose()
    } catch (e) {
      if (!applyApiErrors(e, setError)) setGlobalError(isApiError(e) && e.fieldErrors.file ? e.fieldErrors.file[0]! : errorMessage(e))
      setProgress(null)
    }
  }

  return (
    <Dialog open onOpenChange={(o) => !o && progress === null && onClose()}>
      <DialogContent title="Nouvelle version" description={`${doc.reference} · version actuelle v${doc.version}`} className="max-w-lg">
        <form noValidate className="space-y-4" onSubmit={handleSubmit(send)}>
          {file ? (
            <div className="flex items-center justify-between rounded-md border border-line px-3 py-2 text-sm">
              <span className="truncate">
                {file.name} · {formatBytes(file.size)}
              </span>
              {progress === null && (
                <Button variant="link" size="sm" onClick={() => setFile(null)}>
                  Changer
                </Button>
              )}
            </div>
          ) : (
            config.data && <FileDropzone multiple={false} allowedExtensions={config.data.allowed_extensions} maxSize={config.data.max_size} onFiles={(acc, rej) => (acc[0] ? setFile(acc[0]) : rej[0] && setGlobalError(`${rej[0].name} : ${rej[0].reason}`))} />
          )}
          <div>
            <Label htmlFor="nv-comment">Nature de la modification</Label>
            <Input id="nv-comment" className="mt-1 h-11" aria-invalid={!!commentError} aria-describedby="nv-comment-err" {...register('comment')} />
            <FieldError id="nv-comment-err" message={commentError} />
          </div>
          {progress !== null && (
            <div className="h-1.5 rounded-full bg-paper-hover" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={progress} aria-label="Envoi">
              <div className="h-full rounded-full bg-brand" style={{ width: `${progress}%` }} />
            </div>
          )}
          {error && (
            <p role="alert" className="text-sm text-danger">
              {error}
            </p>
          )}
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose} disabled={progress !== null}>
              Annuler
            </Button>
            <Button type="submit" disabled={!file || progress !== null}>
              Déposer la version
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
