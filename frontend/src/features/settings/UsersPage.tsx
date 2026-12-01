import { Plus, UserPlus } from 'lucide-react'
import { useState } from 'react'
import { usePermission } from '@/hooks/usePermission'
import type { User } from '@/lib/types'
import { formatRelative } from '@/lib/format'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { DataTable, useTableQuery, type Column } from '@/components/ui/data-table'
import { Select } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { StatusIndicator } from '@/components/ui/status-indicator'
import { useUsers } from './api'
import { UserDialog } from './UserDialog'

export function UsersPage() {
  const [query, setQuery] = useTableQuery()
  const [status, setStatus] = useState('')
  const { data, isLoading, error, refetch } = useUsers(query, status)
  const canManage = usePermission('users.manage')
  const [dialog, setDialog] = useState<{ open: boolean; user?: User }>({ open: false })

  const columns: Column<User>[] = [
    {
      id: 'name', header: 'Name', sortKey: 'name',
      cell: (u) => (
        <div className="min-w-0">
          <p className="truncate font-medium text-ink">{u.name}</p>
          <p className="truncate text-sm text-ink-muted">{u.email}</p>
        </div>
      ),
    },
    { id: 'job', header: 'Job title', hideable: true, cell: (u) => <span className="text-ink-secondary">{u.job_title ?? '—'}</span> },
    {
      id: 'roles', header: 'Roles',
      cell: (u) => (
        <div className="flex flex-wrap gap-1">
          {u.roles?.length ? u.roles.map((r) => (
            <Badge key={`${r.id}-${r.organization_id}`} tone={r.key === 'tenant_admin' ? 'primary' : 'neutral'} title={r.organization_id ? 'Limited to one organization' : undefined}>
              {r.name}{r.organization_id ? ' (one org)' : ''}
            </Badge>
          )) : <span className="text-sm text-ink-muted">No roles</span>}
        </div>
      ),
    },
    { id: 'status', header: 'Status', cell: (u) => <StatusIndicator status={u.status === 'active' ? 'healthy' : 'inactive'} label={u.status === 'active' ? 'Active' : 'Inactive'} /> },
    { id: 'last', header: 'Last sign-in', sortKey: 'last_login_at', hideable: true, cell: (u) => <span className="text-ink-secondary">{formatRelative(u.last_login_at)}</span> },
  ]

  return (
    <>
      <PageHeader
        crumbs={[{ label: 'Workspace settings' }, { label: 'Users' }]}
        title="Users"
        description="People who can sign in to this workspace and what they are allowed to do."
        actions={canManage ? <Button onClick={() => setDialog({ open: true })}><Plus /> Add user</Button> : null}
      />
      <DataTable
        caption="Users"
        columns={columns}
        rows={data?.data}
        meta={data?.meta}
        query={query}
        onQueryChange={setQuery}
        getRowId={(u) => u.id}
        isLoading={isLoading}
        error={error}
        onRetry={refetch}
        searchPlaceholder="Search name, email or title"
        onRowClick={canManage ? (u) => setDialog({ open: true, user: u }) : undefined}
        toolbar={
          <Select aria-label="Status" value={status} onChange={(e) => { setStatus(e.target.value); setQuery({ ...query, page: 1 }) }} className="h-8 w-36 text-sm">
            <option value="">All statuses</option>
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
          </Select>
        }
        empty={{ title: 'No users match', description: 'Try another status filter.', action: canManage ? <Button onClick={() => setDialog({ open: true })}><UserPlus /> Add user</Button> : undefined }}
      />
      <UserDialog open={dialog.open} onOpenChange={(open) => setDialog((d) => ({ ...d, open }))} user={dialog.user} />
    </>
  )
}
