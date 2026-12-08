import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Link2, Plus, Unlink } from 'lucide-react'
import { useDeferredValue, useState } from 'react'
import { useForm, useWatch } from 'react-hook-form'
import { Link } from 'react-router'
import { z } from 'zod'
import { ConfirmDialog } from '@/components/ConfirmDialog'
import { EmptyState } from '@/components/QueryState'
import { DocumentStatusBadge } from '@/components/StatusBadge'
import { toast } from '@/components/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Input, Label, Select } from '@/components/ui/input'
import { useCan } from '@/features/auth/api'
import { api } from '@/lib/api/client'
import { errorMessage } from '@/lib/api/errors'
import type { DocumentDetail, DocumentRelation, DocumentRelationType, DocumentSummary, ListResponse } from '@/lib/api/types'
import { applyApiErrors, msg } from '@/lib/forms'

/** Libellés vus depuis le document courant (il est la source de la relation créée). */
const RELATION_TYPES: Record<DocumentRelationType, string> = {
  annexe: 'est une annexe de',
  piece_justificative: 'est une pièce justificative de',
  avenant: 'est un avenant à',
  reponse: 'est une réponse à',
  remplace: 'remplace',
  voir_aussi: 'est à rapprocher de',
}

const relationSchema = z.object({
  type: z.enum(Object.keys(RELATION_TYPES) as [DocumentRelationType, ...DocumentRelationType[]], msg('validation.required')),
  target_reference: z.string().trim().min(1, msg('validation.required')),
})
type RelationForm = z.infer<typeof relationSchema>

/**
 * Relations entre documents (GED-004) : liste dans les deux sens, ajout par référence (avec suggestions
 * limitées au périmètre) et retrait confirmé. Les fichiers ne sont pas dupliqués.
 */
