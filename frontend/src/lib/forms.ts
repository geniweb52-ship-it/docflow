import type { ParseKeys, TOptions } from 'i18next'
import type { FieldValues, Path, UseFormSetError } from 'react-hook-form'
import { z } from 'zod'
import { t } from '@/i18n'
import { isApiError } from '@/lib/api/errors'

/**
 * Message de validation traduit, évalué au moment de l'erreur (et non au chargement du module) :
 * il suit donc la langue courante. Usage : z.string().min(1, msg('validation.required')).
 */
export const msg = (key: ParseKeys, options?: TOptions) => ({ error: () => translate(key, options) })
// La clé est déjà contrôlée par ParseKeys ; on contourne ici les surcharges de t() qui refusent des options facultatives.
const translate = t as unknown as (key: string, options?: TOptions) => string

/**
 * Reporte les erreurs 422 de l'API champ par champ dans React Hook Form (CDC §4.4 règle 4).
 * Renvoie `true` si au moins une erreur de champ a été appliquée ; sinon, l'appelant affiche un message global.
 */
export function applyApiErrors<T extends FieldValues>(err: unknown, setError: UseFormSetError<T>): boolean {
  if (!isApiError(err)) return false
  const entries = Object.entries(err.fieldErrors)
  for (const [k, msgs] of entries) setError(k as Path<T>, { type: 'server', message: msgs[0] })
  return entries.length > 0
}

/** Briques de schéma réutilisées, alignées sur les FormRequests Laravel. */
export const zx = {
  required: () => z.string().trim().min(1, msg('validation.required')),
  maxChars: (max: number) => z.string().trim().max(max, msg('validation.maxChars', { max })),
  /** Motif d'une action sensible (CDC §4.3 ConfirmDialog) : 5 caractères minimum. */
  reason: (min = 5) => z.string().trim().min(min, msg('validation.reasonMin', { min })),
  code: () =>
    z
      .string()
      .trim()
      .min(1, msg('validation.codeRequired'))
      .max(30, msg('validation.maxChars', { max: 30 }))
      .regex(/^[A-Z0-9][A-Z0-9._-]*$/, msg('validation.codeFormat')),
  /** Code TOTP à 6 chiffres (espaces tolérés). */
  totp: () =>
    z
      .string()
      .transform((v) => v.replace(/\s/g, ''))
      .pipe(z.string().regex(/^\d{6}$/, msg('validation.totp'))),
  /** Date ISO (AAAA-MM-JJ) postérieure à aujourd'hui. */
  futureDate: () =>
    z
      .string()
      .min(1, msg('validation.dateRequired'))
      .refine((v) => v > new Date().toISOString().slice(0, 10), msg('validation.futureDate')),
}
