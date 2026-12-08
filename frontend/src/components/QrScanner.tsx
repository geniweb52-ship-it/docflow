import { useEffect, useId, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { cn } from '@/lib/utils'

type CameraState = 'starting' | 'running' | 'unavailable'

/**
 * Lecture de QR par la caméra arrière (html5-qrcode, chargé à la demande).
 * Une douchette USB (saisie clavier rapide terminée par Entrée) est aussi reconnue
 * tant que le focus n'est pas dans un champ. La saisie manuelle est gérée par le parent.
 */
export function QrScanner({
  onScan,
  paused = false,
  className,
}: {
  onScan: (code: string) => void
  paused?: boolean
  className?: string
}) {
  const { t } = useTranslation()
  const reactId = useId()
  const elementId = `qr-${reactId.replace(/[^a-zA-Z0-9]/g, '')}`
  const [state, setState] = useState<CameraState>('starting')
  const onScanRef = useRef(onScan)
  const pausedRef = useRef(paused)
  useEffect(() => {
    onScanRef.current = onScan
    pausedRef.current = paused
  })

  // Caméra
  useEffect(() => {
    let cancelled = false
    let scanner: import('html5-qrcode').Html5Qrcode | null = null
    let last = { code: '', at: 0 }

    void (async () => {
      if (!navigator.mediaDevices?.getUserMedia) {
        setState('unavailable')
        return
      }
      try {
        const { Html5Qrcode } = await import('html5-qrcode')
        if (cancelled) return
        scanner = new Html5Qrcode(elementId, { verbose: false })
        await scanner.start(
          { facingMode: 'environment' },
          { fps: 10, qrbox: (w, h) => ({ width: Math.min(w, h) * 0.6, height: Math.min(w, h) * 0.6 }) },
          (text) => {
            const now = Date.now()
            if (pausedRef.current || (text === last.code && now - last.at < 2500)) return
            last = { code: text, at: now }
            onScanRef.current(text.trim())
          },
          undefined,
        )
        if (cancelled) await scanner.stop()
        else setState('running')
      } catch {
        if (!cancelled) setState('unavailable')
      }
    })()

    return () => {
      cancelled = true
      if (scanner?.isScanning) void scanner.stop().catch(() => undefined)
    }
  }, [elementId])

  // Douchette USB
  useEffect(() => {
    let buffer = ''
    let lastKey = 0
    function onKey(e: KeyboardEvent) {
      const target = e.target as HTMLElement | null
      if (target && /^(INPUT|TEXTAREA|SELECT)$/.test(target.tagName)) return
      const now = Date.now()
      if (now - lastKey > 60) buffer = ''
      lastKey = now
      if (e.key === 'Enter') {
        if (buffer.length >= 4 && !pausedRef.current) onScanRef.current(buffer.trim())
        buffer = ''
      } else if (e.key.length === 1) {
        buffer += e.key
      }
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  }, [])

  return (
    <div className={cn('relative overflow-hidden bg-ink', className)}>
      <div id={elementId} className="absolute inset-0 [&_video]:h-full! [&_video]:w-full! [&_video]:object-cover" />
      {/* Cadre de visée */}
      <div aria-hidden className="pointer-events-none absolute inset-0 flex items-center justify-center">
        <div className="relative aspect-square w-3/5 max-w-72">
          <span className="absolute top-0 left-0 size-10 rounded-tl-lg border-t-3 border-l-3 border-white" />
          <span className="absolute top-0 right-0 size-10 rounded-tr-lg border-t-3 border-r-3 border-white" />
          <span className="absolute bottom-0 left-0 size-10 rounded-bl-lg border-b-3 border-l-3 border-white" />
          <span className="absolute right-0 bottom-0 size-10 rounded-br-lg border-r-3 border-b-3 border-white" />
          {!paused && <span className="absolute inset-x-[5%] top-1/2 h-0.5 animate-pulse bg-brand-scan" />}
        </div>
      </div>
      {state === 'unavailable' && (
        <p className="absolute inset-x-6 top-6 rounded-md bg-white/10 p-3 text-center text-sm text-white/85">
          {t('scanner.cameraUnavailable')}
        </p>
      )}
    </div>
  )
}
