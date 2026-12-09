/**
 * Palette catégorielle des graphiques (ordre fixe, jamais recyclé ; validée daltonisme sur fond blanc).
 * Une catégorie au-delà de la 6ᵉ est regroupée dans « Autres » (gris neutre).
 * Plusieurs teintes sont sous 3:1 de contraste : chaque graphique les accompagne d'une légende texte
 * et d'une vue tableau ou d'une infobulle — la couleur n'est jamais le seul canal.
 */
export const SERIES_COLORS = ['#257de0', '#f47230', '#00b894', '#f2a600', '#ee7fac', '#008a17'] as const

export const OTHER_COLOR = '#a3a6ac'

/** Couleur d'axe, de grille et de texte secondaire (jetons ink/line de l'application). */
export const AXIS = { text: '#556070', grid: '#edf1f6', line: '#e2e8f0', surface: '#ffffff', hover: '#edf1f7', label: '#334155' } as const

/** Garde les `max - 1` premières catégories et regroupe le reste dans « Autres ». */
export function foldOthers<T extends { label: string; count: number }>(rows: T[], max = SERIES_COLORS.length): { key: string; label: string; count: number }[] {
  const sorted = [...rows].filter((r) => r.count > 0).sort((a, b) => b.count - a.count)
  if (sorted.length <= max) return sorted.map((r) => ({ key: r.label, label: r.label, count: r.count }))
  const head = sorted.slice(0, max - 1).map((r) => ({ key: r.label, label: r.label, count: r.count }))
  const rest = sorted.slice(max - 1).reduce((a, r) => a + r.count, 0)
  return [...head, { key: '__autres', label: 'Autres', count: rest }]
}
