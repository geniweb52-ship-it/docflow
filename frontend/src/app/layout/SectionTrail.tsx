import { ChevronRight, House } from 'lucide-react'
import type { ParseKeys } from 'i18next'
import { useTranslation } from 'react-i18next'
import { Link, useLocation } from 'react-router'

/** Rubrique courante, déduite de l'URL (le détail reste dans le fil d'Ariane de chaque page). */
const SECTIONS: { prefix: string; group?: ParseKeys; label: ParseKeys; to: string }[] = [
  { prefix: '/recherche', label: 'nav.search', to: '/recherche' },
  { prefix: '/taches', label: 'nav.tasks', to: '/taches' },
  { prefix: '/scan', label: 'nav.scan', to: '/scan' },
  { prefix: '/archives/emplacements', group: 'nav.physical', label: 'nav.locations', to: '/archives/emplacements' },
  { prefix: '/archives/boites', group: 'nav.physical', label: 'nav.boxes', to: '/archives/boites' },
  { prefix: '/archives/dossiers', group: 'nav.physical', label: 'nav.boxes', to: '/archives/boites' },
  { prefix: '/archives/mouvements', group: 'nav.physical', label: 'nav.movements', to: '/archives/mouvements' },
  { prefix: '/archives/prets', group: 'nav.physical', label: 'nav.loans', to: '/archives/prets' },
  { prefix: '/archives/inventaires', group: 'nav.physical', label: 'nav.inventories', to: '/archives/inventaires' },
  { prefix: '/documents/depot', group: 'nav.documents', label: 'nav.deposit', to: '/documents/depot' },
  { prefix: '/documents/lots', group: 'nav.documents', label: 'nav.importBatches', to: '/documents/lots' },
  { prefix: '/documents/partages', group: 'nav.documents', label: 'nav.sharedWithMe', to: '/documents/partages' },
  { prefix: '/documents', group: 'nav.documents', label: 'nav.allDocuments', to: '/documents' },
  { prefix: '/conservation', group: 'nav.governance', label: 'nav.retention', to: '/conservation' },
  { prefix: '/audit', group: 'nav.governance', label: 'nav.audit', to: '/audit' },
  { prefix: '/admin', group: 'nav.governance', label: 'nav.admin', to: '/admin/utilisateurs' },
  { prefix: '/profil', label: 'nav.profile', to: '/profil' },
]

export function SectionTrail({ className }: { className?: string }) {
  const { t } = useTranslation()
  const { pathname } = useLocation()
  const section = pathname === '/' ? null : SECTIONS.find((s) => pathname === s.prefix || pathname.startsWith(`${s.prefix}/`))
  return (
    <nav aria-label={t('nav.trail')} className={className}>
      <ol className="flex items-center gap-1.5 text-[13px] text-ink-3">
        <li>
          <Link to="/" className="flex items-center gap-1.5 rounded hover:text-ink" aria-current={pathname === '/' ? 'page' : undefined}>
            <House className="size-4" aria-hidden />
            {pathname === '/' ? <span className="font-medium text-ink">{t('nav.dashboard')}</span> : t('nav.home')}
          </Link>
        </li>
        {section?.group && (
          <li className="flex items-center gap-1.5">
            <ChevronRight className="size-3.5" aria-hidden />
            {t(section.group)}
          </li>
        )}
        {section && (
          <li className="flex items-center gap-1.5">
            <ChevronRight className="size-3.5" aria-hidden />
            <Link to={section.to} className="font-medium text-ink hover:underline" aria-current={pathname === section.to ? 'page' : undefined}>
              {t(section.label)}
            </Link>
          </li>
        )}
      </ol>
    </nav>
  )
}
