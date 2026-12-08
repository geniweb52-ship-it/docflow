import type { ReactNode } from 'react'
import { useCan } from '@/features/auth/api'
import type { Permission } from '@/lib/api/types'

/** Masque un élément si la permission manque. Ne protège rien : l'API refuse (CDC §4). */
export function PermissionGate({
  permission,
  children,
  fallback = null,
}: {
  permission: Permission | Permission[]
  children: ReactNode
  fallback?: ReactNode
}) {
  return useCan(permission) ? <>{children}</> : <>{fallback}</>
}
