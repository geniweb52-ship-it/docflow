import { describe, expect, it } from 'vitest'
import { STATUS_TONES } from '@/components/StatusBadge'
import { fr } from '@/i18n/fr'
import i18n, { t } from '@/i18n'

describe('i18n', () => {
  it('donne un libellé à chaque statut qui a une couleur, et inversement', () => {
    for (const [domain, tones] of Object.entries(STATUS_TONES)) {
      const labels = fr.status[domain as keyof typeof fr.status]
      expect(Object.keys(labels).sort(), domain).toEqual(Object.keys(tones).sort())
    }
  })

  it('n’a aucun texte vide', () => {
    const walk = (o: object, path: string): string[] =>
      Object.entries(o).flatMap(([k, v]) => (typeof v === 'string' ? (v.trim() ? [] : [`${path}.${k}`]) : walk(v, `${path}.${k}`)))
    expect(walk(fr, 'fr')).toEqual([])
  })

  it('interpole et accorde le pluriel', () => {
    expect(i18n.language).toBe('fr')
    expect(t('common.items', { count: 1 })).toBe('1 élément')
    expect(t('common.items', { count: 3 })).toBe('3 éléments')
    expect(t('validation.reasonMin', { min: 5 })).toBe('Le motif doit comporter au moins 5 caractères.')
  })
})
