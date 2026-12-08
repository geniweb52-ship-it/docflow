import { t } from '@/i18n'

// GEN-007 : dates affichées en JJ/MM/AAAA HH:mm, fuseau Africa/Dakar
export const TIME_ZONE = 'Africa/Dakar'

const dateFmt = new Intl.DateTimeFormat('fr-FR', {
  timeZone: TIME_ZONE,
  day: '2-digit',
  month: '2-digit',
  year: 'numeric',
})
const timeFmt = new Intl.DateTimeFormat('fr-FR', {
  timeZone: TIME_ZONE,
  hour: '2-digit',
  minute: '2-digit',
  hourCycle: 'h23',
})
const longDateFmt = new Intl.DateTimeFormat('fr-FR', {
  timeZone: TIME_ZONE,
  weekday: 'long',
  day: 'numeric',
  month: 'long',
  year: 'numeric',
})
const numberFmt = new Intl.NumberFormat('fr-FR')

function toDate(value: string | Date): Date {
  return value instanceof Date ? value : new Date(value)
}

/** 06/12/2026 */
export function formatDate(value: string | Date | null | undefined): string {
  if (!value) return '—'
  return dateFmt.format(toDate(value))
}

/** 06/12/2026 09:42 */
export function formatDateTime(value: string | Date | null | undefined): string {
  if (!value) return '—'
  const d = toDate(value)
  return `${dateFmt.format(d)} ${timeFmt.format(d)}`
}

/** 09:42 */
export function formatTime(value: string | Date): string {
  return timeFmt.format(toDate(value))
}

/** Samedi 6 décembre 2026 */
export function formatLongDate(value: string | Date): string {
  const s = longDateFmt.format(toDate(value))
  return s.charAt(0).toUpperCase() + s.slice(1)
}

/** 1 284 : l'espace fine insécable (U+202F) devient une espace insécable (U+00A0), mieux rendue par les polices */
export function formatNumber(n: number): string {
  return numberFmt.format(n).replace(/\u202f/g, '\u00a0')
}

export function formatBytes(bytes: number): string {
  const units = (['o', 'ko', 'mo', 'go', 'to'] as const).map((u) => t(`format.bytes.${u}`))
  let i = 0
  let v = bytes
  while (v >= 1000 && i < units.length - 1) {
    v /= 1000
    i++
  }
  return `${v.toLocaleString('fr-FR', { maximumFractionDigits: 1 })} ${units[i]}`
}
