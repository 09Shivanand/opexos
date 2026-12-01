import { useMutation, useQuery, useQueryClient, keepPreviousData } from '@tanstack/react-query'
import { MoreHorizontal, Plus } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { api, ApiError } from '@/lib/api'
import type { PageMeta, Tenant } from '@/lib/types'
import { formatDateTime } from '@/lib/format'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { DataTable, useTableQuery, type Column } from '@/components/ui/data-table'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Field } from '@/components/ui/field'
import { Input, Select, Textarea } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { StatusIndicator } from '@/components/ui/status-indicator'
import { FormError } from '@/components/ui/states'
import { toast } from '@/components/ui/toast'
import { SimpleTable } from '@/components/ui/table'
import { Card, CardHeader } from '@/components/ui/card'

interface DeletionRequest {
  id: string; workspace_id: string; slug: string; name: string; reason: string | null
  requested_at: string; purge_after: string; cancelled_at: string | null; purged_at: string | null
  status: 'pending' | 'cancelled' | 'purged'; rows_removed: number | null; files_removed: number | null
}

const STATUS_LABEL: Record<Tenant['status'], [string, 'healthy' | 'warning' | 'critical']> = {
  active: ['Active', 'healthy'],
  suspended: ['Suspended', 'critical'],
  pending_deletion: ['Deletion scheduled', 'warning'],
}

export function TenantsPage() {
  const [query, setQuery] = useTableQuery()
  const qc = useQueryClient()
  const tenants = useQuery({
    queryKey: ['platform-tenants', query],
    queryFn: async () => {
      const r = await api.get<Tenant[]>('/platform/tenants', { page: query.page, per_page: query.perPage, sort: query.sort, q: query.q })
      return { data: r.data, meta: r.meta as unknown as PageMeta }
    },
    placeholderData: keepPreviousData,
  })
  const setStatus = useMutation({
    mutationFn: ({ id, status }: { id: string; status: Tenant['status'] }) => api.patch<Tenant>(`/platform/tenants/${id}`, { status }),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['platform-tenants'] }),
  })
  const [provisioning, setProvisioning] = useState(false)
  const [suspending, setSuspending] = useState<Tenant | null>(null)
  const [deleting, setDeleting] = useState<Tenant | null>(null)
  const deletions = useQuery({ queryKey: ['platform-deletions'], queryFn: async () => (await api.get<DeletionRequest[]>('/platform/workspace-deletions')).data })
  const purgeDate = (t: Tenant) => deletions.data?.find((d) => d.workspace_id === t.id && d.status === 'pending')?.purge_after
  const cancelDeletion = useMutation({
    mutationFn: (t: Tenant) => api.delete(`/platform/tenants/${t.id}/deletion`),
    onSuccess: (r) => {
      toast.success(r.message ?? 'Deletion cancelled')
      void qc.invalidateQueries({ queryKey: ['platform-tenants'] })
      void qc.invalidateQueries({ queryKey: ['platform-deletions'] })
    },
    onError: (e: Error) => toast.error(e.message),
  })

  const columns: Column<Tenant>[] = [
    { id: 'name', header: 'Workspace', sortKey: 'name', cell: (t) => <span className="font-medium text-ink">{t.name}</span> },
    { id: 'slug', header: 'Address', sortKey: 'slug', cell: (t) => <span className="text-ink-secondary">{t.slug}</span> },
    {
      id: 'status', header: 'Status', cell: (t) => (
        <div className="flex flex-col">
          <StatusIndicator status={STATUS_LABEL[t.status][1]} label={STATUS_LABEL[t.status][0]} />
          {t.status === 'pending_deletion' && purgeDate(t) ? <span className="text-xs text-ink-muted">Deleted for good after {formatDateTime(purgeDate(t))}</span> : null}
        </div>
      ),
    },
    { id: 'demo', header: 'Data', hideable: true, cell: (t) => (t.is_demo ? <Badge tone="warning">Synthetic demo</Badge> : <Badge>Customer</Badge>) },
    { id: 'region', header: 'Time zone, currency', hideable: true, cell: (t) => <span className="text-ink-secondary">{t.timezone}, {t.currency}</span> },
    { id: 'created', header: 'Created', sortKey: 'created_at', hideable: true, cell: (t) => <span className="text-ink-secondary">{formatDateTime(t.created_at)}</span> },
  ]

  return (
    <>
      <PageHeader
        title="Workspaces"
        description="Customer workspaces on this OpExOS platform. Platform administrators manage workspaces but cannot read their operational data."
        actions={<Button onClick={() => setProvisioning(true)}><Plus /> Provision workspace</Button>}
      />
      <DataTable
        caption="Workspaces"
        columns={columns}
        rows={tenants.data?.data}
        meta={tenants.data?.meta}
        query={query}
        onQueryChange={setQuery}
        getRowId={(t) => t.id}
        isLoading={tenants.isLoading}
        error={tenants.error}
        onRetry={tenants.refetch}
        searchPlaceholder="Search workspaces"
        empty={{ title: 'No workspaces yet', description: 'Provision the first customer workspace.' }}
        rowActions={(t) => (
          <DropdownMenu>
            <DropdownMenuTrigger asChild>
              <Button variant="ghost" size="icon" aria-label={`Actions for ${t.name}`}><MoreHorizontal /></Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent>
              {t.status === 'pending_deletion' ? (
                <DropdownMenuItem onSelect={() => cancelDeletion.mutate(t)}>Cancel deletion</DropdownMenuItem>
              ) : t.status === 'active' ? (
                <DropdownMenuItem tone="danger" onSelect={() => setSuspending(t)}>Suspend workspace</DropdownMenuItem>
              ) : (
                <DropdownMenuItem onSelect={() => setStatus.mutateAsync({ id: t.id, status: 'active' }).then(() => toast.success(`${t.name} reactivated`), (e: Error) => toast.error(e.message))}>
                  Reactivate workspace
                </DropdownMenuItem>
              )}
              {t.status !== 'pending_deletion' ? <DropdownMenuItem tone="danger" onSelect={() => setDeleting(t)}>Delete workspace…</DropdownMenuItem> : null}
            </DropdownMenuContent>
          </DropdownMenu>
        )}
      />
      {deletions.data?.length ? (
        <Card className="mt-6">
          <CardHeader title="Deletion requests" description="Permanent record of every workspace deletion: who asked, why, and what was removed." />
          <SimpleTable<DeletionRequest>
            caption="Workspace deletion requests"
            rows={deletions.data}
            getKey={(d) => d.id}
            dense
            columns={[
              { header: 'Workspace', cell: (d) => <span className="font-medium text-ink">{d.name} <span className="font-normal text-ink-muted">({d.slug})</span></span> },
              { header: 'Reason', cell: (d) => <span className="text-ink-secondary">{d.reason}</span> },
              { header: 'Requested', cell: (d) => formatDateTime(d.requested_at) },
              { header: 'Outcome', cell: (d) => d.status === 'purged' ? <Badge tone="danger">Deleted {formatDateTime(d.purged_at)}</Badge> : d.status === 'cancelled' ? <Badge>Cancelled</Badge> : <Badge tone="warning">Deleted after {formatDateTime(d.purge_after)}</Badge> },
              { header: 'Removed', numeric: true, cell: (d) => (d.rows_removed !== null ? `${d.rows_removed.toLocaleString()} rows · ${d.files_removed ?? 0} files` : '—') },
            ]}
          />
        </Card>
      ) : null}
      <ProvisionDialog open={provisioning} onOpenChange={setProvisioning} />
      <Dialog open={!!deleting} onOpenChange={(o) => !o && setDeleting(null)}>
        {deleting ? <DeleteForm tenant={deleting} onDone={() => setDeleting(null)} /> : null}
      </Dialog>
      <ConfirmDialog
        open={!!suspending}
        onOpenChange={(o) => !o && setSuspending(null)}
        title={`Suspend ${suspending?.name ?? ''}?`}
        description="Everyone in this workspace is signed out immediately and cannot sign in until it is reactivated. No data is deleted."
        confirmLabel="Suspend workspace"
        onConfirm={async () => {
          try {
            await setStatus.mutateAsync({ id: suspending!.id, status: 'suspended' })
            toast.success(`${suspending!.name} suspended`)
          } catch (e) {
            toast.error((e as Error).message)
          }
        }}
      />
    </>
  )
}

