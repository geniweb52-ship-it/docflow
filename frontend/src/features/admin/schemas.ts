import { z } from 'zod'
import { msg } from '@/lib/forms'

/** Schémas Zod des référentiels (CDC §4.2 /admin/referentiels), alignés sur les FormRequests Laravel. */

const upperCode = (min: number, max: number) =>
  z
    .string()
    .trim()
    .toUpperCase()
    .regex(new RegExp(`^[A-Z]{${min},${max}}$`), msg('validation.upperLetters', { min, max }))

export const serviceSchema = z.object({
  code: upperCode(2, 6),
  name: z.string().trim().min(1, msg('validation.nameRequired')).max(120, msg('validation.maxChars', { max: 120 })),
  direction: z.string().trim().min(1, msg('validation.directionRequired')).max(120, msg('validation.maxChars', { max: 120 })),
})
export type ServiceForm = z.infer<typeof serviceSchema>

export const classificationSchema = z.object({
  parent_id: z.string(),
  code: z
    .string()
    .trim()
    .min(1, msg('validation.codeRequired'))
    .regex(/^\d+(\.\d+)*$/, msg('validation.classificationCode')),
  label: z.string().trim().min(1, msg('validation.labelRequired')).max(120, msg('validation.maxChars', { max: 120 })),
})
export type ClassificationForm = z.infer<typeof classificationSchema>

export const documentTypeSchema = z.object({
  code: upperCode(2, 5),
  label: z.string().trim().min(1, msg('validation.labelRequired')).max(80, msg('validation.maxChars', { max: 80 })),
  retention_rule: z.string().min(1, msg('validation.retentionRuleRequired')),
  required_fields: z
    .array(z.object({ label: z.string().trim().min(2, msg('validation.fieldLabelRequired')), type: z.enum(['text', 'date', 'number']) }))
    .max(15, msg('validation.fieldsMax', { max: 15 }))
    .refine((fs) => new Set(fs.map((f) => slug(f.label))).size === fs.length, msg('validation.fieldsDuplicate')),
})
export type DocumentTypeForm = z.infer<typeof documentTypeSchema>

/** Modification : le code d'un service ou d'une rubrique n'est jamais modifié (il entre dans les références). */
export const serviceEditSchema = serviceSchema.omit({ code: true })
export type ServiceEditForm = z.infer<typeof serviceEditSchema>

export const classificationEditSchema = classificationSchema.pick({ label: true })
export type ClassificationEditForm = z.infer<typeof classificationEditSchema>

/** Règle du tableau de gestion, saisie d'après la décision écrite de l'autorité de DCS. Le motif n'est exigé qu'en modification. */
export const retentionRuleSchema = (editing: boolean) =>
  z.object({
    category: z.string().trim().min(1, msg('validation.categoryRequired')).max(120, msg('validation.maxChars', { max: 120 })),
    duration_years: z
      .string()
      .trim()
      .regex(/^\d{1,3}$/, msg('validation.durationYears'))
      .refine((v) => Number(v) >= 1 && Number(v) <= 100, msg('validation.durationYears')),
    trigger_event: z.string().trim().min(1, msg('validation.triggerRequired')).max(120, msg('validation.maxChars', { max: 120 })),
    final_disposition: z.enum(['elimination', 'conservation', 'tri'], msg('validation.dispositionRequired')),
    approved_by: z.string().trim().min(1, msg('validation.approvedByRequired')).max(120, msg('validation.maxChars', { max: 120 })),
    approved_at: z
      .string()
      .min(1, msg('validation.dateRequired'))
      .refine((d) => d <= new Date().toISOString().slice(0, 10), msg('validation.approvalNotFuture')),
    reason: editing ? z.string().trim().min(5, msg('validation.reasonMin', { min: 5 })) : z.string(),
  })
export type RetentionRuleForm = z.infer<ReturnType<typeof retentionRuleSchema>>

/** Clé technique d'un champ de métadonnées : « Numéro de facture » → numero_de_facture. */
export function slug(s: string) {
  return s
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_|_$/g, '')
}
