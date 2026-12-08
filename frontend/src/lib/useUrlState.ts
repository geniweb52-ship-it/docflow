import { useCallback, useMemo } from 'react'
import { useSearchParams } from 'react-router'

/**
 * Filtres synchronisés avec l'URL (CDC §4.3 FilterBar) : une liste filtrée est partageable.
 * Les valeurs vides sont retirées ; tout changement de filtre remet la page à 1.
 */
export function useUrlState<K extends string>(keys: readonly K[], defaults: Partial<Record<K, string>> = {}) {
  const [sp, setSp] = useSearchParams()

  const values = useMemo(() => {
    const out = {} as Record<K, string>
    for (const k of keys) out[k] = sp.get(k) ?? defaults[k] ?? ''
    return out
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [sp])

  const page = Math.max(1, Number(sp.get('page')) || 1)

  const set = useCallback(
    (patch: Partial<Record<K | 'page', string | number | null>>) => {
      setSp(
        (prev) => {
          const next = new URLSearchParams(prev)
          for (const [k, v] of Object.entries(patch)) {
            if (v === null || v === '' || v === undefined || v === defaults[k as K]) next.delete(k)
            else next.set(k, String(v))
          }
          if (!('page' in patch)) next.delete('page')
          return next
        },
        { replace: true },
      )
    },
    // eslint-disable-next-line react-hooks/exhaustive-deps
    [setSp],
  )

  return { values, page, set }
}
