import { ChevronLeft, ChevronRight, Download, Loader2, ZoomIn, ZoomOut } from 'lucide-react'
import { useEffect, useRef, useState } from 'react'
import type { PDFDocumentProxy } from 'pdfjs-dist'
import { useTranslation } from 'react-i18next'
import { Button } from './ui/button'

/**
 * Aperçu sécurisé (CDC §4.3) : PDF rendu par PDF.js dans un canvas, image affichée nativement.
 * Aucun bouton de téléchargement sans la permission ; le clic droit sur le canvas n'offre pas d'enregistrement.
 */
export function DocumentViewer({
  url,
  mime,
  title,
  onDownload,
}: {
  url: string | undefined
  mime: string
  title: string
  onDownload?: () => void
}) {
  const { t } = useTranslation()
  const isPdf = mime === 'application/pdf'
  return (
    <div className="flex h-full min-h-[28rem] flex-col overflow-hidden rounded-lg border border-line bg-paper-hover">
      {!url ? (
        <div className="flex flex-1 items-center justify-center text-sm text-ink-3">
          <Loader2 className="mr-2 size-4 animate-spin" /> {t('viewer.preparing')}
        </div>
      ) : isPdf ? (
        <PdfView url={url} title={title} onDownload={onDownload} />
      ) : mime.startsWith('image/') ? (
        <>
          <Toolbar onDownload={onDownload} />
          <div className="flex flex-1 items-center justify-center overflow-auto p-4">
            <img src={url} alt={title} className="max-h-full max-w-full border border-line bg-paper-surface" onContextMenu={(e) => !onDownload && e.preventDefault()} />
          </div>
        </>
      ) : (
        <div className="flex flex-1 items-center justify-center p-6 text-center text-sm text-ink-3">{t('viewer.unavailable')}</div>
      )}
    </div>
  )
}

function Toolbar({ children, onDownload }: { children?: React.ReactNode; onDownload?: () => void }) {
  const { t } = useTranslation()
  return (
    <div className="flex items-center gap-1 border-b border-line bg-paper-surface px-2 py-1.5">
      {children}
      <span className="flex-1" />
      {onDownload && (
        <Button variant="ghost" size="sm" onClick={onDownload}>
          <Download /> {t('viewer.download')}
        </Button>
      )}
    </div>
  )
}

function PdfView({ url, title, onDownload }: { url: string; title: string; onDownload?: () => void }) {
  const { t } = useTranslation()
  const canvasRef = useRef<HTMLCanvasElement>(null)
  const [doc, setDoc] = useState<PDFDocumentProxy | null>(null)
  const [page, setPage] = useState(1)
  const areaRef = useRef<HTMLDivElement>(null)
  // null : ajusté à la largeur disponible (jamais plus de 120 %), pour qu'une page tienne sur un téléphone
  const [scale, setScale] = useState<number | null>(null)
  const [fitScale, setFitScale] = useState(1.2)
  const [error, setError] = useState(false)
  const effectiveScale = scale ?? fitScale

  useEffect(() => {
    let cancelled = false
    let task: { destroy: () => Promise<void> } | null = null
    void (async () => {
      try {
        const pdfjs = await import('pdfjs-dist')
        const worker = await import('pdfjs-dist/build/pdf.worker.min.mjs?url')
        pdfjs.GlobalWorkerOptions.workerSrc = worker.default
        const loadingTask = pdfjs.getDocument({ url, withCredentials: true })
        task = loadingTask
        const loaded = await loadingTask.promise
        if (cancelled) return void loadingTask.destroy()
        setDoc(loaded)
        setPage(1)
      } catch {
        if (!cancelled) setError(true)
      }
    })()
    return () => {
      cancelled = true
      void task?.destroy()
    }
  }, [url])

  useEffect(() => {
    if (!doc || !canvasRef.current) return
    let task: { cancel: () => void; promise: Promise<void> } | null = null
    void doc.getPage(page).then((p) => {
      if (scale === null && areaRef.current) {
        const available = areaRef.current.clientWidth - 32 // marge intérieure p-4
        const fit = Math.max(0.3, Math.min(1.2, available / p.getViewport({ scale: 1 }).width))
        if (Math.abs(fit - fitScale) > 0.01) return setFitScale(fit)
      }
      const viewport = p.getViewport({ scale: effectiveScale * (window.devicePixelRatio || 1) })
      const canvas = canvasRef.current!
      canvas.width = viewport.width
      canvas.height = viewport.height
      canvas.style.width = `${viewport.width / (window.devicePixelRatio || 1)}px`
      task = p.render({ canvas, viewport })
      task.promise.catch(() => undefined)
    })
    return () => task?.cancel()
  }, [doc, page, scale, fitScale, effectiveScale])

  if (error) return <div className="flex flex-1 items-center justify-center text-sm text-danger">{t('viewer.pdfError')}</div>

  return (
    <>
      <Toolbar onDownload={onDownload}>
        <Button variant="ghost" size="icon" aria-label={t('viewer.previousPage')} disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>
          <ChevronLeft />
        </Button>
        <span className="text-sm whitespace-nowrap tabular-nums">
          {page} / {doc?.numPages ?? '…'}
        </span>
        <Button variant="ghost" size="icon" aria-label={t('viewer.nextPage')} disabled={!doc || page >= doc.numPages} onClick={() => setPage((p) => p + 1)}>
          <ChevronRight />
        </Button>
        <Button variant="ghost" size="icon" aria-label={t('viewer.zoomOut')} onClick={() => setScale(Math.max(0.3, effectiveScale - 0.2))}>
          <ZoomOut />
        </Button>
        <Button variant="ghost" size="icon" aria-label={t('viewer.zoomIn')} onClick={() => setScale(Math.min(3, effectiveScale + 0.2))}>
          <ZoomIn />
        </Button>
      </Toolbar>
      <div ref={areaRef} className="flex-1 overflow-auto p-4">
        <canvas ref={canvasRef} role="img" aria-label={t('viewer.canvasLabel', { title, page })} className="mx-auto border border-line bg-paper-surface" onContextMenu={(e) => e.preventDefault()} />
      </div>
    </>
  )
}
