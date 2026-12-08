import { keepPreviousData, queryOptions } from '@tanstack/react-query'
import { api } from '@/lib/api/client'
import type { SearchResponse } from '@/lib/api/types'

export const FACETS = ['type', 'service', 'support', 'confidentiality', 'status', 'location', 'author'] as const
export type FacetKey = (typeof FACETS)[number]

export interface SearchParams {
  q: string
  type: string[]
  service: string[]
  support: string[]
  confidentiality: string[]
  status: string[]
  location: string[]
  author: string[]
  from: string
  to: string
  ocr: boolean
  sort: string
  page: number
}

export function readSearchParams(sp: URLSearchParams): SearchParams {
  return {
    q: sp.get('q') ?? '',
    type: sp.getAll('type'),
    service: sp.getAll('service'),
    support: sp.getAll('support'),
    confidentiality: sp.getAll('confidentiality'),
    status: sp.getAll('status'),
    location: sp.getAll('location'),
    author: sp.getAll('author'),
    from: sp.get('from') ?? '',
    to: sp.get('to') ?? '',
    ocr: sp.get('ocr') === '1',
    sort: sp.get('sort') ?? 'pertinence',
    page: Math.max(1, Number(sp.get('page')) || 1),
  }
}

export function writeSearchParams(p: SearchParams): URLSearchParams {
  const sp = new URLSearchParams()
  if (p.q) sp.set('q', p.q)
  for (const f of FACETS) p[f].forEach((v) => sp.append(f, v))
  if (p.from) sp.set('from', p.from)
  if (p.to) sp.set('to', p.to)
  if (p.ocr) sp.set('ocr', '1')
  if (p.sort !== 'pertinence') sp.set('sort', p.sort)
  if (p.page > 1) sp.set('page', String(p.page))
  return sp
}

export const searchQuery = (p: SearchParams) =>
  queryOptions({
    queryKey: ['search', p],
    queryFn: ({ signal }) =>
      api.get<SearchResponse>(
        '/search',
        { ...p, ocr: p.ocr ? 1 : undefined, sort: p.sort === 'pertinence' ? undefined : p.sort, per_page: 5 },
        signal,
      ),
    placeholderData: keepPreviousData,
  })
