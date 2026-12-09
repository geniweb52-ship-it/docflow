import { ChevronsLeft, ChevronsRight, LogOut, Search } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link, NavLink } from 'react-router'
import type { Me } from '@/lib/api/types'
import { cn, initials } from '@/lib/utils'
import { LogoMark } from './Logo'
import { NAV } from './nav'

/** Barre latérale : logo, recherche, sections, utilisateur. Menus filtrés selon /me (CDC §4.1). */
export function Sidebar({
  me,
  collapsed = false,
  onToggleCollapse,
  onNavigate,
  onLogout,
}: {
  me: Me
  collapsed?: boolean
  onToggleCollapse?: () => void
  onNavigate?: () => void
  onLogout: () => void
}) {
  const { t } = useTranslation()
  const can = (p?: string) => !p || me.permissions.includes(p as Me['permissions'][number])
  const canSearch = can('search.use')

  return (
    <div className="flex h-full flex-col bg-nav text-nav-ink">
      <div className={cn('flex items-center gap-2.5 px-4 pt-5 pb-4', collapsed && 'justify-center px-0')}>
        <LogoMark className="size-8" />
        {!collapsed && (
          <div className="leading-tight">
            <div className="text-[15px] font-semibold tracking-[-0.01em] text-white">{t('app.name')}</div>
            <div className="text-xs text-nav-muted">{t('app.org')}</div>
          </div>
        )}
      </div>

      {canSearch &&
        collapsed && (
          <NavLink
            to="/recherche"
            title={t('nav.search')}
            className={({ isActive }) => cn('mx-auto mb-2 flex size-9 items-center justify-center rounded-md text-nav-ink hover:bg-nav-hover hover:text-white', isActive && 'bg-nav-active text-white')}
          >
            <Search className="size-4" aria-hidden />
            <span className="sr-only">{t('nav.search')}</span>
          </NavLink>
        )}

      <nav aria-label={t('nav.main')} className="flex-1 overflow-y-auto px-3 pb-4">
        {NAV.map((section, si) => {
          const items = section.items.filter((i) => can(i.permission))
          if (!items.length) return null
          return (
            <div key={si} className="mt-4 first:mt-0">
              {section.titleKey &&
                (collapsed ? (
                  <hr className="mx-2 mb-2 border-nav-line" />
                ) : (
                  <div className="eyebrow px-2.5 pb-1.5 text-nav-muted!">{t(section.titleKey)}</div>
                ))}
              <ul className="space-y-px">
                {items.map((item) => {
                  const count = item.badge ? me.counters[item.badge] : 0
                  const label = t(item.labelKey)
                  return (
                    <li key={item.to}>
                      <NavLink
                        to={item.to}
                        end={item.end}
                        onClick={onNavigate}
                        title={collapsed ? label : undefined}
                        className={({ isActive }) =>
                          cn(
                            'flex h-10 items-center gap-2.5 rounded-md px-2.5 text-sm text-nav-ink hover:bg-nav-hover hover:text-white max-lg:h-11',
                            isActive && 'bg-nav-active font-medium text-white shadow-button hover:bg-nav-active',
                            collapsed && 'justify-center px-0',
                          )
                        }
                      >
                        <item.icon className="size-4 shrink-0" aria-hidden />
                        {collapsed ? <span className="sr-only">{label}</span> : <span className="flex-1 truncate">{label}</span>}
                        {!collapsed && count > 0 && (
                          <span className="rounded-full bg-danger-soft px-1.5 text-xs font-semibold text-danger tabular-nums">
                            {count}
                            <span className="sr-only">{t('nav.overdueSuffix')}</span>
                          </span>
                        )}
                      </NavLink>
                    </li>
                  )
                })}
              </ul>
            </div>
          )
        })}
      </nav>

      {onToggleCollapse && (
        <button
          type="button"
          onClick={onToggleCollapse}
          className="mx-3 mb-2 hidden h-8 items-center justify-center rounded-md text-nav-muted hover:bg-nav-hover hover:text-white lg:flex"
          aria-label={collapsed ? t('nav.expand') : t('nav.collapse')}
          title={collapsed ? t('nav.expand') : t('nav.collapse')}
        >
          {collapsed ? <ChevronsRight className="size-4" /> : <ChevronsLeft className="size-4" />}
        </button>
      )}

      <div className={cn('flex items-center gap-2 border-t border-nav-line px-3 py-3', collapsed && 'flex-col px-0')}>
        <Link to="/profil" onClick={onNavigate} className="flex min-w-0 flex-1 items-center gap-2.5 rounded-md p-1 hover:bg-nav-hover" title={t('topbar.profile')}>
          <span className="flex size-8 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-scan to-brand text-xs font-semibold text-white" aria-hidden>
            {initials(me.name)}
          </span>
          {collapsed ? (
            <span className="sr-only">{me.name}</span>
          ) : (
            <span className="min-w-0 leading-tight">
              <span className="block truncate text-[13px] font-medium text-white">{me.name}</span>
              <span className="block truncate text-xs text-nav-muted">{me.title}</span>
            </span>
          )}
        </Link>
        <button
          type="button"
          onClick={onLogout}
          className="flex size-8 shrink-0 items-center justify-center rounded-md text-nav-muted hover:bg-nav-hover hover:text-white max-lg:size-11"
          aria-label={t('topbar.logout')}
          title={t('topbar.logout')}
        >
          <LogOut className="size-4" />
        </button>
      </div>
    </div>
  )
}
