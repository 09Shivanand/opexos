import { Building2, MoreHorizontal, Plus } from 'lucide-react'
import { useState } from 'react'
import { useWsNavigate } from '@/lib/ws'
import { usePermission } from '@/hooks/usePermission'
import type { Organization } from '@/lib/types'
import { formatDateTime } from '@/lib/format'
import { useSessionStore } from '@/stores/session'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { DataTable, useTableQuery, type Column } from '@/components/ui/data-table'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Select } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { toast } from '@/components/ui/toast'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { useDeleteOrganization, useOrganizations, useSaveOrganization } from './api'
import { industryLabel, OrganizationDialog } from './OrganizationDialog'

export function OrganizationsPage() {
  const [query, setQuery] = useTableQuery()
  const [status, setStatus] = useState('active')
  const { data, isLoading, error, refetch } = useOrganizations(query, status)
  const canManage = usePermission('organizations.manage')
  const unrestricted = useSessionStore((s) => s.session?.permission_scopes['organizations.manage'] === null)
  const tz = useSessionStore((s) => s.session?.tenant?.timezone)
  const navigate = useWsNavigate()
  const [editing, setEditing] = useState<Organization | undefined>()
  const [dialogOpen, setDialogOpen] = useState(false)
  const [deleting, setDeleting] = useState<Organization | null>(null)
  const save = useSaveOrganization()
  const remove = useDeleteOrganization()

  const columns: Column<Organization>[] = [
    { id: 'code', header: 'Code', sortKey: 'code', cell: (o) => <span className="font-medium text-ink">{o.code}</span> },
    { id: 'name', header: 'Name', sortKey: 'name', cell: (o) => o.name },
    { id: 'industry', header: 'Industry', hideable: true, cell: (o) => <span className="text-ink-secondary">{industryLabel(o.industry_code)}</span> },
    { id: 'units', header: 'Org units', numeric: true, cell: (o) => o.org_units_count ?? 0 },
    { id: 'status', header: 'Status', hideable: true, cell: (o) => <Badge tone={o.status === 'active' ? 'success' : 'neutral'}>{o.status === 'active' ? 'Active' : 'Archived'}</Badge> },
    { id: 'created', header: 'Created', sortKey: 'created_at', hideable: true, defaultHidden: true, cell: (o) => <span className="text-ink-secondary">{formatDateTime(o.created_at, tz)}</span> },
  ]

  const setArchived = async (o: Organization, archived: boolean) => {
    await save.mutateAsync({ id: o.id, code: o.code, name: o.name, status: archived ? 'archived' : 'active' })
    toast.success(archived ? `${o.name} archived` : `${o.name} restored`)
  }

  return (
    <>
      <PageHeader
        title="Organizations"
        description="Customers and business units whose operations are studied in this workspace."
        actions={canManage && unrestricted ? <Button onClick={() => { setEditing(undefined); setDialogOpen(true) }}><Plus /> New organization</Button> : null}
      />
      <DataTable
        caption="Organizations"
        columns={columns}
        rows={data?.data}
        meta={data?.meta}
        query={query}
        onQueryChange={setQuery}
        getRowId={(o) => o.id}
        isLoading={isLoading}
        error={error}
        onRetry={refetch}
        searchPlaceholder="Search by name or code"
        onRowClick={(o) => navigate(`/organizations/${o.id}`)}
        toolbar={
          <Select aria-label="Status" value={status} onChange={(e) => { setStatus(e.target.value); setQuery({ ...query, page: 1 }) }} className="h-8 w-36 text-sm">
            <option value="active">Active</option>
            <option value="archived">Archived</option>
            <option value="">All statuses</option>
          </Select>
        }
        empty={{
          title: status === 'archived' ? 'No archived organizations' : 'No organizations yet',
          description: canManage ? 'Add the first customer or business unit to start mapping its sites and plants.' : 'Organizations you have access to will appear here.',
          action: canManage && unrestricted && status !== 'archived' ? <Button onClick={() => setDialogOpen(true)}><Building2 /> Add organization</Button> : undefined,
        }}
        rowActions={canManage ? (o) => (
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button variant="ghost" size="icon" aria-label={`Actions for ${o.name}`}><MoreHorizontal /></Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent>
              <DropdownMenuItem onSelect={() => { setEditing(o); setDialogOpen(true) }}>Edit details</DropdownMenuItem>
              <DropdownMenuItem onSelect={() => setArchived(o, o.status === 'active').catch((e: Error) => toast.error(e.message))}>
                {o.status === 'active' ? 'Archive' : 'Restore'}
              </DropdownMenuItem>
              {unrestricted ? <DropdownMenuItem tone="danger" onSelect={() => setDeleting(o)}>Delete</DropdownMenuItem> : null}
            </DropdownMenuContent>
          </DropdownMenu>
        ) : undefined}
      />
      <OrganizationDialog open={dialogOpen} onOpenChange={setDialogOpen} organization={editing} />
      <ConfirmDialog
        open={!!deleting}
        onOpenChange={(o) => !o && setDeleting(null)}
        title={`Delete ${deleting?.name ?? ''}?`}
        description="Only organizations without org units can be deleted. Archive it instead to keep its history."
        confirmLabel="Delete organization"
        onConfirm={async () => {
          try {
            await remove.mutateAsync(deleting!.id)
            toast.success('Organization deleted')
          } catch (e) {
            toast.error((e as Error).message)
          }
        }}
      />
    </>
  )
}
