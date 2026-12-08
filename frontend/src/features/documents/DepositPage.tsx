import { zodResolver } from '@hookform/resolvers/zod'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, FileText, Loader2, X, XCircle } from 'lucide-react'
import { useMemo, useRef, useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { Link, useNavigate } from 'react-router'
import { z } from 'zod'
import { FileDropzone, type RejectedFile } from '@/components/FileDropzone'
import { PageHeader } from '@/components/PageHeader'
import { ErrorState, Loading } from '@/components/QueryState'
import { toast } from '@/components/toast'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { FieldError, Input, Label, Select } from '@/components/ui/input'
import { useMe } from '@/features/auth/api'
import { resolveScan } from '@/features/archives/api'
import { documentTypesQuery, servicesQuery, uploadConfigQuery } from '@/features/common/referentials'
import { errorMessage, isApiError } from '@/lib/api/errors'
import { api } from '@/lib/api/client'
import { uploadFile } from '@/lib/api/files'
import type { DocumentSummary, ImportBatchDetail, ScanResolution } from '@/lib/api/types'
import { formatBytes } from '@/lib/format'
import { cn } from '@/lib/utils'
import { handOffFiles } from './importBatches'
import { splitKeywords } from './keywords'

interface Item {
  key: string
  file: File
  title: string
  state: 'pret' | 'envoi' | 'depose' | 'erreur'
  progress: number
  result?: DocumentSummary & { duplicate_of?: string | null }
  error?: string
  abort?: () => void
}

const commonSchema = z.object({
  document_type_id: z.string().min(1, 'Type documentaire obligatoire.'),
  service_id: z.string().min(1, 'Service obligatoire.'),
  confidentiality: z.enum(['public', 'interne', 'confidentiel', 'secret']),
  date: z.string().min(1, 'Date du document obligatoire.'),
  metadata: z.record(z.string(), z.string()),
  /** Mots-clés séparés par des virgules (GED-001). */
  keywords: z.string().max(600, 'Trop de mots-clés.').optional(),
})
type Common = z.infer<typeof commonSchema>

const titleFromName = (name: string) =>
  name
    .replace(/\.[^.]+$/, '')
    .replace(/[_-]+/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()

/** Dépôt unitaire et par lot (DIG-001) : le fichier part en quarantaine jusqu'au verdict antivirus. */
export default function DepositPage() {
  const qc = useQueryClient()
  const { data: me } = useMe()
  const types = useQuery(documentTypesQuery)
  const services = useQuery(servicesQuery)
  const config = useQuery(uploadConfigQuery)
  const [items, setItems] = useState<Item[]>([])
  const [rejected, setRejected] = useState<RejectedFile[]>([])
  const [folder, setFolder] = useState<ScanResolution | null>(null)
  const [folderCode, setFolderCode] = useState('')
  const [folderError, setFolderError] = useState<string | null>(null)
  const [running, setRunning] = useState(false)
  const [asBatch, setAsBatch] = useState(false)
  const [batchLabel, setBatchLabel] = useState('')
  const [batchError, setBatchError] = useState<string | null>(null)
  const navigate = useNavigate()
  const seq = useRef(0)

  const form = useForm<Common>({
    resolver: zodResolver(commonSchema),
    defaultValues: { confidentiality: 'interne', service_id: me?.scopes[0]?.service_id ?? '', date: new Date().toISOString().slice(0, 10), metadata: {} },
  })
  const { register, handleSubmit, setError, formState } = form
  const e = formState.errors
  const typeId = useWatch({ control: form.control, name: 'document_type_id' })
  const type = useMemo(() => types.data?.find((t) => t.id === typeId), [types.data, typeId])
  const inScopeServices = services.data?.filter((s) => s.active && me?.scopes.some((sc) => sc.service_id === s.id))

  const patch = (key: string, p: Partial<Item>) => setItems((list) => list.map((i) => (i.key === key ? { ...i, ...p } : i)))

  async function attachFolder() {
    setFolderError(null)
    try {
      const r = await resolveScan(folderCode.trim().toUpperCase())
      if (r.type !== 'folder') throw new Error('Ce code ne correspond pas à un dossier.')
      setFolder(r)
    } catch (err) {
      setFolderError(err instanceof Error && !isApiError(err) ? err.message : 'Dossier introuvable ou hors de votre périmètre.')
    }
  }

  /** Import par lot (DIG-008) : le lot est créé avec la liste des fichiers, puis sa page se charge de l'envoi. */
  async function createBatch(common: Common, todo: Item[]) {
    setRunning(true)
    try {
      const r = await api.post<{ data: ImportBatchDetail }>('/import-batches', {
        label: batchLabel.trim(),
        document_type_id: common.document_type_id,
        service_id: common.service_id,
        confidentiality: common.confidentiality,
        date: common.date,
        metadata: common.metadata,
        folder_id: folder?.id ?? null,
        files: todo.map((i) => ({ name: i.file.name, size: i.file.size, title: i.title.trim() })),
      })
      handOffFiles(r.data.id, todo.map((i) => i.file))
      navigate(`/documents/lots/${r.data.id}`)
    } catch (err) {
      if (isApiError(err)) {
        for (const [k, msgs] of Object.entries(err.fieldErrors)) {
          const file = /^files\.(\d+)\./.exec(k)
          if (file) patchError(todo[Number(file[1])], msgs[0])
          else if (k === 'label') setBatchError(msgs[0] ?? null)
          else setError(k as keyof Common, { type: 'server', message: msgs[0] })
        }
      }
      if (!isApiError(err) || !Object.keys(err.fieldErrors).length) toast(errorMessage(err), 'error')
      setRunning(false)
    }
  }
  const patchError = (item: Item | undefined, error?: string) => item && patch(item.key, { state: 'erreur', error })

  const submit = handleSubmit(async (common) => {
    // Champs obligatoires propres au type documentaire (GEN-005)
    let ok = true
    for (const f of type?.required_fields ?? []) {
      if (!common.metadata[f.key]?.trim()) {
        setError(`metadata.${f.key}`, { message: `${f.label} : champ obligatoire.` })
        ok = false
      }
    }
    const todo = items.filter((i) => i.state === 'pret' || i.state === 'erreur')
    const batchMode = asBatch && items.length > 1
    if (batchMode) {
      setBatchError(batchLabel.trim().length < 3 ? 'Libellé du lot obligatoire (3 caractères minimum).' : null)
      if (batchLabel.trim().length < 3) ok = false
    }
    if (!ok || !todo.length || !config.data) return
    if (batchMode) return createBatch(common, todo)
    setRunning(true)
    let done = 0
    // Deux envois en parallèle au plus
    const queue = [...todo]
    const worker = async () => {
      for (let item = queue.shift(); item; item = queue.shift()) {
        const fields: Record<string, string> = {
          title: item.title,
          document_type_id: common.document_type_id,
          service_id: common.service_id,
          confidentiality: common.confidentiality,
          date: common.date,
          ...(folder ? { folder_id: folder.id } : {}),
        }
        for (const [k, v] of Object.entries(common.metadata)) fields[`metadata[${k}]`] = v
        splitKeywords(common.keywords).forEach((k, n) => (fields[`keywords[${n}]`] = k))
        const key = item.key
        const handle = uploadFile<{ data: Item['result'] }>('/documents', item.file, fields, { chunkSize: config.data.chunk_size, onProgress: (p) => patch(key, { progress: p }) })
        patch(key, { state: 'envoi', progress: 0, error: undefined, abort: handle.abort })
        try {
          const r = await handle.promise
          patch(key, { state: 'depose', progress: 100, result: r.data, abort: undefined })
          done++
        } catch (err) {
          const fe = isApiError(err) ? Object.values(err.fieldErrors)[0]?.[0] : undefined
          patch(key, { state: 'erreur', error: err instanceof DOMException ? 'Envoi annulé.' : (fe ?? errorMessage(err)), abort: undefined })
        }
      }
    }
    await Promise.all([worker(), worker()])
    setRunning(false)
    void qc.invalidateQueries({ queryKey: ['documents'] })
    if (done) toast(`${done} document(s) déposé(s). Analyse antivirus en cours, puis OCR.`)
  })

  if (types.isPending || services.isPending || config.isPending) return <Loading />
  if (types.isError || config.isError) return <ErrorState error={types.error ?? config.error} />

  const pending = items.filter((i) => i.state === 'pret' || i.state === 'erreur').length

  return (
    <div className="mx-auto max-w-5xl">
      <PageHeader title="Dépôt de documents" subtitle="Les fichiers sont analysés par l’antivirus avant toute consultation ; l’original n’est jamais modifié." />
      <form onSubmit={submit} noValidate className="space-y-6">
        <Card aria-labelledby="dep-meta">
          <CardHeader titleId="dep-meta" title="1. Description commune au lot" />
          <div className="grid gap-4 px-5 pb-5 sm:grid-cols-2">
            <div>
              <Label htmlFor="d-type">Type documentaire</Label>
              <Select id="d-type" className="mt-1 w-full" aria-invalid={!!e.document_type_id} {...register('document_type_id')}>
                <option value="">Choisir…</option>
                {types.data.filter((t) => t.active).map((t) => (
                  <option key={t.id} value={t.id}>
                    {t.label}
                  </option>
                ))}
              </Select>
              <FieldError id="d-type-err" message={e.document_type_id?.message} />
            </div>
            <div>
              <Label htmlFor="d-service">Service producteur</Label>
              <Select id="d-service" className="mt-1 w-full" aria-invalid={!!e.service_id} {...register('service_id')}>
                <option value="">Choisir…</option>
                {inScopeServices?.map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.name}
                  </option>
                ))}
              </Select>
              <FieldError id="d-service-err" message={e.service_id?.message} />
            </div>
            <div>
              <Label htmlFor="d-conf">Confidentialité</Label>
              <Select id="d-conf" className="mt-1 w-full" {...register('confidentiality')}>
                <option value="public">Public</option>
                <option value="interne">Interne</option>
                <option value="confidentiel">Confidentiel</option>
                <option value="secret">Secret</option>
              </Select>
            </div>
            <div>
              <Label htmlFor="d-date">Date du document</Label>
              <Input id="d-date" type="date" className="mt-1 h-11" aria-invalid={!!e.date} {...register('date')} />
              <FieldError id="d-date-err" message={e.date?.message} />
            </div>
            {type?.required_fields.map((f) => (
              <div key={f.key}>
                <Label htmlFor={`d-m-${f.key}`}>{f.label}</Label>
                <Input id={`d-m-${f.key}`} type={f.type} className="mt-1 h-11" aria-invalid={!!e.metadata?.[f.key]} {...register(`metadata.${f.key}`)} />
                <FieldError id={`d-m-${f.key}-err`} message={e.metadata?.[f.key]?.message} />
              </div>
            ))}
            <div className="sm:col-span-2">
              <Label htmlFor="d-keywords">Mots-clés (facultatif, séparés par des virgules)</Label>
              <Input id="d-keywords" className="mt-1 h-11" placeholder="teck, livraison, magasin central" aria-invalid={!!e.keywords} aria-describedby="d-keywords-hint" {...register('keywords')} />
              <p id="d-keywords-hint" className="mt-1 text-xs text-ink-3">Ils aident à retrouver le document. Pour un lot d’import, ajoutez-les ensuite sur chaque fiche.</p>
              <FieldError id="d-keywords-err" message={e.keywords?.message} />
            </div>
            <div className="sm:col-span-2">
              <Label htmlFor="d-folder">Rattacher à un dossier physique (facultatif)</Label>
              {folder ? (
                <div className="mt-1 flex items-center gap-3 rounded-md border border-line bg-paper px-3 py-2 text-sm">
                  <span className="ref font-semibold">{folder.reference}</span>
                  <span className="flex-1 truncate">
                    {folder.label} · {folder.location_label}
                  </span>
                  <button type="button" onClick={() => setFolder(null)} aria-label="Retirer le rattachement" className="text-ink-3 hover:text-ink">
                    <X className="size-4" />
                  </button>
                </div>
              ) : (
                <div className="mt-1 flex gap-2">
                  <Input id="d-folder" className="ref h-11" placeholder="DCS-DOS-2019-000841" value={folderCode} onChange={(ev) => setFolderCode(ev.target.value)} onKeyDown={(ev) => ev.key === 'Enter' && (ev.preventDefault(), void attachFolder())} />
                  <Button variant="outline" className="h-10" onClick={() => void attachFolder()} disabled={!folderCode.trim()}>
                    Rattacher
                  </Button>
                </div>
              )}
              {folderError && <p className="mt-1 text-sm text-danger">{folderError}</p>}
            </div>
          </div>
        </Card>

        <Card aria-labelledby="dep-files">
          <CardHeader titleId="dep-files" title="2. Fichiers" action={items.length > 0 && <span className="text-xs text-ink-3">{items.length} fichier(s)</span>} />
          <div className="space-y-4 px-5 pb-5">
            <FileDropzone
              allowedExtensions={config.data.allowed_extensions}
              maxSize={config.data.max_size}
              disabled={running}
              onFiles={(acc, rej) => {
                setRejected(rej)
                setItems((list) => [...list, ...acc.map((f) => ({ key: `f${++seq.current}`, file: f, title: titleFromName(f.name), state: 'pret' as const, progress: 0 }))])
              }}
            />
            {rejected.length > 0 && (
              <div role="alert" className="rounded-md bg-danger-soft p-3 text-sm text-danger">
                Fichiers refusés avant envoi :
                <ul className="mt-1 list-disc pl-5">
                  {rejected.map((r) => (
                    <li key={r.name}>
                      {r.name} — {r.reason}
                    </li>
                  ))}
                </ul>
              </div>
            )}
            {items.length > 0 && (
              <ul className="divide-y divide-line rounded-md border border-line">
                {items.map((i) => (
                  <li key={i.key} className="flex flex-wrap items-center gap-3 px-3 py-3">
                    <FileText className="size-5 shrink-0 text-ink-3" aria-hidden />
                    <div className="min-w-0 flex-1 basis-64">
                      {i.state === 'pret' || i.state === 'erreur' ? (
                        <Input aria-label={`Intitulé de ${i.file.name}`} value={i.title} onChange={(ev) => patch(i.key, { title: ev.target.value })} className="h-11 text-sm" />
                      ) : (
                        <div className="truncate font-medium">{i.title}</div>
                      )}
                      <div className="mt-1 text-xs text-ink-3">
                        {i.file.name} · {formatBytes(i.file.size)}
                        {config.data && i.file.size > config.data.chunk_size && ' · envoi par morceaux'}
                      </div>
                      {i.state === 'envoi' && (
                        <div className="mt-2 h-1.5 rounded-full bg-paper-hover" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={i.progress} aria-label={`Envoi de ${i.file.name}`}>
                          <div className="h-full rounded-full bg-brand transition-[width]" style={{ width: `${i.progress}%` }} />
                        </div>
                      )}
                      {i.state === 'erreur' && <p className="mt-1 text-sm text-danger">{i.error}</p>}
                      {i.state === 'depose' && i.result?.duplicate_of && <p className="mt-1 text-sm text-warning">Doublon probable de {i.result.duplicate_of}.</p>}
                    </div>
                    <div className="flex items-center gap-2 text-sm">
                      {i.state === 'envoi' && (
                        <>
                          <Loader2 className="size-4 animate-spin text-brand" aria-hidden />
                          <span className="tabular-nums">{i.progress} %</span>
                          <Button variant="ghost" size="sm" onClick={() => i.abort?.()}>
                            Annuler
                          </Button>
                        </>
                      )}
                      {i.state === 'depose' && i.result && (
                        <>
                          <CheckCircle2 className="size-4 text-success" aria-hidden />
                          <Link to={`/documents/${i.result.id}`} className="ref text-brand hover:underline">
                            {i.result.reference}
                          </Link>
                          <span className="text-xs text-ink-3">quarantaine</span>
                        </>
                      )}
                      {i.state === 'erreur' && <XCircle className="size-4 text-danger" aria-label="Échec" />}
                      {(i.state === 'pret' || i.state === 'erreur') && (
                        <Button variant="ghost" size="sm" onClick={() => setItems((l) => l.filter((x) => x.key !== i.key))} aria-label={`Retirer ${i.file.name}`}>
                          <X />
                        </Button>
                      )}
                    </div>
                  </li>
                ))}
              </ul>
            )}
          </div>
        </Card>

        {items.length > 1 && (
          <Card aria-labelledby="dep-batch">
            <CardHeader titleId="dep-batch" title="3. Suivi (facultatif)" />
            <div className="space-y-3 px-5 pb-5">
              <label className="flex items-start gap-2 text-sm">
                <input type="checkbox" className="mt-0.5 size-4 accent-brand" checked={asBatch} disabled={running} onChange={(ev) => setAsBatch(ev.target.checked)} />
                <span>
                  Enregistrer comme lot d’import
                  <span className="block text-xs text-ink-3">Le lot garde la liste des fichiers : en cas d’interruption, il se reprend sans créer de doublon. Un rapport CSV donne le résultat de chaque fichier.</span>
                </span>
              </label>
              {asBatch && (
                <div className="max-w-md">
                  <Label htmlFor="d-batch">Libellé du lot</Label>
                  <Input id="d-batch" className="mt-1 h-11" placeholder="Contrats fournisseurs 2026 — carton 12" value={batchLabel} aria-invalid={!!batchError} aria-describedby="d-batch-err" onChange={(ev) => setBatchLabel(ev.target.value)} />
                  <FieldError id="d-batch-err" message={batchError ?? undefined} />
                </div>
              )}
            </div>
          </Card>
        )}

        <div className="flex flex-wrap items-center justify-end gap-3">
          {items.some((i) => i.state === 'depose') && !running && (
            <Button variant="outline" onClick={() => setItems((l) => l.filter((i) => i.state !== 'depose'))}>
              Vider les fichiers déposés
            </Button>
          )}
          <Button type="submit" size="lg" disabled={running || pending === 0} className={cn(running && 'cursor-wait')}>
            {running ? 'Envoi en cours…' : asBatch && items.length > 1 ? `Créer le lot et importer ${pending} fichiers` : `Déposer ${pending || ''} fichier${pending > 1 ? 's' : ''}`}
          </Button>
        </div>
      </form>
    </div>
  )
}

