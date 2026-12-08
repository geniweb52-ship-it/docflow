import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { classificationSchema, documentTypeSchema, retentionRuleSchema, serviceSchema, slug } from '@/features/admin/schemas'
import { campaignSchema, folderSchema, loanRequestSchema, locationSchema, returnSchema } from '@/features/archives/schemas'
import { applyApiErrors, zx } from '@/lib/forms'
import { ApiError } from '@/lib/api/errors'

const firstError = (r: { success: boolean; error?: { issues: { path: PropertyKey[]; message: string }[] } }) => (r.success ? undefined : r.error!.issues[0])

describe('schémas des archives', () => {
  beforeEach(() => {
    vi.useFakeTimers()
    vi.setSystemTime(new Date('2026-12-06T09:45:00Z'))
  })
  afterEach(() => vi.useRealTimers())

  it('demande de prêt : motif ≥ 5 caractères, retour futur et ≤ 60 jours', () => {
    expect(loanRequestSchema.safeParse({ reason: 'Audit interne 2026', due_at: '2026-12-20' }).success).toBe(true)
    expect(firstError(loanRequestSchema.safeParse({ reason: 'abc', due_at: '2026-12-20' }))?.path).toEqual(['reason'])
    expect(firstError(loanRequestSchema.safeParse({ reason: 'Audit interne', due_at: '2026-12-01' }))?.message).toMatch(/postérieure/)
    expect(firstError(loanRequestSchema.safeParse({ reason: 'Audit interne', due_at: '2027-03-01' }))?.message).toMatch(/60 jours/)
  })

  it('retour : observation obligatoire si l’état n’est pas bon', () => {
    expect(returnSchema.safeParse({ condition: 'Bon', note: '' }).success).toBe(true)
    expect(firstError(returnSchema.safeParse({ condition: 'Abîmé', note: '' }))?.path).toEqual(['note'])
    expect(returnSchema.safeParse({ condition: 'Abîmé', note: 'Couverture déchirée' }).success).toBe(true)
  })

  it('dossier : intitulé d’au moins 3 caractères', () => {
    expect(folderSchema.safeParse({ title: 'ab', dates_label: '' }).success).toBe(false)
    expect(folderSchema.safeParse({ title: 'Factures 2019', dates_label: '01–12/2019' }).success).toBe(true)
  })

  it('emplacement : code normalisé en majuscules, capacité au moins égale à l’occupation', () => {
    const create = locationSchema({ withCode: true, withCapacity: true })
    const ok = create.safeParse({ label: 'T5', code: 'za-r03-t5', capacity: '8' })
    expect(ok.success && ok.data).toMatchObject({ code: 'ZA-R03-T5', capacity: 8 })
    expect(firstError(create.safeParse({ label: 'T5', code: 'ZA R03', capacity: 8 }))?.path).toEqual(['code'])
    const edit = locationSchema({ withCode: false, withCapacity: true, minCapacity: 6 })
    expect(firstError(edit.safeParse({ label: 'T5', capacity: 4 }))?.message).toMatch(/déjà 6 boîtes/)
    expect(firstError(edit.safeParse({ label: 'T5', capacity: 80 }))?.message).toMatch(/50 boîtes/)
  })

  it('campagne : zone obligatoire', () => {
    expect(campaignSchema.safeParse({ zone: '' }).success).toBe(false)
  })
})

describe('schémas des référentiels', () => {
  it('service : code de 2 à 6 lettres, mis en majuscules', () => {
    const r = serviceSchema.safeParse({ code: 'jur', name: 'Juridique', direction: 'Secrétariat général' })
    expect(r.success && r.data.code).toBe('JUR')
    expect(serviceSchema.safeParse({ code: 'J1', name: 'x', direction: 'y' }).success).toBe(false)
  })

  it('plan de classement : code hiérarchique numérique', () => {
    expect(classificationSchema.safeParse({ parent_id: '', code: '3.2.1', label: 'Baux' }).success).toBe(true)
    expect(classificationSchema.safeParse({ parent_id: '', code: '3.', label: 'Baux' }).success).toBe(false)
  })

  it('type documentaire : champs obligatoires sans doublon', () => {
    const base = { code: 'FAC', label: 'Facture', retention_rule: 'Pièces comptables' }
    expect(documentTypeSchema.safeParse({ ...base, required_fields: [{ label: 'Numéro', type: 'text' }] }).success).toBe(true)
    expect(documentTypeSchema.safeParse({ ...base, required_fields: [{ label: 'Numéro', type: 'text' }, { label: 'numéro', type: 'number' }] }).success).toBe(false)
    expect(documentTypeSchema.safeParse({ ...base, retention_rule: '', required_fields: [] }).success).toBe(false)
  })


  it('règle de conservation : durée de 1 à 100 ans, approbation passée, motif exigé en modification', () => {
    const base = { category: 'Marchés publics', duration_years: '10', trigger_event: 'Fin du marché', final_disposition: 'elimination', approved_by: 'Direction générale', approved_at: '2020-11-30', reason: '' }
    expect(retentionRuleSchema(false).safeParse(base).success).toBe(true)
    expect(firstError(retentionRuleSchema(false).safeParse({ ...base, duration_years: '0' }))?.path).toEqual(['duration_years'])
    expect(firstError(retentionRuleSchema(false).safeParse({ ...base, duration_years: '2,5' }))?.path).toEqual(['duration_years'])
    expect(firstError(retentionRuleSchema(false).safeParse({ ...base, approved_at: '2999-01-01' }))?.message).toBe('La date d’approbation ne peut pas être dans le futur.')
    expect(firstError(retentionRuleSchema(true).safeParse(base))?.path).toEqual(['reason'])
    expect(retentionRuleSchema(true).safeParse({ ...base, reason: 'Note de service DG' }).success).toBe(true)
  })

  it('slug : clé technique sans accent', () => {
    expect(slug('Numéro de facture')).toBe('numero_de_facture')
    expect(slug('  Date d’échéance ')).toBe('date_d_echeance')
  })
})

describe('utilitaires de formulaire', () => {
  it('zx.totp accepte 6 chiffres, espaces tolérés', () => {
    expect(zx.totp().safeParse('123 456').success).toBe(true)
    expect(zx.totp().safeParse('12345').success).toBe(false)
  })

  it('applyApiErrors reporte les erreurs 422 champ par champ', () => {
    const setError = vi.fn()
    const err = new ApiError({ title: 'Données invalides', status: 422, errors: { reason: ['Trop court.'], due_at: ['Date passée.'] } })
    expect(applyApiErrors(err, setError)).toBe(true)
    expect(setError).toHaveBeenCalledWith('reason', { type: 'server', message: 'Trop court.' })
    expect(setError).toHaveBeenCalledWith('due_at', { type: 'server', message: 'Date passée.' })
    expect(applyApiErrors(new ApiError({ title: 'Erreur', status: 500 }), setError)).toBe(false)
    expect(applyApiErrors(new Error('réseau'), setError)).toBe(false)
  })
})
