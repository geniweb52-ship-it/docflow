import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Share2 } from 'lucide-react'
import { useDeferredValue, useState } from 'react'
import { ConfirmDialog } from '@/components/ConfirmDialog'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { toast } from '@/components/toast'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { FieldError, Input, Label, Select, Textarea } from '@/components/ui/input'
import { api } from '@/lib/api/client'
import { errorMessage, isApiError } from '@/lib/api/errors'
import type { DocumentDetail, DocumentShare, ShareCandidate } from '@/lib/api/types'
import { formatDate, formatDateTime } from '@/lib/format'

const DURATIONS: [number, string][] = [
  [7, '7 jours'],
  [30, '30 jours'],
  [90, '90 jours (maximum)'],
]

/**
 * Partage interne (GED-005) : un collègue nommé reçoit une consultation seule, datée, jamais au-dessus de
 * son niveau de confidentialité. Visible et géré par qui voit le document dans son périmètre et peut déposer.
 */
export function SharesPanel({ doc }: { doc: DocumentDetail }) {
  const qc = useQueryClient()
  const key = ['documents', doc.id, 'shares']
  const [adding, setAdding] = useState(false)
  const [revoking, setRevoking] = useState<DocumentShare | null>(null)
  const shares = useQuery({
    queryKey: key,
    queryFn: ({ signal }) => api.get<{ data: DocumentShare[] }>(`/documents/${doc.id}/shares`, undefined, signal).then((r) => r.data),
  })
  const revoke = useMutation({
    mutationFn: (s: DocumentShare) => api.delete(`/shares/${s.id}`),
    onSuccess: (_r, s) => {
      void qc.invalidateQueries({ queryKey: key })
      toast(`Partage avec ${s.recipient.name} retiré.`)
      setRevoking(null)
    },
    onError: (e) => toast(errorMessage(e), 'error'),
  })
  const shareable = !['quarantaine', 'bloque', 'elimine'].includes(doc.status)

  return (
    <Card>
      <div className="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
        <p className="text-xs text-ink-3">Consultation seule : la personne voit l’aperçu et peut commenter, sans télécharger ni modifier.</p>
        {shareable && (
          <Button size="sm" onClick={() => setAdding(true)}>
            <Share2 /> Partager
          </Button>
        )}
      </div>
      {shares.isPending ? (
        <Loading />
      ) : shares.isError ? (
        <ErrorState error={shares.error} onRetry={() => void shares.refetch()} />
      ) : shares.data.length === 0 ? (
        <EmptyState>Ce document n’est partagé avec personne.</EmptyState>
      ) : (
        <ul className="divide-y divide-line border-t border-line">
          {shares.data.map((s) => (
            <li key={s.id} className="flex flex-wrap items-center gap-3 px-5 py-3">
              <div className="min-w-0 flex-1">
                <div className="text-sm font-medium">
                  {s.recipient.name} <span className="font-normal text-ink-3">· {s.recipient.service}</span>
                </div>
                <div className="text-xs text-ink-3">
                  Par {s.shared_by} le {formatDateTime(s.created_at)} · {s.revoked_at ? `retiré le ${formatDateTime(s.revoked_at)}` : `jusqu’au ${formatDate(s.expires_at)}`}
                </div>
                {s.message && <div className="mt-1 text-sm text-ink-2">« {s.message} »</div>}
              </div>
              <Badge tone={s.active ? 'success' : 'neutral'}>{s.active ? 'En cours' : s.revoked_at ? 'Retiré' : 'Expiré'}</Badge>
              {s.active && (
                <Button variant="outline" size="sm" onClick={() => setRevoking(s)}>
                  Retirer
                </Button>
              )}
            </li>
          ))}
        </ul>
      )}
      {adding && <ShareDialog doc={doc} onClose={() => setAdding(false)} />}
      <ConfirmDialog
        open={revoking !== null}
        onOpenChange={(o) => !o && setRevoking(null)}
        title={`Retirer le partage avec ${revoking?.recipient.name ?? ''} ?`}
        description="La personne ne pourra plus ouvrir ce document. Le retrait est journalisé."
        confirmLabel="Retirer"
        danger
        pending={revoke.isPending}
        onConfirm={() => revoking && revoke.mutate(revoking)}
      />
    </Card>
  )
}

