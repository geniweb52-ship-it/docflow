import { useQuery } from '@tanstack/react-query'
import { Info } from 'lucide-react'
import { EmptyState, ErrorState, Loading } from '@/components/QueryState'
import { OcrStatusBadge } from '@/components/StatusBadge'
import { Card } from '@/components/ui/card'
import { api } from '@/lib/api/client'
import type { DocumentDetail, OcrStatus } from '@/lib/api/types'
import { formatDateTime } from '@/lib/format'

interface OcrText {
  status: OcrStatus
  text: string | null
  language: string | null
  engine: string | null
  processed_at: string | null
  error: string | null
}

/**
 * Texte reconnu de la version courante (DIG-007). Son caractère indicatif est signalé : l'image d'origine fait foi.
 * Chargé à la demande (le texte peut faire des dizaines de pages) ; la lecture d'un document confidentiel est journalisée.
 */
export function OcrTextPanel({ doc }: { doc: DocumentDetail }) {
  const f = doc.current_file
  const query = useQuery({
    queryKey: ['documents', doc.id, 'ocr-text', f.id, f.ocr_status],
    queryFn: ({ signal }) => api.get<{ data: OcrText }>(`/documents/${doc.id}/ocr-text`, undefined, signal).then((r) => r.data),
    enabled: f.ocr_status === 'termine',
  })

  if (f.ocr_status !== 'termine') {
    return (
      <Card className="space-y-2 px-5 py-6 text-sm text-ink-2">
        <div className="flex items-center gap-2">
          Statut : <OcrStatusBadge status={f.ocr_status} />
        </div>
        <p>
          {f.ocr_status === 'echec'
            ? 'La reconnaissance du texte a échoué. Le document reste consultable ; l’administrateur peut relancer l’OCR.'
            : 'La reconnaissance du texte se fait en arrière-plan après le contrôle antivirus. Cette page se met à jour seule.'}
        </p>
      </Card>
    )
  }
  if (query.isPending) return <Loading />
  if (query.isError) return <ErrorState error={query.error} onRetry={() => void query.refetch()} />
  const o = query.data

  return (
    <Card>
      <div className="flex items-start gap-2 border-b border-line-soft px-5 py-3 text-[13px] text-ink-2" role="note">
        <Info className="mt-0.5 size-4 shrink-0 text-brand" aria-hidden />
        <p>
          Texte extrait automatiquement, <strong>à titre indicatif</strong> : il peut contenir des erreurs de lecture. Le fichier d’origine fait foi.
          {o.engine && (
            <span className="text-ink-3">
              {' '}
              · {o.engine}
              {o.language ? ` · langues ${o.language}` : ''}
              {o.processed_at ? ` · ${formatDateTime(o.processed_at)}` : ''}
            </span>
          )}
        </p>
      </div>
      {o.text ? (
        <pre className="max-h-[60vh] overflow-auto px-5 py-4 font-sans text-[13px] leading-relaxed whitespace-pre-wrap text-ink">{o.text}</pre>
      ) : (
        <EmptyState>Aucun texte reconnu dans ce fichier (page blanche ou image sans texte).</EmptyState>
      )}
    </Card>
  )
}
