import { queryOptions, useQuery } from '@tanstack/react-query'
import { api, apiRequest, ensureCsrfCookie } from '@/lib/api/client'
import type { LoginResponse, Me, Permission } from '@/lib/api/types'

export const meQuery = queryOptions({
  queryKey: ['me'],
  queryFn: ({ signal }) => apiRequest<Me>('/me', { signal, silent401: true }),
  staleTime: 5 * 60_000,
  retry: false,
})

export function useMe() {
  return useQuery(meQuery)
}

/** Vrai si l'utilisateur courant possède la permission (affichage seulement : l'API décide). */
export function useCan(permission: Permission | Permission[] | undefined): boolean {
  const { data } = useMe()
  if (!permission) return true
  if (!data) return false
  const list = Array.isArray(permission) ? permission : [permission]
  return list.some((p) => data.permissions.includes(p))
}

export async function login(username: string, password: string) {
  await ensureCsrfCookie(true)
  return api.post<LoginResponse>('/auth/login', { username, password })
}

export function verifyMfa(code: string) {
  return api.post<void>('/auth/mfa', { code })
}

export function logout() {
  return api.post<void>('/auth/logout')
}

/** MFA imposé par un rôle mais pas encore activé : l'API ne sert que le profil (403 mfa-enrolment-required, CDC §6.1). */
export const mustEnrolMfa = (me: Pick<Me, 'mfa_required' | 'mfa_enabled'> | undefined) => !!me?.mfa_required && !me.mfa_enabled

/** Lien d'invitation reçu par courriel : { email, token } dans l'URL de /invitation. */
export interface InvitationLink {
  email: string
  token: string
}
export interface InvitationInfo {
  name: string
  username: string
  mfa_required: boolean
}

export async function checkInvitation(link: InvitationLink) {
  await ensureCsrfCookie(true)
  return api.post<{ data: InvitationInfo }>('/auth/invitation/check', link)
}

export async function acceptInvitation(link: InvitationLink, password: string, password_confirmation: string) {
  await ensureCsrfCookie()
  return api.post<void>('/auth/invitation', { ...link, password, password_confirmation })
}
