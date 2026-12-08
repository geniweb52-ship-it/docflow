import { useIsFetching, useIsMutating } from '@tanstack/react-query'
import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'

/** Délai avant d'afficher la barre : les chargements rapides ne font pas clignoter l'écran. */
const SHOW_AFTER_MS = 300
/** Au-delà, un message rassure l'utilisateur : la page n'est pas figée. */
const SLOW_AFTER_MS = 5000

/**
 * Indicateur global de chargement : fine barre animée en haut de l'écran pendant tout échange avec le serveur,
 * puis message « Chargement plus long que d'habitude… » si l'attente se prolonge.
 */
export function LoadingBar() {
  const busy = useIsFetching() + useIsMutating() > 0
  // Démonté dès la fin du chargement : ses minuteries repartent de zéro au chargement suivant
  return busy ? <BusyIndicator /> : null
}

function BusyIndicator() {
  const { t } = useTranslation()
  const [phase, setPhase] = useState<'pending' | 'visible' | 'slow'>('pending')

  useEffect(() => {
    const show = setTimeout(() => setPhase('visible'), SHOW_AFTER_MS)
    const slow = setTimeout(() => setPhase('slow'), SLOW_AFTER_MS)
    return () => {
      clearTimeout(show)
      clearTimeout(slow)
    }
  }, [])

  if (phase === 'pending') return null
  return (
    <>
      <div role="progressbar" aria-label={t('common.loading')} className="pointer-events-none fixed inset-x-0 top-0 z-[60] h-[3px] overflow-hidden bg-brand/15">
        <div className="h-full w-2/5 bg-brand motion-safe:animate-[loading-slide_1.1s_ease-in-out_infinite]" />
      </div>
      {phase === 'slow' && (
        <p aria-live="polite" className="fixed bottom-4 left-1/2 z-[60] -translate-x-1/2 rounded-md bg-ink px-3 py-2 text-sm text-white shadow-overlay">
          {t('common.loadingSlow')}
        </p>
      )}
    </>
  )
}
