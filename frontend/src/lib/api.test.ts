import { afterEach, describe, expect, it, vi } from 'vitest'
import { useSessionStore } from '@/stores/session'
import { api, ApiError } from './api'

function mockFetch(status: number, body: unknown) {
  const fn = vi.fn().mockResolvedValue(new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } }))
  vi.stubGlobal('fetch', fn)
  return fn
}

describe('api client', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    useSessionStore.setState({ token: null, expiresAt: null, workspace: null, session: null })
  })

  it('sends the bearer token and workspace header', async () => {
    useSessionStore.setState({ token: 'abc', workspace: 'demo-paper' })
    const fetch = mockFetch(200, { data: { ok: true }, meta: {}, message: null })

    const res = await api.get<{ ok: boolean }>('/organizations', { page: 2, q: '' })

    expect(res.data.ok).toBe(true)
    const [url, init] = fetch.mock.calls[0]!
    expect(String(url)).toContain('/api/v1/organizations?page=2')
    expect(String(url)).not.toContain('q=')
    expect(init.headers.Authorization).toBe('Bearer abc')
    expect(init.headers['X-Tenant']).toBe('demo-paper')
    expect(init.credentials).toBe('omit')
  })

  it('maps the error envelope to ApiError with field details', async () => {
    mockFetch(422, { data: null, message: 'The given data was invalid.', error: { code: 'validation_failed', status: 422, details: { code: ['Taken.'] }, request_id: 'r1' } })

    const err = await api.post('/organizations', {}).catch((e) => e)

    expect(err).toBeInstanceOf(ApiError)
    expect(err.code).toBe('validation_failed')
    expect(err.field('code')).toBe('Taken.')
    expect(err.requestId).toBe('r1')
  })

  it('ends the session when the token is rejected', async () => {
    useSessionStore.setState({ token: 'expired', workspace: 'acme' })
    mockFetch(401, { data: null, message: 'Authentication is required.', error: { code: 'unauthenticated', status: 401 } })

    await expect(api.get('/auth/me')).rejects.toMatchObject({ status: 401 })
    expect(useSessionStore.getState().token).toBeNull()
    expect(useSessionStore.getState().workspace).toBe('acme')
  })

  it('reports network failures in plain words', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')))

    await expect(api.get('/x')).rejects.toMatchObject({ code: 'network_error', status: 0 })
  })
})