function ShareDialog({ doc, onClose }: { doc: DocumentDetail; onClose: () => void }) {
  const qc = useQueryClient()
  const [search, setSearch] = useState('')
  const [recipient, setRecipient] = useState<ShareCandidate | null>(null)
  const [days, setDays] = useState(30)
  const [message, setMessage] = useState('')
  const [error, setError] = useState<string | undefined>()
  const term = useDeferredValue(search.trim())
  const candidates = useQuery({
    queryKey: ['documents', doc.id, 'share-candidates', term],
    queryFn: ({ signal }) => api.get<{ data: ShareCandidate[] }>(`/documents/${doc.id}/share-candidates`, { q: term }, signal).then((r) => r.data),
    enabled: term.length >= 2 && recipient === null,
    staleTime: 30_000,
  })
  const share = useMutation({
    mutationFn: () => api.post<{ data: DocumentShare }>(`/documents/${doc.id}/shares`, { recipient_id: recipient!.id, days, message: message.trim() || null }),
    onSuccess: () => {
      void qc.invalidateQueries({ queryKey: ['documents', doc.id, 'shares'] })
      toast(`Document partagé avec ${recipient!.name}. La personne est prévenue.`)
      onClose()
    },
    onError: (e) => {
      if (isApiError(e) && e.problem.errors?.recipient_id) setError(e.problem.errors.recipient_id[0])
      else toast(errorMessage(e), 'error')
    },
  })

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title={`Partager ${doc.reference}`} description="Seuls les collègues habilités au niveau de confidentialité du document sont proposés." className="max-w-lg">
        <form
          noValidate
          className="space-y-4"
          onSubmit={(e) => {
            e.preventDefault()
            if (!recipient) setError('Choisissez un collègue.')
            else share.mutate()
          }}
        >
          <div>
            <Label htmlFor="share-search">Collègue</Label>
            {recipient ? (
              <div className="mt-1 flex items-center gap-2 rounded-md border border-line px-3 py-2 text-sm">
                <span className="flex-1">
                  {recipient.name} <span className="text-ink-3">· {recipient.service}</span>
                </span>
                <Button variant="link" size="sm" onClick={() => setRecipient(null)}>
                  Changer
                </Button>
              </div>
            ) : (
              <>
                <Input
                  id="share-search"
                  className="mt-1 h-11"
                  placeholder="Nom ou identifiant (2 lettres minimum)"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  aria-invalid={!!error}
                  aria-describedby="share-search-err"
                  autoComplete="off"
                />
                {candidates.data && (
                  <ul className="mt-1 max-h-56 overflow-auto rounded-md border border-line" aria-label="Collègues proposés">
                    {candidates.data.length === 0 && <li className="px-3 py-2 text-sm text-ink-3">Aucun collègue habilité ne correspond.</li>}
                    {candidates.data.map((c) => (
                      <li key={c.id}>
                        <button
                          type="button"
                          className="flex w-full items-center gap-2 px-3 py-2 text-left text-sm hover:bg-paper-hover"
                          onClick={() => {
                            setRecipient(c)
                            setError(undefined)
                          }}
                        >
                          <span className="flex-1">
                            {c.name} <span className="text-ink-3">· {c.service}</span>
                          </span>
                          {c.in_scope && <span className="text-xs text-ink-3">voit déjà ce document</span>}
                        </button>
                      </li>
                    ))}
                  </ul>
                )}
              </>
            )}
            <FieldError id="share-search-err" message={error} />
          </div>
          <div>
            <Label htmlFor="share-days">Durée</Label>
            <Select id="share-days" className="mt-1 h-11 w-full" value={days} onChange={(e) => setDays(Number(e.target.value))}>
              {DURATIONS.map(([v, l]) => (
                <option key={v} value={v}>
                  {l}
                </option>
              ))}
            </Select>
          </div>
          <div>
            <Label htmlFor="share-message">Message (facultatif)</Label>
            <Textarea id="share-message" className="mt-1" maxLength={500} value={message} onChange={(e) => setMessage(e.target.value)} placeholder="ex. Pour avis avant la réunion de jeudi" />
            <p className="mt-1 text-xs text-ink-3">Visible dans DocFlow seulement ; il n’est pas repris dans la notification.</p>
          </div>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose}>
              Annuler
            </Button>
            <Button type="submit" disabled={share.isPending}>
              Partager
            </Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
