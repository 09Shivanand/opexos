import { useState, type FormEvent } from 'react'
import { Link, Navigate, useLocation, useParams } from 'react-router-dom'
import { LogoMark } from '@/components/Logo'
import { api, ApiError } from '@/lib/api'
import type { LoginResult } from '@/lib/types'
import { isExpired, useSessionStore } from '@/stores/session'
import { Button } from '@/components/ui/button'
import { Field } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { FormError } from '@/components/ui/states'
import { workspaceFromHost } from './workspace'
import { isWorkspaceSlug } from '@/lib/ws'

export function LoginPage() {
  const { token, expiresAt, workspace: lastWorkspace, session, signIn } = useSessionStore()
  const { workspace: pathWorkspace } = useParams()
  // The workspace comes from the address (opexos.app/acme or acme.opexos.app) when present.
  const hostWorkspace = (isWorkspaceSlug(pathWorkspace) ? pathWorkspace : null) ?? workspaceFromHost()
  const [platformMode, setPlatformMode] = useState(false)
  const [workspace, setWorkspace] = useState(hostWorkspace ?? lastWorkspace ?? '')
  const [email, setEmail] = useState('')
  const [password, setPassword] = useState('')
  const [error, setError] = useState<ApiError | null>(null)
  const [busy, setBusy] = useState(false)
  const location = useLocation()
  const from = (location.state as { from?: string } | null)?.from

  // Once signed in (including right after submit) go where the user belongs.
  if (token && !isExpired(expiresAt) && session) {
    if (session.user.is_platform_admin) return <Navigate to="/platform/tenants" replace />
    const home = `/${session.tenant?.slug ?? ''}`
    return <Navigate to={from && from.startsWith(home) ? from : home} replace />
  }

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    setBusy(true)
    setError(null)
    const ws = platformMode ? null : (hostWorkspace ?? workspace).trim().toLowerCase()
    try {
      const { data } = await api.post<LoginResult>('/auth/login', { email, password, device_name: 'web' }, { workspace: ws })
      signIn(ws, data)
    } catch (err) {
      setError(err instanceof ApiError ? err : new ApiError(0, 'unknown', 'Sign-in failed.', null, null))
    } finally {
      setBusy(false)
    }
  }

  const fieldError = (name: string) => (error?.code === 'validation_failed' ? error.field(name) : undefined)

  return (
    <div className="flex min-h-screen flex-col items-center justify-center bg-canvas px-4 py-10">
      <div className="w-full max-w-sm">
        <div className="mb-8 flex items-center gap-2.5">
          <LogoMark className="size-9" />
          <div>
            <p className="text-xl font-semibold tracking-tight text-ink">OpExOS</p>
            <p className="text-sm text-ink-muted">Measure, improve and sustain operations</p>
          </div>
        </div>

        <form onSubmit={submit} className="rounded-xl border border-line bg-surface p-6" noValidate>
          <h1 className="mb-1 text-xl font-semibold text-ink">{platformMode ? 'Platform sign-in' : 'Sign in to your workspace'}</h1>
          <p className="mb-5 text-sm text-ink-muted">
            {platformMode ? 'For OpExOS platform administrators only.' : 'Use the account your workspace administrator created for you.'}
          </p>

          {error && error.code !== 'validation_failed' ? <FormError error={error} /> : null}

          <div className="flex flex-col gap-4">
            {!platformMode && hostWorkspace ? (
              <p className="text-sm text-ink-secondary">
                Workspace <span className="font-medium text-ink">{hostWorkspace}</span>
                {pathWorkspace ? <> · <Link to="/login" className="text-primary underline underline-offset-2 hover:text-primary-strong">use another</Link></> : null}
              </p>
            ) : null}
            {!platformMode && !hostWorkspace ? (
              <Field label="Workspace" hint="The short name of your organization’s workspace, e.g. demo-paper." error={fieldError('workspace')}>
                <Input value={workspace} onChange={(e) => setWorkspace(e.target.value)} autoComplete="organization" autoCapitalize="none" spellCheck={false} required />
              </Field>
            ) : null}
            <Field label="Email" error={fieldError('email')}>
              <Input type="email" value={email} onChange={(e) => setEmail(e.target.value)} autoComplete="username" required autoFocus />
            </Field>
            <Field label="Password" error={fieldError('password')}>
              <Input type="password" value={password} onChange={(e) => setPassword(e.target.value)} autoComplete="current-password" required />
            </Field>
            <Button type="submit" size="lg" loading={busy} className="mt-1 w-full" disabled={!email || !password || (!platformMode && !hostWorkspace && !workspace)}>
              Sign in
            </Button>
          </div>
        </form>

        {!hostWorkspace ? (
          <button type="button" onClick={() => { setPlatformMode((m) => !m); setError(null) }} className="mt-4 text-sm text-ink-muted hover:text-ink hover:underline">
            {platformMode ? 'Sign in to a workspace instead' : 'Platform administrator sign-in'}
          </button>
        ) : null}
      </div>
    </div>
  )
}
