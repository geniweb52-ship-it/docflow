import { queryOptions } from '@tanstack/react-query'
import { api } from '@/lib/api/client'
import type { Location } from '@/lib/api/types'

export const locationsQuery = queryOptions({
  queryKey: ['locations'],
  queryFn: ({ signal }) => api.get<{ data: Location[] }>('/locations', undefined, signal).then((r) => r.data),
  staleTime: 60_000,
})

export const LOCATION_TYPE_LABELS: Record<Location['type'], string> = {
  site: 'Site',
  local: 'Local',
  zone: 'Zone',
  rayonnage: 'Rayonnage',
  travee: 'Travée',
  tablette: 'Tablette',
}

export const CHILD_TYPE: Partial<Record<Location['type'], Location['type']>> = {
  site: 'local',
  local: 'zone',
  zone: 'rayonnage',
  rayonnage: 'travee',
  travee: 'tablette',
}

export function fillPct(l: Pick<Location, 'capacity' | 'occupied'>): number | null {
  return l.capacity ? Math.min(100, Math.round((l.occupied / l.capacity) * 100)) : null
}
