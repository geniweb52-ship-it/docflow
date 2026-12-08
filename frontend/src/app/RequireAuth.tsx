import { useQueryClient } from '@tanstack/react-query'
import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import { Navigate, Outlet, useLocation, useNavigate } from 'react-router'
import { ErrorState, Loading } from '@/components/QueryState'
import { mustEnrolMfa, useMe } from '@/features/auth/api'
import { UNAUTHENTICATED_EVENT } from '@/lib/api/client'
import { isApiError } from '@/lib/api/errors'
import type { Permission } from '@/lib/api/types'
import { AppLayout } from './layout/AppLayout'

/** Garde d'authentification : charge /me avant d'afficher les routes enfants. */
export function RequireAuth() {
  const location = useLocation()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const me = useMe()

  // Toute réponse 401 (session expirée) renvoie vers la connexion (CDC §4.4 règle 6)
  useEffect(() => {
    function onUnauthenticated() {
      queryClient.clear()
      const next = window.location.pathname + window.location.search
      navigate(`/login?next=${encodeURIComponent(next)}`, { replace: true })
    }
    window.addEventListener(UNAUTHENTICATED_EVENT, onUnauthenticated)
    return () => window.removeEventListener(UNAUTHENTICATED_EVENT, onUnauthenticated)
  }, [navigate, queryClient])

  if (me.isPending) return <Loading />
  if (me.isError) {
    if (isApiError(me.error) && me.error.status === 401) {
      const next = location.pathname + location.search
      return <Navigate to={`/login${next !== '/' ? `?next=${encodeURIComponent(next)}` : ''}`} replace />
    }
    return <ErrorState error={me.error} onRetry={() => void me.refetch()} />
  }
  // MFA obligatoire pour ce rôle mais pas encore activé : l'API ne sert que le profil (CDC §6.1)
  if (mustEnrolMfa(me.data) && location.pathname !== '/profil') return <Navigate to="/profil" replace />
  return <Outlet />
}

/** Mise en page principale (barre latérale, barre supérieure). */
export function LayoutRoute() {
  const { data } = useMe()
  return data ? <AppLayout me={data} /> : null
}

/** Garde de route par permission (affichage) — l'API reste seule juge. */
export function RequirePermission({ permission, children }: { permission: Permission; children: React.ReactNode }) {
  const { t } = useTranslation()
  const { data } = useMe()
  if (!data?.permissions.includes(permission)) {
    return (
      <div role="alert" className="py-20 text-center text-sm text-ink-2">
        {t('common.forbidden')}
      </div>
    )
  }
  return <>{children}</>
}
