import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { api, buildUrl, UNAUTHENTICATED_EVENT } from '@/lib/api/client'
import { ApiError, errorMessage } from '@/lib/api/errors'

const json = (status: number, body: unknown) =>
  new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })

describe('client API', () => {
  const fetchMock = vi.fn()
  beforeEach(() => {
    vi.stubGlobal('fetch', fetchMock)
    document.cookie = 'XSRF-TOKEN=abc%3D; path=/'
  })
  afterEach(() => {
    fetchMock.mockReset()
    vi.unstubAllGlobals()
  })

  it('construit les paramètres de requête, y compris les listes', () => {
    expect(buildUrl('/search', { q: 'contrat', type: ['contrat', 'facture'], from: '', page: 2 })).toBe(
      '/api/v1/search?q=contrat&type%5B%5D=contrat&type%5B%5D=facture&page=2',
    )
  })

  it('envoie les cookies et le jeton CSRF sur une modification', async () => {
    fetchMock.mockResolvedValueOnce(json(201, { ok: true }))
    await api.post('/movements', { a: 1 })
    const [, init] = fetchMock.mock.calls[0]!
    expect(init.credentials).toBe('include')
    expect(init.headers['X-XSRF-TOKEN']).toBe('abc=')
  })

  it('renouvelle le CSRF et rejoue une fois sur 419', async () => {
    fetchMock
      .mockResolvedValueOnce(json(419, { title: 'CSRF' }))
      .mockResolvedValueOnce(new Response(null, { status: 204 })) // /sanctum/csrf-cookie
      .mockResolvedValueOnce(json(200, { ok: true }))
    await expect(api.post('/movements', {})).resolves.toEqual({ ok: true })
    expect(fetchMock).toHaveBeenCalledTimes(3)
    expect(fetchMock.mock.calls[1]![0]).toBe('/sanctum/csrf-cookie')
  })

  it('normalise les erreurs 422 RFC 9457 champ par champ', async () => {
    fetchMock.mockResolvedValueOnce(json(422, { title: 'Données invalides', status: 422, errors: { reason: ['Trop court'] } }))
    const err = await api.post('/loans', {}).catch((e) => e)
    expect(err).toBeInstanceOf(ApiError)
    expect((err as ApiError).fieldErrors.reason).toEqual(['Trop court'])
  })

  it('émet un évènement sur 401', async () => {
    const listener = vi.fn()
    window.addEventListener(UNAUTHENTICATED_EVENT, listener)
    fetchMock.mockResolvedValueOnce(json(401, { title: 'Non authentifié' }))
    await api.get('/boxes').catch(() => undefined)
    expect(listener).toHaveBeenCalledOnce()
    window.removeEventListener(UNAUTHENTICATED_EVENT, listener)
  })

  it('ne révèle pas l’existence d’un objet sur 403/404', () => {
    expect(errorMessage(new ApiError({ title: 'Not found', status: 404 }))).toBe('Accès non autorisé.')
    expect(errorMessage(new ApiError({ title: 'Forbidden', status: 403 }))).toBe('Accès non autorisé.')
  })
})