function ProvisionDialog({ open, onOpenChange }: { open: boolean; onOpenChange: (o: boolean) => void }) {
  return <Dialog open={open} onOpenChange={onOpenChange}>{open ? <ProvisionForm onOpenChange={onOpenChange} /> : null}</Dialog>
}

function ProvisionForm({ onOpenChange }: { onOpenChange: (o: boolean) => void }) {
  const qc = useQueryClient()
  const provision = useMutation({
    mutationFn: (body: unknown) => api.post<{ tenant: Tenant }>('/platform/tenants', body),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['platform-tenants'] }),
  })
  // Defaults mirror the platform's tenant defaults; the server applies its own if omitted.
  const [f, setF] = useState({ name: '', slug: '', timezone: 'Asia/Kolkata', currency: 'INR', unit_system: 'metric', admin_name: '', admin_email: '', admin_password: '' })
  const [slugTouched, setSlugTouched] = useState(false)

  const error = provision.error instanceof ApiError ? provision.error : null
  const slugify = (s: string) => s.toLowerCase().replace(/&/g, 'and').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 63)

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    const res = await provision
      .mutateAsync({ name: f.name, slug: f.slug, timezone: f.timezone, currency: f.currency.toUpperCase(), unit_system: f.unit_system, admin: { name: f.admin_name, email: f.admin_email, password: f.admin_password } })
      .catch(() => null)
    if (res) {
      toast.success(`${res.data.tenant.name} is ready`)
      onOpenChange(false)
    }
  }

  return (
      <DialogContent
        variant="drawer"
        title="Provision workspace"
        description="Creates the workspace with default roles and hierarchy levels, and its first Tenant Admin."
        footer={<><Button variant="secondary" onClick={() => onOpenChange(false)}>Cancel</Button><Button type="submit" form="provision-form" loading={provision.isPending}>Provision workspace</Button></>}
      >
        <form id="provision-form" onSubmit={submit} className="flex flex-col gap-4">
          {error && error.code !== 'validation_failed' ? <FormError error={error} /> : null}
          <Field label="Organization name" error={error?.field('name')}>
            <Input value={f.name} onChange={(e) => setF({ ...f, name: e.target.value, slug: slugTouched ? f.slug : slugify(e.target.value) })} required />
          </Field>
          <Field label="Workspace address" hint="Lower-case letters, numbers and hyphens. Used at sign-in and in the workspace URL." error={error?.field('slug')}>
            <Input value={f.slug} onChange={(e) => { setSlugTouched(true); setF({ ...f, slug: e.target.value }) }} required />
          </Field>
          <div className="grid gap-4 sm:grid-cols-3">
            <Field label="Time zone" error={error?.field('timezone')} className="sm:col-span-2">
              <Input value={f.timezone} onChange={(e) => setF({ ...f, timezone: e.target.value })} required />
            </Field>
            <Field label="Currency" error={error?.field('currency')}>
              <Input value={f.currency} onChange={(e) => setF({ ...f, currency: e.target.value })} maxLength={3} required />
            </Field>
          </div>
          <Field label="Units">
            <Select value={f.unit_system} onChange={(e) => setF({ ...f, unit_system: e.target.value })}>
              <option value="metric">Metric</option>
              <option value="imperial">Imperial</option>
            </Select>
          </Field>
          <fieldset className="mt-2 flex flex-col gap-4 border-t border-line pt-4">
            <legend className="sr-only">First Tenant Admin</legend>
            <p className="text-sm font-medium text-ink">First Tenant Admin</p>
            <Field label="Name" error={error?.field('admin.name')}>
              <Input value={f.admin_name} onChange={(e) => setF({ ...f, admin_name: e.target.value })} required />
            </Field>
            <Field label="Email" error={error?.field('admin.email')}>
              <Input type="email" value={f.admin_email} onChange={(e) => setF({ ...f, admin_email: e.target.value })} required />
            </Field>
            <Field label="Temporary password" hint="At least 12 characters with upper- and lower-case letters and a number." error={error?.field('admin.password')}>
              <Input type="password" value={f.admin_password} onChange={(e) => setF({ ...f, admin_password: e.target.value })} required autoComplete="new-password" />
            </Field>
          </fieldset>
        </form>
      </DialogContent>
  )
}

