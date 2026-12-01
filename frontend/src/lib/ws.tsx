import { forwardRef, useCallback, type ComponentProps } from 'react'
import { Link, NavLink, useNavigate, useParams, type NavigateOptions } from 'react-router-dom'
import { useSessionStore } from '@/stores/session'

/**
 * Path-based workspaces: every workspace page lives under /{workspace-slug}/…
 * (e.g. opexos.app/acme-paper/studies). The slug in the URL selects the workspace the
 * API calls go to (X-Tenant); the server still checks the token belongs to it.
 */

/** Route segments that can never be a workspace slug. */
export const RESERVED_SEGMENTS = ['login', 'platform', 'api', 'health', 'assets', 'w', 'invite', 'reset-password']

export function isWorkspaceSlug(segment: string | undefined): segment is string {
  return !!segment && /^[a-z0-9][a-z0-9-]{1,62}$/.test(segment) && !RESERVED_SEGMENTS.includes(segment)
}

export function useWorkspaceSlug(): string {
  const { workspace } = useParams()
  const fallback = useSessionStore((s) => s.workspace)
  return workspace ?? fallback ?? ''
}

/** Prefix an app path ("/studies/1") with the current workspace ("/acme/studies/1"). */
export function wsPath(slug: string, path: string): string {
  if (/^https?:\/\//.test(path)) return path
  const clean = path === '/' || path === '' ? '' : path.startsWith('/') ? path : `/${path}`
  return `/${slug}${clean}`
}

export function useWsPath(): (path: string) => string {
  const slug = useWorkspaceSlug()
  return useCallback((path: string) => wsPath(slug, path), [slug])
}

export function useWsNavigate(): (path: string, opts?: NavigateOptions) => void {
  const navigate = useNavigate()
  const to = useWsPath()
  return useCallback((path: string, opts?: NavigateOptions) => navigate(to(path), opts), [navigate, to])
}

type LinkProps = ComponentProps<typeof Link> & { to: string }

/** Link to a page of the current workspace; `to` is the workspace-relative path. */
export const WsLink = forwardRef<HTMLAnchorElement, LinkProps>(({ to, ...props }, ref) => {
  const path = useWsPath()
  return <Link ref={ref} to={path(to)} {...props} />
})
WsLink.displayName = 'WsLink'

type NavLinkProps = ComponentProps<typeof NavLink> & { to: string }

export const WsNavLink = forwardRef<HTMLAnchorElement, NavLinkProps>(({ to, ...props }, ref) => {
  const path = useWsPath()
  return <NavLink ref={ref} to={path(to)} {...props} />
})
WsNavLink.displayName = 'WsNavLink'
