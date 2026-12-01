import { Check, Lock, Minus } from 'lucide-react'
import { Fragment, useMemo, useState } from 'react'
import { usePermission } from '@/hooks/usePermission'
import type { Permission, Role } from '@/lib/types'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { PageHeader } from '@/components/ui/page-header'
import { ErrorState, LoadingState } from '@/components/ui/states'
import { toast } from '@/components/ui/toast'
import { usePermissions, useRoles, useSaveRolePermissions } from './api'

const MODULE_LABELS: Record<string, string> = {
  identity: 'Users & access',
  audit: 'Audit',
  configuration: 'Configuration',
  organization: 'Organization',
}

/** Role × permission matrix. One role is edited at a time to keep changes deliberate. */
export function RolesPage() {
  const roles = useRoles()
  const permissions = usePermissions()
  const canManage = usePermission('roles.manage')
  const save = useSaveRolePermissions()
  const [editing, setEditing] = useState<{ role: Role; keys: Set<string> } | null>(null)

  const permissionList = permissions.data
  const grouped = useMemo(() => {
    const map = new Map<string, Permission[]>()
    for (const p of permissionList ?? []) map.set(p.module, [...(map.get(p.module) ?? []), p])
    return [...map.entries()]
  }, [permissionList])

  // Locked Tenant Admin first, then the rest alphabetically.
  const roleList = [...(roles.data ?? [])].sort((a, b) => Number(b.is_locked) - Number(a.is_locked) || a.name.localeCompare(b.name))

  if (roles.error || permissions.error) return <ErrorState error={roles.error ?? permissions.error} onRetry={() => { roles.refetch(); permissions.refetch() }} />
  if (!roles.data || !permissions.data) return <LoadingState />

  const has = (role: Role, key: string) => (editing?.role.id === role.id ? editing.keys.has(key) : role.permissions?.includes(key))

  const toggle = (key: string) =>
    setEditing((e) => {
      if (!e) return e
      const keys = new Set(e.keys)
      if (keys.has(key)) keys.delete(key)
      else keys.add(key)
      return { ...e, keys }
    })

  const commit = async () => {
    if (!editing) return
    try {
      await save.mutateAsync({ id: editing.role.id, permissions: [...editing.keys] })
      toast.success(`${editing.role.name} permissions saved`)
      setEditing(null)
    } catch (e) {
      toast.error((e as Error).message)
    }
  }

  return (
    <>
      <PageHeader
        crumbs={[{ label: 'Workspace settings' }, { label: 'Roles & permissions' }]}
        title="Roles & permissions"
        description="What each role can do in this workspace. Changes apply to every user holding the role on their next request."
        actions={
          editing ? (
            <>
              <Button variant="secondary" onClick={() => setEditing(null)} disabled={save.isPending}>Cancel</Button>
              <Button onClick={commit} loading={save.isPending}>Save {editing.role.name}</Button>
            </>
          ) : null
        }
      />

      <div className="overflow-auto rounded-lg border border-line bg-surface">
        <table className="w-full border-collapse text-base">
          <caption className="sr-only">Permissions granted to each role</caption>
          <thead className="sticky top-0 z-10 bg-surface-sunken">
            <tr>
              <th scope="col" className="sticky left-0 z-10 min-w-56 border-b border-line bg-surface-sunken px-3 py-2 text-left text-sm font-medium text-ink-secondary">Permission</th>
              {roleList.map((r) => (
                <th key={r.id} scope="col" className={cn('min-w-24 border-b border-l border-line px-2 py-2 text-center align-bottom', editing?.role.id === r.id && 'bg-primary-soft')}>
                  <span className="block text-sm font-medium text-ink">{r.name}</span>
                  <span className="tabular block text-xs font-normal text-ink-muted">{r.users_count ?? 0} {r.users_count === 1 ? 'user' : 'users'}</span>
                  {canManage && !editing ? (
                    r.is_locked ? (
                      <span className="mt-1 inline-flex items-center gap-1 text-xs text-ink-muted" title="Tenant Admin always holds every permission"><Lock className="size-3" aria-hidden /> Locked</span>
                    ) : (
                      <Button variant="link" size="sm" className="mt-1 h-auto text-xs" onClick={() => setEditing({ role: r, keys: new Set(r.permissions) })}>Edit</Button>
                    )
                  ) : null}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {grouped.map(([module, perms]) => (
              <Fragment key={module}>
                <tr>
                  <th colSpan={roleList.length + 1} scope="colgroup" className="border-b border-line bg-surface px-3 pb-1.5 pt-4 text-left text-sm font-semibold text-ink">
                    {MODULE_LABELS[module] ?? module}
                  </th>
                </tr>
                {perms.map((p) => (
                  <tr key={p.key} className="border-b border-line last:border-0">
                    <th scope="row" className="sticky left-0 bg-surface px-3 py-2 text-left font-normal">
                      <span className="block text-ink">{p.description}</span>
                      <span className="block text-xs text-ink-muted">{p.key}</span>
                    </th>
                    {roleList.map((r) => {
                      const on = !!has(r, p.key)
                      const editable = editing?.role.id === r.id
                      return (
                        <td key={r.id} className={cn('border-l border-line text-center', editable && 'bg-primary-soft/60')}>
                          {editable ? (
                            <input
                              type="checkbox"
                              checked={on}
                              onChange={() => toggle(p.key)}
                              aria-label={`${r.name}: ${p.description}`}
                              className="size-4 accent-[var(--primary)]"
                            />
                          ) : on ? (
                            <Check className="mx-auto size-4 text-success" aria-label="Granted" />
                          ) : (
                            <Minus className="mx-auto size-4 text-line-strong" aria-label="Not granted" />
                          )}
                        </td>
                      )
                    })}
                  </tr>
                ))}
              </Fragment>
            ))}
          </tbody>
        </table>
      </div>
    </>
  )
}