export function RelationsPanel({ doc }: { doc: DocumentDetail }) {
  const qc = useQueryClient()
  // Un document ouvert grâce à un partage (GED-005) est en consultation seule
  const canEdit = useCan('document.create') && doc.access === 'perimetre'
  const [adding, setAdding] = useState(false)
  const [removing, setRemoving] = useState<DocumentRelation | null>(null)
  const remove = useMutation({
    mutationFn: (r: DocumentRelation) => api.delete<{ data: DocumentDetail }>(`/documents/${doc.id}/relations/${r.id}`),
    onSuccess: (res, r) => {
      qc.setQueryData(['documents', doc.id], res.data)
      void qc.invalidateQueries({ queryKey: ['documents', r.document_id] })
      toast(`Relation avec ${r.reference} retirée.`)
      setRemoving(null)
    },
    onError: (e) => toast(errorMessage(e), 'error'),
  })

  return (
    <Card>
      {canEdit && (
        <div className="flex justify-end px-5 py-3">
          <Button size="sm" onClick={() => setAdding(true)}>
            <Plus /> Ajouter une relation
          </Button>
        </div>
      )}
      {doc.relations.length === 0 ? (
        <EmptyState>Aucune relation déclarée.</EmptyState>
      ) : (
        <ul className="divide-y divide-line border-t border-line">
          {doc.relations.map((r) => (
            <li key={r.id} className="flex flex-wrap items-center gap-3 px-5 py-3">
              <Badge>{r.relation_type}</Badge>
              <Link to={`/documents/${r.document_id}`} className="ref text-brand hover:underline">
                {r.reference}
              </Link>
              <span className="min-w-0 flex-1 truncate">{r.title}</span>
              <DocumentStatusBadge status={r.status} />
              {canEdit && (
                <Button variant="ghost" size="sm" aria-label={`Retirer la relation avec ${r.reference}`} onClick={() => setRemoving(r)}>
                  <Unlink />
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
      <p className="px-5 py-3 text-xs text-ink-3">Seuls les documents de votre périmètre sont affichés. Une relation ne copie aucun fichier.</p>
      {adding && <AddRelationDialog doc={doc} onClose={() => setAdding(false)} />}
      <ConfirmDialog
        open={removing !== null}
        onOpenChange={(o) => !o && setRemoving(null)}
        title={`Retirer la relation avec ${removing?.reference ?? ''} ?`}
        description="Les deux documents sont conservés ; seul le lien est retiré. L’opération est journalisée."
        confirmLabel="Retirer"
        danger
        pending={remove.isPending}
        onConfirm={() => removing && remove.mutate(removing)}
      />
    </Card>
  )
}

function AddRelationDialog({ doc, onClose }: { doc: DocumentDetail; onClose: () => void }) {
  const qc = useQueryClient()
  const form = useForm<RelationForm>({ resolver: zodResolver(relationSchema), defaultValues: { type: 'annexe', target_reference: '' } })
  const e = form.formState.errors
  const typed = useWatch({ control: form.control, name: 'target_reference' })
  const term = useDeferredValue((typed ?? '').trim())
  const suggestions = useQuery({
    queryKey: ['documents', 'list', 'relation-search', term],
    queryFn: ({ signal }) => api.get<ListResponse<DocumentSummary>>('/documents', { q: term, per_page: 6 }, signal).then((r) => r.data.filter((s) => s.id !== doc.id)),
    enabled: term.length >= 2,
    staleTime: 30_000,
  })
  const add = useMutation({
    mutationFn: (v: RelationForm) => api.post<{ data: DocumentDetail }>(`/documents/${doc.id}/relations`, v),
    onSuccess: (res, v) => {
      qc.setQueryData(['documents', doc.id], res.data)
      void qc.invalidateQueries({ queryKey: ['documents'] })
      toast(`Relation avec ${v.target_reference.toUpperCase()} ajoutée.`)
      onClose()
    },
    onError: (err) => {
      if (!applyApiErrors(err, form.setError)) toast(errorMessage(err), 'error')
    },
  })
  const exact = suggestions.data?.some((s) => s.reference === term.toUpperCase())
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title="Ajouter une relation" className="max-w-lg">
        <form noValidate onSubmit={form.handleSubmit((v) => add.mutate(v))} className="space-y-4">
          <div>
            <Label htmlFor="rel-type">
              {doc.reference} {'…'}
            </Label>
            <Select id="rel-type" className="mt-1 w-full" aria-invalid={!!e.type} aria-describedby="rel-type-err" {...form.register('type')}>
              {Object.entries(RELATION_TYPES).map(([value, label]) => (
                <option key={value} value={value}>
                  {label}
                </option>
              ))}
            </Select>
            <FieldError id="rel-type-err" message={e.type?.message} />
          </div>
          <div>
            <Label htmlFor="rel-target">Document lié (référence ou intitulé)</Label>
            <Input id="rel-target" className="ref mt-1 h-11" autoComplete="off" placeholder="DCS-CTR-2026-000097" aria-invalid={!!e.target_reference} aria-describedby="rel-target-err" {...form.register('target_reference')} />
            <FieldError id="rel-target-err" message={e.target_reference?.message} />
            {term.length >= 2 && !exact && suggestions.data && (
              <ul aria-label="Documents correspondants" className="mt-2 divide-y divide-line rounded border border-line">
                {suggestions.data.length === 0 && <li className="px-3 py-2 text-sm text-ink-3">Aucun document correspondant dans votre périmètre.</li>}
                {suggestions.data.map((s) => (
                  <li key={s.id}>
                    <button
                      type="button"
                      className="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-paper-hover"
                      onClick={() => form.setValue('target_reference', s.reference, { shouldValidate: true })}
                    >
                      <Link2 className="size-4 shrink-0 text-ink-3" />
                      <span className="ref">{s.reference}</span>
                      <span className="min-w-0 flex-1 truncate text-ink-2">{s.title}</span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
          </div>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose}>
              Annuler
            </Button>
            <Button type="submit" disabled={add.isPending}>
              Ajouter
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