function DeleteForm({ tenant, onDone }: { tenant: Tenant; onDone: () => void }) {
  const qc = useQueryClient()
  const [confirm, setConfirm] = useState('')
  const [reason, setReason] = useState('')
  const del = useMutation({
    mutationFn: () => api.post<{ purge_after: string }>(`/platform/tenants/${tenant.id}/deletion`, { confirm_slug: confirm, reason }),
    onSuccess: (r) => {
      toast.success(r.message ?? 'Deletion scheduled')
      void qc.invalidateQueries({ queryKey: ['platform-tenants'] })
      void qc.invalidateQueries({ queryKey: ['platform-deletions'] })
      onDone()
    },
  })
  const error = del.error instanceof ApiError ? del.error : null
  const submit = (e: FormEvent) => {
    e.preventDefault()
    del.mutate()
  }
  return (
    <DialogContent
      title={`Delete ${tenant.name}?`}
      description="The workspace closes now: everyone is signed out and nobody can sign in. After the waiting period every record and file is deleted permanently. Until then you can cancel."
      footer={<>
        <Button variant="secondary" onClick={onDone}>Keep workspace</Button>
        <Button variant="danger" type="submit" form="delete-ws" loading={del.isPending} disabled={confirm !== tenant.slug || reason.trim().length < 5}>Schedule deletion</Button>
      </>}
    >
      <form id="delete-ws" onSubmit={submit} className="flex flex-col gap-4">
        {tenant.is_demo ? null : <p className="rounded-md bg-warning-soft px-3 py-2 text-sm text-warning">This is a customer workspace. Offer the customer a data export first (Security & data › Export).</p>}
        <Field label="Reason" hint="Kept permanently with the deletion record."><Textarea rows={2} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Contract ended on …" /></Field>
        <Field label={`Type ${tenant.slug} to confirm`} error={error?.field('confirm_slug')}><Input value={confirm} onChange={(e) => setConfirm(e.target.value)} autoComplete="off" spellCheck={false} /></Field>
        {error && !error.field('confirm_slug') ? <FormError error={error} /> : null}
      </form>
    </DialogContent>
  )
}
