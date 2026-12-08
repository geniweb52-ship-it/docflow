import { keepPreviousData, queryOptions } from '@tanstack/react-query'
import { api } from '@/lib/api/client'
import type { DashboardData, DashboardPeriod } from '@/lib/api/types'

export const PERIODS: { key: DashboardPeriod; label: string }[] = [
  { key: '7j', label: '7 derniers jours' },
  { key: '30j', label: '30 derniers jours' },
  { key: 'mois', label: 'Ce mois-ci' },
  { key: '90j', label: '90 derniers jours' },
]

/** Filtres du tableau de bord : période, code de service, code de type documentaire (vide : tous). */
export interface DashboardFilters {
  period: DashboardPeriod
  service?: string
  type?: string
}

/** Paramètres envoyés à l'API, sans les filtres vides. */
export const dashboardParams = ({ period, service, type }: DashboardFilters) => ({ period, service: service || undefined, type: type || undefined })

export const dashboardQuery = (filters: DashboardFilters = { period: 'mois' }) =>
  queryOptions({
    queryKey: ['reports', 'dashboard', filters.period, filters.service ?? '', filters.type ?? ''],
    queryFn: ({ signal }) => api.get<DashboardData>('/reports/dashboard', dashboardParams(filters), signal),
    refetchInterval: 60_000,
    placeholderData: keepPreviousData,
  })
