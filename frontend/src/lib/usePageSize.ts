import { useState } from 'react'

/** Écran de téléphone (sous le point de rupture `sm` de Tailwind). */
const PHONE_QUERY = '(max-width: 639px)'

/**
 * Taille de page d'une liste : plus courte sur téléphone, où chaque ligne devient une carte haute.
 * Fixée au montage pour ne pas renvoyer l'utilisateur en page 1 à chaque rotation d'écran.
 */
export function usePageSize(desktop: number, phone = 10): number {
  const [size] = useState(() => (typeof window !== 'undefined' && window.matchMedia?.(PHONE_QUERY).matches ? Math.min(phone, desktop) : desktop))
  return size
}
