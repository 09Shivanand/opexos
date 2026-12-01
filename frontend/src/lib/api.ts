import { useSessionStore } from '@/stores/session'

/** Machine-readable API error (backend envelope `error`). */
export class ApiError extends Error {
  readonly code: string
  readonly status: number
  readonly details: Record<string, string[]> | null
  readonly requestId: string | null

  constructor(status: number, code: string, message: string, details: Record<string, string[]> | null, requestId: string | null) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.code = code
    this.details = details
    this.requestId = requestId
  }

  /** First validation message for a field, if any. */
  field(name: string): string | undefined {
    return this.details?.[name]?.[0]
  }
}

const BASE = (import.meta.env.VITE_API_BASE_URL as string | undefined) ?? ''

type Query = Record<string, string | number | boolean | null | undefined>

function buildUrl(path: string, query?: Query): string {
  const url = new URL(`${BASE}/api/v1${path}`, window.location.origin)
  for (const [k, v] of Object.entries(query ?? {})) {
    if (v !== undefined && v !== null && v !== '') url.searchParams.set(k, String(v))
  }
  return url.toString()
}

export interface Envelope<T> {
  data: T
  meta: Record<string, unknown>
  message: string | null
}

async function request<T>(method: string, path: string, opts: { body?: unknown; query?: Query; workspace?: string | null } = {}): Promise<Envelope<T>> {
  const { token, workspace } = useSessionStore.getState()
  const headers: Record<string, string> = { Accept: 'application/json' }
  if (opts.body !== undefined) headers['Content-Type'] = 'application/json'
  if (token) headers.Authorization = `Bearer ${token}`
  const ws = opts.workspace !== undefined ? opts.workspace : workspace
  if (ws) headers['X-Tenant'] = ws

  let response: Response
  try {
    response = await fetch(buildUrl(path, opts.query), {
      method,
      headers,
      body: opts.body !== undefined ? JSON.stringify(opts.body) : undefined,
      credentials: 'omit',
    })
  } catch {
    throw new ApiError(0, 'network_error', 'Cannot reach the server. Check your connection and try again.', null, null)
  }

  const payload = await response.json().catch(() => null)

  if (!response.ok) {
    const err = payload?.error
    // An expired or revoked token ends the session everywhere in the app.
    if (response.status === 401 && token) useSessionStore.getState().signOut()
    throw new ApiError(
      response.status,
      err?.code ?? 'http_error',
      payload?.message ?? `Request failed (${response.status}).`,
      err?.details ?? null,
      err?.request_id ?? response.headers.get('X-Request-Id'),
    )
  }

  return payload as Envelope<T>
}

function authHeaders(): Record<string, string> {
  const { token, workspace } = useSessionStore.getState()
  const h: Record<string, string> = { Accept: 'application/json' }
  if (token) h.Authorization = `Bearer ${token}`
  if (workspace) h['X-Tenant'] = workspace
  return h
}

async function fail(response: Response): Promise<never> {
  const payload = await response.json().catch(() => null)
  throw new ApiError(response.status, payload?.error?.code ?? 'http_error', payload?.message ?? `Request failed (${response.status}).`, payload?.error?.details ?? null, payload?.error?.request_id ?? null)
}

/** Fetch a file the API streams (CSV export) and save it in the browser. */
async function download(path: string, query: Query | undefined, fileName: string): Promise<void> {
  const response = await fetch(buildUrl(path, query), { headers: { ...authHeaders(), Accept: 'text/csv,application/octet-stream,*/*' } })
  if (!response.ok) await fail(response)
  const blob = await response.blob()
  const url = URL.createObjectURL(blob)
  const a = document.createElement('a')
  a.href = url
  a.download = fileName
  a.click()
  URL.revokeObjectURL(url)
}

/** Multipart POST (attachments, evidence files). */
async function upload<T>(path: string, form: FormData): Promise<Envelope<T>> {
  const response = await fetch(buildUrl(path), { method: 'POST', headers: authHeaders(), body: form })
  if (!response.ok) await fail(response)
  return (await response.json()) as Envelope<T>
}

export const api = {
  download,
  upload,
  get: <T>(path: string, query?: Query) => request<T>('GET', path, { query }),
  post: <T>(path: string, body?: unknown, opts?: { workspace?: string | null }) => request<T>('POST', path, { body: body ?? {}, ...opts }),
  patch: <T>(path: string, body: unknown) => request<T>('PATCH', path, { body }),
  put: <T>(path: string, body: unknown) => request<T>('PUT', path, { body }),
  delete: <T = null>(path: string) => request<T>('DELETE', path),
}
