import { Archive, ArrowLeftRight, CircleHelp, ClipboardCheck, Clock, FileText, Layers, LayoutGrid, ListChecks, Settings, Share2, Shield, Trash2, type LucideIcon, Upload, Warehouse } from 'lucide-react'
import type { ParseKeys } from 'i18next'
import type { Permission } from '@/lib/api/types'

export interface NavItem {
  to: string
  labelKey: ParseKeys
  icon: LucideIcon
  permission?: Permission
  badge?: 'overdue_loans'
  end?: boolean
}

export interface NavSection {
  titleKey?: ParseKeys
  items: NavItem[]
}

/** Menus filtrés selon les permissions reçues de /me (CDC §4.1). */
export const NAV: NavSection[] = [
  {
    items: [
      { to: '/', labelKey: 'nav.dashboard', icon: LayoutGrid, end: true },
      { to: '/taches', labelKey: 'nav.tasks', icon: ListChecks },
      { to: '/aide', labelKey: 'nav.help', icon: CircleHelp },
    ],
  },
  {
    titleKey: 'nav.physical',
    items: [
      { to: '/archives/emplacements', labelKey: 'nav.locations', icon: Warehouse, permission: 'location.view' },
      { to: '/archives/boites', labelKey: 'nav.boxes', icon: Archive, permission: 'box.view' },
      { to: '/archives/mouvements', labelKey: 'nav.movements', icon: ArrowLeftRight, permission: 'movement.create' },
      { to: '/archives/prets', labelKey: 'nav.loans', icon: Clock, permission: 'loan.request', badge: 'overdue_loans' },
      { to: '/archives/inventaires', labelKey: 'nav.inventories', icon: ClipboardCheck, permission: 'inventory.view' },
    ],
  },
  {
    titleKey: 'nav.documents',
    items: [
      { to: '/documents', labelKey: 'nav.allDocuments', icon: FileText, permission: 'document.view', end: true },
      { to: '/documents/depot', labelKey: 'nav.deposit', icon: Upload, permission: 'document.create' },
      { to: '/documents/lots', labelKey: 'nav.importBatches', icon: Layers, permission: 'document.create' },
      { to: '/documents/partages', labelKey: 'nav.sharedWithMe', icon: Share2, permission: 'document.view' },
    ],
  },
  {
    titleKey: 'nav.governance',
    items: [
      { to: '/conservation', labelKey: 'nav.retention', icon: Trash2, permission: 'retention.view' },
      { to: '/audit', labelKey: 'nav.audit', icon: Shield, permission: 'audit.view' },
      { to: '/admin/utilisateurs', labelKey: 'nav.admin', icon: Settings, permission: 'admin.access' },
    ],
  },
]
