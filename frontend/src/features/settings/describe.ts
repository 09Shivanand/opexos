import type { AuditLog } from '@/lib/types'

/** Human wording for an audit event code ("org_unit.updated" → "Org unit changed"). */
export function describeAuditEvent(log: AuditLog): string {
  const [subject, action] = log.event.split('.')
  const verbs: Record<string, string> = { created: 'created', updated: 'changed', deleted: 'deleted', login: 'signed in', logout: 'signed out', logout_all: 'signed out on all devices', login_failed: 'failed to sign in', roles_changed: 'roles changed', permissions_changed: 'permissions changed', provisioned: 'provisioned' }
  const noun = (subject ?? '').replace(/_/g, ' ')
  return `${noun.charAt(0).toUpperCase()}${noun.slice(1)} ${verbs[action ?? ''] ?? action}`
}

