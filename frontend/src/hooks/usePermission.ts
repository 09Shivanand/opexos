import { useSessionStore } from '@/stores/session'

/**
 * UI convenience only — the server re-checks every request. Hiding a button is never
 * the security boundary.
 */
export function usePermission(permission: string, organizationId?: string): boolean {
  const session = useSessionStore((s) => s.session)
  if (!session || !(permission in session.permission_scopes)) return false
  const scope = session.permission_scopes[permission]
  return scope === null || scope === undefined || !organizationId || scope.includes(organizationId)
}

export function useIsPlatformAdmin(): boolean {
  return useSessionStore((s) => !!s.session?.user.is_platform_admin)
}
