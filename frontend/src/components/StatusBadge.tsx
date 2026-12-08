import { useTranslation } from 'react-i18next'
import { Badge, type BadgeTone } from '@/components/ui/badge'
import type { fr } from '@/i18n/fr'
import type { AvStatus, BoxStatus, ConfidentialityCode, DisposalStatus, DocumentStatus, FindingResult, FolderStatus, ImportItemStatus, LoanStatus, OcrStatus, UserStatus } from '@/lib/api/types'

/**
 * Couleurs fixes de tous les statuts (CDC §4.3 StatusBadge, ConfidentialityBadge).
 * Les libellés sont dans i18n/fr.ts, section `status`.
 */
type Domain = keyof typeof fr.status
type ToneMap<K extends string> = Record<K, BadgeTone>

export const STATUS_TONES = {
  box: { disponible: 'success', en_consultation: 'primary', prete: 'primary', en_transfert: 'warning', a_traiter: 'warning', bloquee: 'danger', eliminee: 'neutral' } satisfies ToneMap<BoxStatus>,
  folder: { en_place: 'success', prete: 'primary', manquant: 'danger', elimine: 'neutral' } satisfies ToneMap<FolderStatus>,
  loan: { demande: 'primary', approuve: 'success', refuse: 'neutral', sorti: 'warning', retourne: 'neutral', en_retard: 'danger' } satisfies ToneMap<LoanStatus>,
  document: { quarantaine: 'warning', brouillon: 'neutral', valide: 'success', bloque: 'danger', archive: 'primary', elimine: 'neutral' } satisfies ToneMap<DocumentStatus>,
  av: { en_attente: 'warning', sain: 'success', infecte: 'danger' } satisfies ToneMap<AvStatus>,
  ocr: { non_applicable: 'neutral', en_attente: 'neutral', en_cours: 'primary', termine: 'success', echec: 'danger' } satisfies ToneMap<OcrStatus>,
  disposal: { brouillon: 'neutral', en_validation: 'warning', validee: 'success', refusee: 'danger', executee: 'neutral' } satisfies ToneMap<DisposalStatus>,
  finding: { conforme: 'success', manquant: 'danger', hors_place: 'warning', inconnu: 'danger' } satisfies ToneMap<FindingResult>,
  user: { actif: 'success', suspendu: 'danger', invite: 'primary' } satisfies ToneMap<UserStatus>,
  importItem: { en_attente: 'neutral', importe: 'success', doublon: 'warning', erreur: 'danger' } satisfies ToneMap<ImportItemStatus>,
  confidentiality: { public: 'neutral', interne: 'neutral', confidentiel: 'warning', secret: 'danger' } satisfies ToneMap<ConfidentialityCode>,
} as const satisfies Record<Domain, Record<string, BadgeTone>>

/** Libellé traduit d'un statut, utilisable hors badge (listes déroulantes, exports). */
export function useStatusLabel() {
  const { t, i18n } = useTranslation()
  return (domain: Domain, status: string) => {
    const key = `status.${domain}.${status}`
    // Statut inconnu (API plus récente que le frontend) : on affiche le code brut plutôt que de planter
    return i18n.exists(key) ? (t as (k: string) => string)(key) : status
  }
}

function StatusBadge({ domain, status }: { domain: Domain; status: string }) {
  const label = useStatusLabel()
  const tone = (STATUS_TONES[domain] as Record<string, BadgeTone>)[status] ?? 'neutral'
  return <Badge tone={tone}>{label(domain, status)}</Badge>
}

const make =
  <K extends string>(domain: Domain) =>
  ({ status }: { status: K }) => <StatusBadge domain={domain} status={status} />

export const BoxStatusBadge = make<BoxStatus>('box')
export const FolderStatusBadge = make<FolderStatus>('folder')
export const LoanStatusBadge = make<LoanStatus>('loan')
export const DocumentStatusBadge = make<DocumentStatus>('document')
export const AvStatusBadge = make<AvStatus>('av')
export const OcrStatusBadge = make<OcrStatus>('ocr')
export const DisposalStatusBadge = make<DisposalStatus>('disposal')
export const FindingBadge = make<FindingResult>('finding')
export const UserStatusBadge = make<UserStatus>('user')
export const ImportItemBadge = make<ImportItemStatus>('importItem')

/** N'affiche rien pour les niveaux courants (public, interne) sauf si `always`. */
export function ConfidentialityBadge({ level, always = false }: { level: ConfidentialityCode; always?: boolean }) {
  if (!always && (level === 'public' || level === 'interne')) return null
  return <StatusBadge domain="confidentiality" status={level} />
}
