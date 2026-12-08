import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { ErrorState, Loading } from '@/components/QueryState'
import { toast } from '@/components/toast'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { FieldError, Label, Textarea } from '@/components/ui/input'
import { api } from '@/lib/api/client'
import { errorMessage, isApiError } from '@/lib/api/errors'
import type { DocumentComment, DocumentDetail } from '@/lib/api/types'
import { formatDateTime } from '@/lib/format'

/** Commentaires du document (§4.5) : non modifiables, retirables par leur auteur ; le propriétaire est prévenu. */
export function CommentsPanel({ doc }: { doc: DocumentDetail }) {
  const qc = useQueryClient()
  const key = ['documents', doc.id, 'comments']
  const [body, setBody] = useState('')
  const [error, setError] = useState<string | undefined>()
  const comments = useQuery({
    queryKey: key,
    queryFn: ({ signal }) => api.get<{ data: DocumentComment[] }>(`/documents/${doc.id}/comments`, undefined, signal).then((r) => r.data),
  })
  const add = useMutation({
    mutationFn: (text: string) => api.post<{ data: DocumentComment }>(`/documents/${doc.id}/comments`, { body: text }),
    onSuccess: () => {
      setBody('')
      setError(undefined)
      void qc.invalidateQueries({ queryKey: key })
    },
    onError: (e) => {
      if (isApiError(e) && e.problem.errors?.body) setError(e.problem.errors.body[0])
      else toast(errorMessage(e), 'error')
    },
  })
  const remove = useMutation({
    mutationFn: (id: string) => api.delete(`/comments/${id}`),
    onSuccess: () => void qc.invalidateQueries({ queryKey: key }),
    onError: (e) => toast(errorMessage(e), 'error'),
  })

  return (
    <Card>
      {comments.isPending ? (
        <Loading />
      ) : comments.isError ? (
        <ErrorState error={comments.error} onRetry={() => void comments.refetch()} />
      ) : comments.data.length === 0 ? (
        <p className="px-5 py-4 text-sm text-ink-3">Aucun commentaire pour l’instant.</p>
      ) : (
        <ul className="divide-y divide-line">
          {comments.data.map((c) => (
            <li key={c.id} className="px-5 py-3">
              <div className="flex items-center gap-2 text-xs text-ink-3">
                <span className="font-medium text-ink-2">{c.author}</span> · {formatDateTime(c.created_at)}
                {c.can_delete && (
                  <Button variant="link" size="sm" className="ml-auto" disabled={remove.isPending} onClick={() => remove.mutate(c.id)}>
                    Retirer
                  </Button>
                )}
              </div>
              {c.deleted ? <p className="mt-1 text-sm text-ink-3 italic">Commentaire retiré par son auteur.</p> : <p className="mt-1 text-sm whitespace-pre-line">{c.body}</p>}
            </li>
          ))}
        </ul>
      )}
      <form
        className="space-y-2 border-t border-line px-5 py-4"
        onSubmit={(e) => {
          e.preventDefault()
          if (body.trim().length < 2) setError('Écrivez un commentaire (2 à 2 000 caractères).')
          else add.mutate(body.trim())
        }}
      >
        <Label htmlFor="comment-body">Ajouter un commentaire</Label>
        <Textarea
          id="comment-body"
          maxLength={2000}
          value={body}
          onChange={(e) => setBody(e.target.value)}
          aria-invalid={!!error}
          aria-describedby="comment-body-err"
          placeholder="Visible par toutes les personnes qui peuvent consulter ce document."
        />
        <FieldError id="comment-body-err" message={error} />
        <div className="flex justify-end">
          <Button type="submit" size="sm" disabled={add.isPending}>
            Publier
          </Button>
        </div>
      </form>
    </Card>
  )
}
