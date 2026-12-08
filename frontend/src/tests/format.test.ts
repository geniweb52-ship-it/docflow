import { describe, expect, it } from 'vitest'
import { formatDate, formatDateTime, formatLongDate, formatNumber } from '@/lib/format'

describe('format (GEN-007, fuseau Africa/Dakar)', () => {
  it('affiche JJ/MM/AAAA HH:mm', () => {
    expect(formatDateTime('2026-12-06T09:42:00Z')).toBe('06/12/2026 09:42')
  })
  it('convertit depuis un autre fuseau vers Dakar (UTC+0)', () => {
    expect(formatDateTime('2026-12-06T10:42:00+01:00')).toBe('06/12/2026 09:42')
  })
  it('gère les valeurs absentes', () => {
    expect(formatDate(null)).toBe('—')
  })
  it('date longue avec majuscule', () => {
    expect(formatLongDate('2026-12-06T09:42:00Z')).toBe('Dimanche 6 décembre 2026')
  })
  it('sépare les milliers', () => {
    expect(formatNumber(1284)).toBe('1 284')
  })
})
