import * as DialogPrimitive from '@radix-ui/react-dialog'
import { useQueryClient } from '@tanstack/react-query'
import { ScanLine } from 'lucide-react'
import { Suspense, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, Outlet, useLocation, useNavigate } from 'react-router'
import { Loading } from '@/components/QueryState'
import { logout } from '@/features/auth/api'
import type { Me } from '@/lib/api/types'
import { cn } from '@/lib/utils'
import { Sidebar } from './Sidebar'
import { Topbar } from './Topbar'

const COLLAPSE_KEY = 'docflow.sidebar.collapsed' // préférence d'affichage uniquement (CDC §4.4 règle 5)

export function AppLayout({ me }: { me: Me }) {
  const { t } = useTranslation()
  const location = useLocation()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const [drawerOpen, setDrawerOpen] = useState(false)
  const [collapsed, setCollapsed] = useState(() => localStorage.getItem(COLLAPSE_KEY) === '1')

  function toggleCollapse() {
    setCollapsed((c) => {
      localStorage.setItem(COLLAPSE_KEY, c ? '0' : '1')
      return !c
    })
  }

  async function handleLogout() {
    try {
      await logout()
    } finally {
      queryClient.clear()
      navigate('/login', { replace: true })
    }
  }

  const onArchivePage = location.pathname.startsWith('/archives')

  return (
    <div className="min-h-dvh lg:flex">
      <a
        href="#contenu"
        className="sr-only z-50 rounded bg-brand px-3 py-2 text-white focus:not-sr-only focus:fixed focus:top-2 focus:left-2"
      >
        {t('nav.skipToContent')}
      </a>

      {/* Barre latérale (bureau) */}
      <aside
        className={cn(
          'sticky top-0 hidden h-dvh shrink-0 border-r border-line transition-[width] lg:block',
          collapsed ? 'w-[4.5rem]' : 'w-[232px]',
        )}
      >
        <Sidebar me={me} collapsed={collapsed} onToggleCollapse={toggleCollapse} onLogout={handleLogout} />
      </aside>

      {/* Tiroir (mobile / tablette) */}
      <DialogPrimitive.Root open={drawerOpen} onOpenChange={setDrawerOpen}>
        <DialogPrimitive.Portal>
          <DialogPrimitive.Overlay className="fixed inset-0 z-40 bg-ink/30 lg:hidden" />
          <DialogPrimitive.Content className="fixed inset-y-0 left-0 z-50 w-[264px] max-w-[85vw] border-r border-line shadow-overlay lg:hidden">
            <DialogPrimitive.Title className="sr-only">{t('nav.openMenu')}</DialogPrimitive.Title>
            <DialogPrimitive.Description className="sr-only">{t('nav.main')}</DialogPrimitive.Description>
            <Sidebar me={me} onNavigate={() => setDrawerOpen(false)} onLogout={handleLogout} />
          </DialogPrimitive.Content>
        </DialogPrimitive.Portal>
      </DialogPrimitive.Root>

      <div className="flex min-w-0 flex-1 flex-col">
        <Topbar onOpenMenu={() => setDrawerOpen(true)} />
        <main id="contenu" tabIndex={-1} className="flex-1 px-4 py-6 pb-24 outline-none sm:px-7 sm:pb-10 lg:px-10 lg:py-8">
          <Suspense fallback={<Loading />}>
            <Outlet />
          </Suspense>
        </main>
      </div>

      {/* Bouton « Scanner » toujours visible en bas d'écran sur mobile, pages d'archives (CDC §4.1) */}
      {onArchivePage && (
        <Link
          to="/archives/mouvements/scan"
          className="fixed inset-x-4 bottom-4 z-30 flex h-12 items-center justify-center gap-2 rounded-md bg-brand font-medium text-white sm:hidden"
        >
          <ScanLine className="size-5" aria-hidden />
          {t('topbar.scan')}
        </Link>
      )}
    </div>
  )
}
