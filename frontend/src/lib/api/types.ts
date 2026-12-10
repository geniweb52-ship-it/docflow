/**
 * Types des ressources de l'API v1.
 * Provisoire : à remplacer par les types générés depuis l'OpenAPI du backend
 * (openapi-typescript, CDC §4.5) dès que Scribe publie le fichier.
 */

export type Uuid = string
export type IsoDateTime = string

export interface Paginated<T> {
  data: T[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

// ---------- Identité ----------
export type Permission =
  | 'dashboard.view'
  | 'search.use'
  | 'location.view'
  | 'location.manage'
  | 'box.view'
  | 'box.create'
  | 'box.update'
  | 'label.print'
  | 'movement.create'
  | 'loan.request'
  | 'loan.approve'
  | 'inventory.view'
  | 'inventory.manage'
  | 'document.view'
  | 'document.create'
  | 'document.download'
  | 'retention.view'
  | 'disposal.approve'
  | 'audit.view'
  | 'admin.access'
  | 'export.run'

export interface Me {
  id: Uuid
  name: string
  username: string
  email: string
  title: string
  service: { id: Uuid; code: string; name: string }
  roles: string[]
  permissions: Permission[]
  scopes: { service_id: Uuid; service_name: string; max_confidentiality: string }[]
  mfa_enabled: boolean
  /** Notifications aussi par courriel (préférence personnelle) ; available = envoi activé sur l'installation. */
  email_notifications: boolean
  email_notifications_available: boolean
  /** Un des rôles impose le MFA : tant qu'il n'est pas activé, seul le profil est accessible (API : 403 mfa-enrolment-required). */
  mfa_required: boolean
  counters: { overdue_loans: number }
}

export interface LoginResponse {
  mfa_required: boolean
}

// ---------- Référentiels ----------
export type ConfidentialityCode = 'public' | 'interne' | 'confidentiel' | 'secret'

export type BoxStatus = 'disponible' | 'en_consultation' | 'prete' | 'en_transfert' | 'a_traiter' | 'bloquee' | 'eliminee'
export type FolderStatus = 'en_place' | 'prete' | 'manquant' | 'elimine'

export interface LocationNode {
  type: 'site' | 'local' | 'zone' | 'rayonnage' | 'travee' | 'tablette'
  code: string
  label: string
}

// ---------- Archives physiques ----------
export interface FolderSummary {
  id: Uuid
  reference: string
  title: string
  dates_label: string
  digitized_pages: number | null
  status: FolderStatus
}

export interface HistoryEntry {
  id: Uuid
  kind: 'movement' | 'loan_out' | 'loan_return' | 'label' | 'inventory' | 'create' | 'update'
  title: string
  detail: string
  actor: string
  occurred_at: IsoDateTime
}

export interface Box {
  id: Uuid
  reference: string
  qr_code: string
  title: string
  status: BoxStatus
  service: { id: Uuid; name: string }
  owner: string
  typology: string
  date_from: string
  date_to: string
  /** Métrage saisi, sinon estimé d'après le nombre de dossiers (volume_estimated). */
  volume_ml: number
  linear_meters: number | null
  volume_estimated: boolean
  /** États que l'utilisateur peut donner à la main (PHY-008). */
  allowed_statuses: { value: BoxStatus; label: string }[]
  folders_count: number
  condition: string
  confidentiality: { code: ConfidentialityCode; label: string }
  retention: { rule: string; final_disposition: string }
  location_path: LocationNode[]
  folders: FolderSummary[]
  /** Fiches d'incident matériel (PHY-009), ouvertes d'abord. */
  incidents: BoxIncident[]
  open_incidents: number
  history: HistoryEntry[]
  created_at: IsoDateTime
  updated_at: IsoDateTime
  updated_by: string
}

export interface BoxIncident {
  id: Uuid
  reference: string
  type: string
  type_label: string
  severity: 'mineure' | 'majeure' | 'critique'
  severity_label: string
  description: string
  immediate_action: string | null
  folder: { id: Uuid; reference: string; title: string } | null
  status: 'ouverte' | 'traitee'
  status_label: string
  reported_by: string
  reported_at: IsoDateTime
  resolution: string | null
  resolved_by: string | null
  resolved_at: IsoDateTime | null
}

export interface ScanResolution {
  type: 'box' | 'folder' | 'location'
  id: Uuid
  reference: string
  label: string
  location_label?: string
}

export interface MovementInput {
  object_type: 'box' | 'folder'
  object_id: Uuid
  to_location_code: string
  movement_type: MovementType
  reason: string
}

export type MovementType = 'entree' | 'transfert' | 'sortie_temporaire' | 'retour' | 'reclassement' | 'reintegration'

export interface Movement {
  id: Uuid
  object_reference: string
  object_label: string
  from_label: string
  to_label: string
  type: MovementType
  type_label: string
  reason: string
  actor: string
  moved_at: IsoDateTime
}

// ---------- Tableau de bord ----------
export type TaskKind = 'pret' | 'remise' | 'retard' | 'retour' | 'conservation' | 'elimination' | 'inventaire' | 'integrite' | 'comptes'

export type DashboardPeriod = '7j' | '30j' | 'mois' | '90j'
export type StatusTone = 'success' | 'warning' | 'danger' | 'neutral'

export interface DashboardVolume {
  key: string
  label: string
  count: number
}

export interface DashboardStorageLine {
  id: Uuid
  label: string
  capacity: number | null
  boxes: number
  folders: number
}

export interface DashboardData {
  generated_at: IsoDateTime
  site_label: string
  period: { key: DashboardPeriod; label: string; from: IsoDateTime; to: IsoDateTime; previous_label: string }
  kpis: {
    boxes: { value: number; delta_pct: number | null }
    folders: { value: number; delta_pct: number | null }
    documents: { value: number; delta_pct: number | null; quarantined: number; size_bytes: number }
    loans: { value: number; overdue: number }
  }
  /** Filtres appliqués (codes en majuscules), null si aucun. */
  filters: { service: string | null; type: string | null }
  /** Documents par type et par statut ; boîtes et documents par confidentialité (rang croissant). */
  volumes: {
    by_type: DashboardVolume[]
    by_status: DashboardVolume[]
    by_confidentiality: DashboardVolume[]
  }
  /** Occupation physique par zone puis rayonnage ; null sans le droit de voir les emplacements. */
  storage: (DashboardStorageLine & { rows: DashboardStorageLine[] })[] | null
  /** Une entrée par jour de la période, dans le périmètre de l'utilisateur. */
  activity_series: { date: string; entrees: number; consultations: number; mouvements: number }[]
  /** Boîtes et documents par service producteur, triés par volume décroissant. */
  by_service: { service: string; count: number }[]
  pending: { key: string; label: string; count: number; href: string }[]
  overdue: { count: number; oldest_days: number | null; href: string }
  recent: {
    id: Uuid
    occurred_at: IsoDateTime
    object_type: string
    action_label: string
    element: string | null
    actor: string
    status: { label: string; tone: StatusTone }
  }[]
  /** Présent seulement pour l'administration et l'audit. */
  system: { api_ok: boolean; last_backup_at: IsoDateTime | null; disk_used_bytes: number; disk_total_bytes: number } | null
}

// ---------- Recherche ----------
export interface SearchHit {
  id: Uuid
  /** Code du type documentaire en minuscules (ex. « ctr »), ou « dossier_physique » pour un dossier papier. */
  kind: string
  kind_label: string
  reference: string
  title: string
  /** Extrait découpé : les segments `match` sont surlignés (aucun HTML brut). */
  snippet: { text: string; match: boolean }[]
  service: string
  date_label: string
  support_label: string
  confidentiality: ConfidentialityCode
  href: string
}

export interface FacetBucket {
  value: string
  label: string
  count: number
}

export interface SearchResponse {
  data: SearchHit[]
  meta: {
    total: number
    took_ms: number
    page: number
    last_page: number
    facets: Record<'type' | 'service' | 'support' | 'confidentiality' | 'status' | 'location' | 'author', FacetBucket[]>
  }
}

// ---------- Listes ----------
export interface ListMeta {
  page: number
  per_page: number
  total: number
  last_page: number
}
export interface ListResponse<T> {
  data: T[]
  meta: ListMeta
}

// ---------- Emplacements ----------
export type LocationType = LocationNode['type']

export interface Location {
  id: Uuid
  parent_id: Uuid | null
  type: LocationType
  code: string
  label: string
  /** Chemin lisible, ex. « Zone A › R03 › T2 » */
  path_label: string
  capacity: number | null
  occupied: number
  boxes_count: number
}

// ---------- Boîtes (liste) ----------
export interface BoxSummary {
  id: Uuid
  reference: string
  qr_code: string
  title: string
  service: string
  date_from: string
  date_to: string
  location_label: string
  confidentiality: ConfidentialityCode
  status: BoxStatus
  folders_count: number
  /** Incidents matériels non clos (PHY-009). */
  open_incidents: number
  updated_at: IsoDateTime
}

export interface BoxInput {
  title: string
  service_id: string
  typology: string
  date_from: string
  date_to: string
  confidentiality: ConfidentialityCode
  location_id: string
  condition: string
}

// ---------- Dossiers ----------
export interface Folder {
  id: Uuid
  reference: string
  title: string
  status: FolderStatus
  box: { id: Uuid; reference: string; title: string }
  location_label: string
  service: string
  owner: string
  classification: string
  dates_label: string
  confidentiality: { code: ConfidentialityCode; label: string }
  retention: { rule: string; due_label: string; final_disposition: string }
  documents: DocumentSummary[]
  loans: Loan[]
  history: HistoryEntry[]
  created_at: IsoDateTime
  updated_at: IsoDateTime
  updated_by: string
}

// ---------- Prêts ----------
export type LoanStatus = 'demande' | 'approuve' | 'refuse' | 'sorti' | 'retourne' | 'en_retard'

export interface Loan {
  id: Uuid
  reference: string
  object_type: 'box' | 'folder'
  object_id: Uuid
  object_reference: string
  object_title: string
  requester: string
  requester_service: string
  requester_id: Uuid
  approver: string | null
  reason: string
  status: LoanStatus
  requested_at: IsoDateTime
  out_at: IsoDateTime | null
  due_at: IsoDateTime
  returned_at: IsoDateTime | null
  return_condition: string | null
  decision_comment: string | null
}

// ---------- Inventaires ----------
export type InventoryStatus = 'en_cours' | 'cloturee'

export interface InventoryCampaign {
  id: Uuid
  reference: string
  zone: string
  zone_label: string
  status: InventoryStatus
  started_at: IsoDateTime
  closed_at: IsoDateTime | null
  expected: number
  found: number
  discrepancies: number
  created_by: string
}

export type FindingResult = 'conforme' | 'manquant' | 'hors_place' | 'inconnu'

export interface InventoryFinding {
  id: Uuid
  code: string
  title: string | null
  expected_location: string | null
  found_location: string | null
  result: FindingResult
  scanned_at: IsoDateTime | null
  scanned_by: string | null
}

export interface InventoryDetail extends InventoryCampaign {
  findings: InventoryFinding[]
}

// ---------- Documents ----------
export type DocumentStatus = 'quarantaine' | 'brouillon' | 'valide' | 'bloque' | 'archive' | 'elimine'
export type AvStatus = 'en_attente' | 'sain' | 'infecte'
export type OcrStatus = 'non_applicable' | 'en_attente' | 'en_cours' | 'termine' | 'echec'

export interface DocumentSummary {
  id: Uuid
  reference: string
  title: string
  type: string
  service: string
  confidentiality: ConfidentialityCode
  status: DocumentStatus
  version: number
  date: string
  size: number
  updated_at: IsoDateTime
}

export interface DocumentVersion {
  id: Uuid
  version_no: number
  file_id: Uuid
  original_name: string
  size: number
  sha256: string
  comment: string
  author: string
  created_at: IsoDateTime
  is_current: boolean
}

export interface DocumentShare {
  id: Uuid
  recipient: { id: Uuid; name: string; service: string }
  shared_by: string
  message: string | null
  created_at: IsoDateTime
  expires_at: IsoDateTime
  revoked_at: IsoDateTime | null
  active: boolean
}

export interface ShareCandidate {
  id: Uuid
  name: string
  username: string
  service: string
  in_scope: boolean
}

export interface SharedWithMe {
  id: Uuid
  document: { id: Uuid; reference: string; title: string; type: string; service: string; confidentiality: ConfidentialityCode }
  shared_by: string
  message: string | null
  created_at: IsoDateTime
  expires_at: IsoDateTime
}

export interface DocumentComment {
  id: Uuid
  author: string
  body: string | null
  deleted: boolean
  created_at: IsoDateTime
  can_delete: boolean
}

export interface DocumentDetail extends DocumentSummary {
  owner: string
  /** « partage » : consultation seule hors périmètre (GED-005) — ni téléchargement ni modification. */
  access: 'perimetre' | 'partage'
  keywords: string[]
  classification: string
  metadata: Record<string, string>
  folder: { id: Uuid; reference: string; title: string; location_label: string } | null
  current_file: {
    id: Uuid
    mime: string
    original_name: string
    size: number
    sha256: string
    av_status: AvStatus
    ocr_status: OcrStatus
    ocr_engine: string | null
    ocr_processed_at: IsoDateTime | null
    /** Un PDF/A cherchable a été produit à part ; l'original reste intact (DIG-005). */
    has_pdfa_derivative: boolean
    integrity_checked_at: IsoDateTime | null
    integrity_ok: boolean
  }
  versions: DocumentVersion[]
  relations: DocumentRelation[]
  legal_hold: boolean
  history: HistoryEntry[]
  created_at: IsoDateTime
  created_by: string
  updated_by: string
}

export interface DocumentType {
  id: Uuid
  code: string
  label: string
  required_fields: { key: string; label: string; type: 'text' | 'date' | 'number' }[]
  retention_rule: string
  active: boolean
}

export interface UploadConfig {
  allowed_extensions: string[]
  max_size: number
  chunk_size: number
}

// ---------- Conservation ----------
export interface RetentionRule {
  id: Uuid
  category: string
  duration_months: number
  trigger_event: string
  final_disposition: 'elimination' | 'conservation' | 'tri'
  approved_by: string
  approved_at: IsoDateTime
  document_types_count: number
}

export interface RetentionDueItem {
  id: Uuid
  object_type: 'box' | 'folder' | 'document'
  reference: string
  title: string
  service: string
  rule: string
  due_at: IsoDateTime
  final_disposition: RetentionRule['final_disposition']
  legal_hold: boolean
  in_proposal: boolean
}

export type DisposalStatus = 'brouillon' | 'en_validation' | 'validee' | 'refusee' | 'executee'

export interface DisposalApproval {
  approver: string
  decision: 'approuve' | 'refuse'
  comment: string
  decided_at: IsoDateTime
}

export interface DisposalProposal {
  id: Uuid
  reference: string
  title: string
  status: DisposalStatus
  items_count: number
  items: { reference: string; title: string; service: string; due_at: IsoDateTime }[]
  created_by: string
  created_by_id: Uuid
  created_at: IsoDateTime
  approvals: DisposalApproval[]
  required_approvals: number
}

// ---------- Audit ----------
export interface AuditEvent {
  id: Uuid
  occurred_at: IsoDateTime
  actor: string
  action: string
  action_label: string
  object_type: string
  object_reference: string | null
  result: 'succes' | 'echec' | 'refuse'
  ip: string
  user_agent: string
  context: Record<string, string>
  hash: string
}

// ---------- Administration ----------
export type UserStatus = 'actif' | 'suspendu' | 'invite'

export interface AdminUser {
  id: Uuid
  name: string
  username: string
  email: string
  service: { id: Uuid; name: string }
  roles: string[]
  max_confidentiality: ConfidentialityCode
  status: UserStatus
  mfa_enabled: boolean
  mfa_required: boolean
  last_login_at: IsoDateTime | null
  /** Compte actif sans connexion depuis le délai de revue (CDC §9.1). */
  inactive: boolean
}

export interface Role {
  code: string
  label: string
  mfa_required: boolean
  permissions: Permission[]
}

export interface Service {
  id: Uuid
  code: string
  name: string
  direction: string
  users_count: number
  active: boolean
}

export interface ClassificationNode {
  id: Uuid
  parent_id: Uuid | null
  code: string
  label: string
  version: number
  active: boolean
}

export interface ConfidentialityLevel {
  code: ConfidentialityCode
  label: string
  rank: number
  description: string
}

// ---------- Profil, notifications ----------
export interface SessionInfo {
  id: Uuid
  device: string
  ip: string
  last_active_at: IsoDateTime
  current: boolean
}

export interface NotificationItem {
  id: Uuid
  title: string
  body: string
  href: string | null
  read: boolean
  created_at: IsoDateTime
}

export interface MfaSetup {
  secret: string
  otpauth_url: string
  /** QR code du lien otpauth, en SVG. */
  qr_svg: string
}

export interface Task {
  id: Uuid
  kind: TaskKind
  title: string
  reference: string
  context: string
  due_label: string
  urgent: boolean
  action: string
  href: string
}

/** Relation entre documents (GED-004) : `relation_type` est le libellé vu depuis la fiche affichée. */
export type DocumentRelationType = 'annexe' | 'piece_justificative' | 'avenant' | 'reponse' | 'remplace' | 'voir_aussi'

export interface DocumentRelation {
  id: Uuid
  type: DocumentRelationType
  relation_type: string
  direction: 'from' | 'to'
  document_id: Uuid
  reference: string
  title: string
  status: DocumentStatus
}

// ---------- Import par lot (DIG-008) ----------
export type ImportBatchStatus = 'en_cours' | 'clos'
export type ImportItemStatus = 'en_attente' | 'importe' | 'doublon' | 'erreur'

export interface ImportBatch {
  id: Uuid
  reference: string
  label: string
  status: ImportBatchStatus
  type: { id: Uuid; label: string }
  service: { id: Uuid; name: string }
  confidentiality: { code: ConfidentialityCode; label: string }
  document_date: string
  created_at: IsoDateTime
  closed_at: IsoDateTime | null
  counts: Record<ImportItemStatus | 'total', number>
}

export interface ImportBatchItem {
  id: Uuid
  position: number
  file_name: string
  size: number
  title: string
  status: ImportItemStatus
  error: string | null
  document: { id: Uuid; reference: string } | null
  duplicate_of: { id: Uuid; reference: string } | null
  processed_at: IsoDateTime | null
}

export interface ImportBatchDetail extends ImportBatch {
  items: ImportBatchItem[]
}
