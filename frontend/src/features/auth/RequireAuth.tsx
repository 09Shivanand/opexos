import { useQuery } from '@tanstack/react-query'
import { useEffect, type ReactNode } from 'react'
import { Navigate, useLocation, useParams } from 'react-router-dom'
import { api } from '@/lib/api'
import type { Session } from '@/lib/types'
import { isWorkspaceSlug } from '@/lib/ws'
import { isExpired, useSessionStore } from '@/stores/session'
import { queryClient } from '@/lib/query'
import { Button } from '@/components/ui/button'
import { EmptyState, LoadingState } from '@/components/ui/states'

/**
 * Guards routes and refreshes the session (permissions may have changed server-side).
 * Workspace routes live under /{workspace}; the signed-in workspace must match the URL.
 */
export function RequireAuth({ children, platform }: { children: ReactNode; platform?: boolean }) {
  const { token, expiresAt, session, refresh, signOut, signedOut } = useSessionStore()
  const { workspace } = useParams()
  const location = useLocation()
  const valid = !!token && !isExpired(expiresAt)

  const me = useQuery({
    queryKey: ['session'],
    queryFn: async () => (await api.get<Session>('/auth/me')).data,
    enabled: valid,
    staleTime: 60_000,
  })

  useEffect(() => {
    if (me.data) refresh(me.data)
  }, [me.data, refresh])

  useEffect(() => {
    if (token && !valid) signOut()
  }, [token, valid, signOut])

  if (!platform && !isWorkspaceSlug(workspace)) {
    return <EmptyState title="Page not found" description="The address may be mistyped, or the page has moved." />
  }
  const loginPath = platform ? '/login' : `/${workspace}/login`
  if (!valid) return <Navigate to={loginPath} replace state={signedOut ? null : { from: location.pathname + location.search }} />
  if (!session) return <LoadingState label="Loading your workspace" />

  const isPlatform = session.user.is_platform_admin
  if (platform && !isPlatform) return <Navigate to={session.tenant ? `/${session.tenant.slug}` : '/login'} replace />
  if (!platform && isPlatform) return <Navigate to="/platform/tenants" replace />

  if (!platform && session.tenant && session.tenant.slug !== workspace) {
    const switchWorkspace = () => {
      signOut(true)
      queryClient.clear()
    }
    return (
      <div className="flex min-h-screen items-center justify-center bg-canvas p-6">
        <EmptyState
          title={`You are signed in to ${session.tenant.name}`}
          description={`This address belongs to the “${workspace}” workspace. Sign in there with an account of that workspace, or go back to ${session.tenant.name}.`}
          action={
            <div className="flex flex-wrap justify-center gap-2">
              <Button variant="secondary" onClick={() => (window.location.href = `/${session.tenant!.slug}`)}>Back to {session.tenant.name}</Button>
              <Button onClick={switchWorkspace}>Sign in to {workspace}</Button>
            </div>
          }
        />
      </div>
    )
  }

  return <>{children}</>
}

/** "/" sends people to their workspace (or the platform console, or sign-in). */
export function RootRedirect() {
  const { token, expiresAt, session, workspace } = useSessionStore()
  if (!token || isExpired(expiresAt) || !session) return <Navigate to={workspace ? `/${workspace}/login` : '/login'} replace />
  if (session.user.is_platform_admin) return <Navigate to="/platform/tenants" replace />
  return <Navigate to={`/${session.tenant?.slug ?? workspace}`} replace />
}
