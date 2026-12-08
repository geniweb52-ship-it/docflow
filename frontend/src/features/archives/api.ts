import { queryOptions } from '@tanstack/react-query'
import { api } from '@/lib/api/client'
import type { Box, Movement, MovementInput, ScanResolution } from '@/lib/api/types'

export const boxQuery = (id: string) =>
  queryOptions({
    queryKey: ['boxes', id],
    queryFn: ({ signal }) => api.get<{ data: Box }>(`/boxes/${encodeURIComponent(id)}`, undefined, signal).then((r) => r.data),
  })

export const movementsQuery = queryOptions({
  queryKey: ['movements'],
  queryFn: ({ signal }) => api.get<{ data: Movement[] }>('/movements', { sort: '-moved_at' }, signal).then((r) => r.data),
})

export function resolveScan(code: string) {
  return api.get<{ data: ScanResolution }>(`/scan/${encodeURIComponent(code)}`).then((r) => r.data)
}

export function createMovement(input: MovementInput) {
  return api.post<{ data: Movement }>('/movements', input).then((r) => r.data)
}

export function requestLoan(input: { box_id?: string; folder_id?: string; reason: string; due_at: string }) {
  return api.post<{ data: { id: string; reference: string } }>('/loans', input).then((r) => r.data)
}

export const boxLabelUrl = (id: string) => `/api/v1/boxes/${encodeURIComponent(id)}/label.pdf`
export const boxQrUrl = (id: string) => `/api/v1/boxes/${encodeURIComponent(id)}/qr.svg`

export const scanHref = (r: ScanResolution) =>
  r.type === 'box' ? `/archives/boites/${r.id}` : r.type === 'folder' ? `/archives/dossiers/${r.id}` : `/archives/emplacements?focus=${r.id}`
