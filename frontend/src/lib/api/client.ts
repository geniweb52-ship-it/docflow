import { t } from '@/i18n'
import { ApiError, type ProblemDetails } from './errors'

/**
 * Client HTTP unique (CDC §4.5) :
 * - session Sanctum par cookie (credentials: 'include'), jamais de jeton en localStorage ;
 * - en-tête X-XSRF-TOKEN sur les requêtes qui modifient ;
 * - 419 (CSRF expiré) : renouvelle le cookie et rejoue une fois ;
 * - 401 : émet `docflow:unauthenticated` pour renvoyer vers la connexion.
 */
export const API_BASE = '/api/v1'
const CSRF_URL = '/sanctum/csrf-cookie'
const SAFE_METHODS = new Set(['GET', 'HEAD', 'OPTIONS'])

export const UNAUTHENTICATED_EVENT = 'docflow:unauthenticated'

type Query = Record<string, string | number | boolean | null | undefined | string[]>

export interface RequestOptions {
  method?: 'GET' | 'POST' | 'PATCH' | 'PUT' | 'DELETE'
  query?: Query
  body?: unknown
  signal?: AbortSignal
  /** Ne pas émettre l'évènement 401 (ex. : chargement initial de /me). */
  silent401?: boolean
}

function readCookie(name: string): string | null {
  const match = document.cookie.split('; ').find((c) => c.startsWith(`${name}=`))
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null
}

export async function ensureCsrfCookie(force = false): Promise<void> {
  if (!force && readCookie('XSRF-TOKEN')) return
  await fetch(CSRF_URL, { credentials: 'include', headers: { Accept: 'application/json' } })
}

export function buildUrl(path: string, query?: Query): string {
  const url = new URL(API_BASE + path, window.location.origin)
  if (query) {
    for (const [k, v] of Object.entries(query)) {
      if (v === undefined || v === null || v === '') continue
      // Listes au format attendu par Laravel : type[]=a&type[]=b (une clé répétée sans [] ne garderait que la dernière valeur)
      if (Array.isArray(v)) v.forEach((item) => url.searchParams.append(`${k}[]`, item))
      else url.searchParams.set(k, String(v))
    }
  }
  return url.pathname + url.search
}

async function toProblem(res: Response): Promise<ProblemDetails> {
  try {
    const data = (await res.json()) as Partial<ProblemDetails> & { message?: string }
    return {
      type: data.type,
      title: data.title ?? data.message ?? res.statusText,
      status: data.status ?? res.status,
      detail: data.detail ?? data.message,
      errors: data.errors,
    }
  } catch {
    return { title: res.statusText || t('errors.generic'), status: res.status }
  }
}

export async function apiRequest<T>(path: string, opts: RequestOptions = {}, retried = false): Promise<T> {
  const method = opts.method ?? 'GET'
  const headers: Record<string, string> = {
    Accept: 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  }
  let body: BodyInit | undefined

  if (!SAFE_METHODS.has(method)) {
    await ensureCsrfCookie()
    const token = readCookie('XSRF-TOKEN')
    if (token) headers['X-XSRF-TOKEN'] = token
  }
  if (opts.body instanceof FormData) {
    body = opts.body
  } else if (opts.body !== undefined) {
    headers['Content-Type'] = 'application/json'
    body = JSON.stringify(opts.body)
  }

  const res = await fetch(buildUrl(path, opts.query), {
    method,
    headers,
    body,
    credentials: 'include',
    signal: opts.signal,
  })

  if (res.status === 419 && !retried) {
    await ensureCsrfCookie(true)
    return apiRequest<T>(path, opts, true)
  }

  if (!res.ok) {
    const problem = await toProblem(res)
    if (res.status === 401 && !opts.silent401) {
      window.dispatchEvent(new CustomEvent(UNAUTHENTICATED_EVENT))
    }
    throw new ApiError(problem)
  }

  if (res.status === 204) return undefined as T
  return (await res.json()) as T
}

export const api = {
  get: <T>(path: string, query?: Query, signal?: AbortSignal) => apiRequest<T>(path, { query, signal }),
  post: <T>(path: string, body?: unknown) => apiRequest<T>(path, { method: 'POST', body }),
  patch: <T>(path: string, body?: unknown) => apiRequest<T>(path, { method: 'PATCH', body }),
  delete: <T>(path: string) => apiRequest<T>(path, { method: 'DELETE' }),
}
