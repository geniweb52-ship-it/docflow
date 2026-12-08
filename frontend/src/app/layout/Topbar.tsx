import { Menu, ScanLine } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Button } from '@/components/ui/button'
import { useCan } from '@/features/auth/api'
import { GlobalSearch } from './GlobalSearch'
import { Notifications } from './Notifications'
import { SectionTrail } from './SectionTrail'

/** Barre supérieure : menu et recherche sur mobile ; scan et notifications partout. */
export function Topbar({ onOpenMenu }: { onOpenMenu: () => void }) {
  const { t } = useTranslation()
  const canSearch = useCan('search.use')

  return (
    <header className="sticky top-0 z-30 flex h-14 items-center gap-2 border-b border-line bg-paper px-4 sm:px-7 lg:px-10">
      <Button variant="ghost" size="icon" className="lg:hidden" onClick={onOpenMenu} aria-label={t('nav.openMenu')}>
        <Menu className="size-5" />
      </Button>

      {canSearch && <GlobalSearch className="max-w-xl flex-1 lg:hidden" />}
      <SectionTrail className="hidden min-w-0 lg:block" />

      <div className="ml-auto flex items-center gap-1">
        <Button variant="ghost" size="sm" asChild className="hidden sm:inline-flex">
          <Link to="/scan">
            <ScanLine />
            {t('topbar.scan')}
          </Link>
        </Button>
        <Notifications />
      </div>
    </header>
  )
}
