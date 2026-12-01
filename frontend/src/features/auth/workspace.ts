/**
 * Workspace from the host name when VITE_TENANCY_BASE_DOMAIN is configured
 * (acme.opexos.com → "acme"). The domain is configuration, never code.
 */
export function workspaceFromHost(host = window.location.hostname, base = (import.meta.env.VITE_TENANCY_BASE_DOMAIN as string | undefined) ?? ''): string | null {
  const domain = base.replace(/^\.+|\.+$/g, '').toLowerCase()
  const h = host.toLowerCase()
  if (!domain || !h.endsWith(`.${domain}`)) return null
  const sub = h.slice(0, -(domain.length + 1))
  if (!sub || sub.includes('.') || ['app', 'api', 'www', 'admin', 'platform'].includes(sub)) return null
  return sub
}
