import { z } from 'zod'
import { msg, zx } from '@/lib/forms'
import type { MovementType } from '@/lib/api/types'

/** Schémas Zod des formulaires d'archives physiques, alignés sur les FormRequests Laravel. */

export const MAX_LOAN_DAYS = 60

/** Types de mouvement (PHY-005), dans l'ordre du cycle de vie d'une boîte. */
export const MOVEMENT_TYPES: { value: MovementType; label: string }[] = [
  { value: 'transfert', label: 'Transfert' },
  { value: 'reclassement', label: 'Reclassement' },
  { value: 'entree', label: 'Entrée' },
  { value: 'sortie_temporaire', label: 'Sortie temporaire' },
  { value: 'retour', label: 'Retour' },
  { value: 'reintegration', label: 'Réintégration' },
]

export const loanRequestSchema = z.object({
  reason: zx.reason(),
  due_at: z
    .string()
    .min(1, msg('validation.dateRequired'))
    .refine((v) => v > new Date().toISOString().slice(0, 10), msg('validation.loanDueFuture'))
    .refine((v) => new Date(v).getTime() - Date.now() <= MAX_LOAN_DAYS * 86_400_000, msg('validation.loanMaxDays', { days: MAX_LOAN_DAYS })),
})
export type LoanRequestForm = z.infer<typeof loanRequestSchema>

export const returnSchema = z
  .object({
    condition: z.enum(['Bon', 'Incomplet', 'Abîmé']),
    note: zx.maxChars(200),
  })
  .refine((v) => v.condition === 'Bon' || v.note.length >= 5, { path: ['note'], ...msg('validation.returnNote') })
export type ReturnForm = z.infer<typeof returnSchema>

export const folderSchema = z.object({
  title: z.string().trim().min(3, msg('validation.titleMin', { min: 3 })),
  dates_label: zx.maxChars(40),
})
export type FolderForm = z.infer<typeof folderSchema>

/** Création ou modification d'un emplacement ; le code et la capacité dépendent du contexte. */
export const locationSchema = (opts: { withCode: boolean; withCapacity: boolean; minCapacity?: number }) =>
  z.object({
    label: z.string().trim().min(1, msg('validation.labelRequired')).max(60, msg('validation.maxChars', { max: 60 })),
    code: opts.withCode
      ? z
          .string()
          .trim()
          .toUpperCase()
          .regex(/^[A-Z0-9-]{1,20}$/, msg('validation.locationCode'))
      : z.string().optional(),
    capacity: opts.withCapacity
      ? z.coerce
          .number(msg('validation.capacityRequired'))
          .int(msg('validation.integer'))
          .min(Math.max(1, opts.minCapacity ?? 1), opts.minCapacity ? msg('validation.capacityOccupied', { count: opts.minCapacity }) : msg('validation.capacityRequired'))
          .max(50, msg('validation.capacityMax', { max: 50 }))
      : z.unknown().optional(),
  })

export const campaignSchema = z.object({ zone: z.string().min(1, msg('validation.zoneRequired')) })
export type CampaignForm = z.infer<typeof campaignSchema>
