import { create } from 'zustand'
import { createJSONStorage, persist } from 'zustand/middleware'
import type { LoginResult, Session } from '@/lib/types'

/**
 * Auth session. Stored in sessionStorage (tab-scoped, cleared when the tab closes) and
 * never in localStorage — see docs/architecture/04-authentication-authorization.md.
 */
interface SessionState {
  token: string | null
  expiresAt: string | null
  /** Workspace slug the user signed in to (sent as X-Tenant). */
  workspace: string | null
  session: Session | null
  /** True after someone signed out on purpose: the next person starts at the workspace home. */
  signedOut: boolean
  signIn: (workspace: string | null, result: LoginResult) => void
  refresh: (session: Session) => void
  signOut: (explicit?: boolean) => void
}

export const useSessionStore = create<SessionState>()(
  persist(
    (set) => ({
      token: null,
      expiresAt: null,
      workspace: null,
      session: null,
      signedOut: false,
      signIn: (workspace, { token, expires_at, user, tenant, permissions, permission_scopes }) =>
        set({ token, expiresAt: expires_at, workspace, signedOut: false, session: { user, tenant, permissions, permission_scopes } }),
      refresh: (session) => set({ session }),
      signOut: (explicit = false) => set({ token: null, expiresAt: null, session: null, signedOut: explicit }),
    }),
    {
      name: 'opexos.session',
      storage: createJSONStorage(() => sessionStorage),
      // Keep the workspace across sign-outs for convenience.
      partialize: ({ token, expiresAt, workspace, session, signedOut }) => ({ token, expiresAt, workspace, session, signedOut }),
    },
  ),
)

export function isExpired(expiresAt: string | null, now = Date.now()): boolean {
  return !expiresAt || new Date(expiresAt).getTime() <= now
}
