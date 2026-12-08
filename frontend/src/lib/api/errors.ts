import { t } from '@/i18n'

/** Erreur normalisée RFC 9457 renvoyée par l'API (CDC §5.4). */
export interface ProblemDetails {
  type?: string
  title: string
  status: number
  detail?: string
  errors?: Record<string, string[]>
}

export class ApiError extends Error {
  readonly status: number
  readonly problem: ProblemDetails

  constructor(problem: ProblemDetails) {
    super(problem.detail ?? problem.title)
    this.name = 'ApiError'
    this.status = problem.status
    this.problem = problem
  }

  get fieldErrors(): Record<string, string[]> {
    return this.problem.errors ?? {}
  }

  get isUnauthenticated() {
    return this.status === 401
  }
  get isForbidden() {
    return this.status === 403
  }
  get isValidation() {
    return this.status === 422
  }
}

export function isApiError(e: unknown): e is ApiError {
  return e instanceof ApiError
}

/** Message affichable, sans révéler l'existence d'un objet interdit (CDC §4.4 règle 6). */
export function errorMessage(e: unknown): string {
  if (isApiError(e)) {
    if (e.status === 403 || e.status === 404) return t('errors.forbidden')
    if (e.status === 429) return t('errors.tooManyRequests')
    if (e.status >= 500) return t('errors.unavailable')
    return e.problem.detail ?? e.problem.title
  }
  return t('errors.unexpected')
}
