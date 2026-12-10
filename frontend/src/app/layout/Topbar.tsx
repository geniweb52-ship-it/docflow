import { Menu, ScanLine } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { initials } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { useCan, useMe } from '@/features/auth/api'
import { GlobalSearch } from './GlobalSearch'
import { Notifications } from './Notifications'

/** Barre supérieure : menu (mobile), recherche globale, scan, notifications et utilisateur. */
export function Topbar({ onOpenMenu }: { onOpenMenu: () => void }) {
  const { t } = useTranslation()
  const canSearch = useCan('search.use')
  const me = useMe().data

  return (
    <header className="sticky top-0 z-30 flex h-16 items-center gap-3 border-b border-line bg-paper-surface/85 px-4 backdrop-blur sm:px-7 lg:px-10">
      <Button variant="ghost" size="icon" className="lg:hidden" onClick={onOpenMenu} aria-label={t('nav.openMenu')}>
        <Menu className="size-5" />
      </Button>

      {canSearch && <GlobalSearch className="max-w-md flex-1" />}

      <div className="ml-auto flex items-center gap-1">
        <Button variant="ghost" size="sm" asChild className="hidden sm:inline-flex">
          <Link to="/scan">
            <ScanLine />
            {t('topbar.scan')}
          </Link>
        </Button>
        {/* Téléphone : icône seule, pour garder le scan accessible depuis toutes les pages (tableau de bord compris) */}
        <Button variant="ghost" size="icon" asChild className="sm:hidden">
          <Link to="/scan" aria-label={t('topbar.scan')} title={t('topbar.scan')}>
            <ScanLine className="size-5" />
          </Link>
        </Button>
        <Notifications />
        {me && (
          <Link to="/profil" className="ml-1 flex items-center gap-2 rounded-full py-1 pr-3 pl-1 hover:bg-paper-hover max-sm:pr-1" title={t('topbar.profile')}>
            <span className="flex size-8 items-center justify-center rounded-full bg-brand text-xs font-semibold text-white" aria-hidden>
              {initials(me.name)}
            </span>
            <span className="max-w-32 truncate text-[13px] font-medium text-ink max-sm:sr-only">{me.name.split(' ')[0]}</span>
          </Link>
        )}
      </div>
    </header>
  )
}
