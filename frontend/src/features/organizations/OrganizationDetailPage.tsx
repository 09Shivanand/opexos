import { Network, Pencil, Plus, Search } from 'lucide-react'
import { useMemo, useState } from 'react'
import { useParams } from 'react-router-dom'
import { usePermission } from '@/hooks/usePermission'
import type { OrgUnit } from '@/lib/types'
import { formatDateTime } from '@/lib/format'
import { useSessionStore } from '@/stores/session'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { PageHeader } from '@/components/ui/page-header'
import { EmptyState, ErrorState, LoadingState } from '@/components/ui/states'
import { toast } from '@/components/ui/toast'
import { useDeleteOrgUnit, useLevelTypes, useOrganization, useOrgTree } from './api'
import { HierarchyTree } from './HierarchyTree'
import { industryLabel, OrganizationDialog } from './OrganizationDialog'
import { OrgUnitDialog } from './OrgUnitDialog'
import { buildTree, filterUnits } from './tree'

export function OrganizationDetailPage() {
  const { id = '' } = useParams()
  const org = useOrganization(id)
  const tree = useOrgTree(id)
  const levels = useLevelTypes()
  const canManageUnits = usePermission('org_units.manage', id)
  const canManageOrg = usePermission('organizations.manage', id)
  const tz = useSessionStore((s) => s.session?.tenant?.timezone)
  const remove = useDeleteOrgUnit(id)

  const [filter, setFilter] = useState('')
  const [selectedId, setSelectedId] = useState<string | null>(null)
  const [unitDialog, setUnitDialog] = useState<{ open: boolean; unit?: OrgUnit; parent?: OrgUnit | null }>({ open: false })
  const [orgDialog, setOrgDialog] = useState(false)
  const [deleting, setDeleting] = useState<OrgUnit | null>(null)

  const units = useMemo(() => tree.data ?? [], [tree.data])
  const nodes = useMemo(() => buildTree(filterUnits(units, filter)), [units, filter])
  const selected = units.find((u) => u.id === selectedId) ?? null
  const byId = useMemo(() => new Map(units.map((u) => [u.id, u])), [units])

  // Levels actually used by this organization, in configured order: the customer's vocabulary.
  const usedLevels = useMemo(() => {
    const used = new Set(units.map((u) => u.level_type_id))
    return (levels.data ?? []).filter((l) => used.has(l.id))
  }, [units, levels.data])

  if (org.error) return <ErrorState error={org.error} onRetry={org.refetch} />
  if (org.isLoading || !org.data) return <LoadingState label="Loading organization" />

  const o = org.data

  return (
    <>
      <PageHeader
        crumbs={[{ label: 'Organizations', to: '/organizations' }, { label: o.name }]}
        title={o.name}
        description={o.description ?? undefined}
        actions={
          <>
            {canManageOrg ? <Button variant="secondary" onClick={() => setOrgDialog(true)}><Pencil /> Edit details</Button> : null}
            {canManageUnits ? <Button onClick={() => setUnitDialog({ open: true, parent: null })}><Plus /> Add top-level unit</Button> : null}
          </>
        }
      />

      <dl className="mb-5 flex flex-wrap gap-x-8 gap-y-2 text-sm">
        <div><dt className="text-ink-muted">Code</dt><dd className="font-medium text-ink">{o.code}</dd></div>
        <div><dt className="text-ink-muted">Industry</dt><dd className="text-ink">{industryLabel(o.industry_code)}</dd></div>
        <div><dt className="text-ink-muted">Status</dt><dd><Badge tone={o.status === 'active' ? 'success' : 'neutral'}>{o.status === 'active' ? 'Active' : 'Archived'}</Badge></dd></div>
        <div><dt className="text-ink-muted">Org units</dt><dd className="tabular text-ink">{units.length}</dd></div>
      </dl>

      <div className="grid grid-cols-1 gap-5 xl:grid-cols-[minmax(0,1fr)_340px]">
        <Card>
          <CardHeader
            title="Hierarchy"
            description={
              usedLevels.length ? (
                <span aria-label="Levels in use">
                  {usedLevels.map((l, i) => (
                    <span key={l.id}>
                      {i > 0 ? <span className="mx-1.5 text-ink-muted" aria-hidden>›</span> : null}
                      <span className="text-intel">{l.name}</span>
                    </span>
                  ))}
                </span>
              ) : 'Levels follow your workspace’s hierarchy configuration.'
            }
            actions={
              units.length > 8 ? (
                <div className="relative">
                  <Search className="pointer-events-none absolute left-2 top-1/2 size-4 -translate-y-1/2 text-ink-muted" aria-hidden />
                  <input
                    type="search"
                    value={filter}
                    onChange={(e) => setFilter(e.target.value)}
                    placeholder="Find a unit"
                    aria-label="Find a unit"
                    className="h-8 w-full rounded-md sm:w-44 border border-line-strong bg-surface pl-7 pr-2 text-sm text-ink placeholder:text-ink-muted focus-visible:border-primary focus-visible:outline-none"
                  />
                </div>
              ) : null
            }
          />
          {tree.error ? (
            <ErrorState error={tree.error} onRetry={tree.refetch} />
          ) : tree.isLoading ? (
            <LoadingState rows={6} />
          ) : units.length === 0 ? (
            <EmptyState
              icon={Network}
              title="No hierarchy yet"
              description="Start with the top level, such as a site or plant. You can skip levels your operation doesn’t use."
              action={canManageUnits ? <Button onClick={() => setUnitDialog({ open: true, parent: null })}><Plus /> Add top-level unit</Button> : undefined}
            />
          ) : nodes.length === 0 ? (
            <EmptyState title={`Nothing matches “${filter}”`} description="Search looks at unit names and codes." />
          ) : (
            <HierarchyTree
              nodes={nodes}
              expandAll={!!filter}
              selectedId={selectedId}
              onSelect={(u) => setSelectedId(u.id)}
              canManage={canManageUnits}
              onAddChild={(u) => setUnitDialog({ open: true, parent: u })}
              onEdit={(u) => setUnitDialog({ open: true, unit: u })}
              onDelete={setDeleting}
            />
          )}
        </Card>

        <Card className="h-fit xl:sticky xl:top-20">
          {selected ? (
            <div className="p-4">
              <p className="text-xs text-intel">{selected.level?.name}</p>
              <h2 className="mt-0.5 text-lg font-semibold text-ink">{selected.name}</h2>
              {selected.ancestor_ids.length ? (
                <p className="mt-1 text-sm text-ink-muted">
                  {selected.ancestor_ids.map((a) => byId.get(a)?.name).filter(Boolean).join(' › ')}
                </p>
              ) : <p className="mt-1 text-sm text-ink-muted">Top level</p>}
              <dl className="mt-4 grid grid-cols-2 gap-3 text-sm">
                <div><dt className="text-ink-muted">Code</dt><dd className="tabular text-ink">{selected.code}</dd></div>
                <div><dt className="text-ink-muted">Status</dt><dd className="text-ink">{selected.status === 'active' ? 'Active' : 'Inactive'}</dd></div>
                <div><dt className="text-ink-muted">Direct children</dt><dd className="tabular text-ink">{selected.children_count ?? 0}</dd></div>
                <div><dt className="text-ink-muted">Depth</dt><dd className="tabular text-ink">{selected.depth + 1}</dd></div>
                <div className="col-span-2"><dt className="text-ink-muted">Last changed</dt><dd className="text-ink">{formatDateTime(selected.updated_at, tz)}</dd></div>
              </dl>
              {selected.description ? <p className="mt-4 text-sm text-ink-secondary">{selected.description}</p> : null}
              {canManageUnits ? (
                <div className="mt-5 flex gap-2">
                  <Button variant="secondary" size="sm" onClick={() => setUnitDialog({ open: true, unit: selected })}><Pencil /> Edit or move</Button>
                  <Button size="sm" onClick={() => setUnitDialog({ open: true, parent: selected })}><Plus /> Add under</Button>
                </div>
              ) : null}
            </div>
          ) : (
            <p className="p-4 text-sm text-ink-muted">Select a unit to see where it sits and what it contains.</p>
          )}
        </Card>
      </div>

      <OrgUnitDialog
        open={unitDialog.open}
        onOpenChange={(open) => setUnitDialog((s) => ({ ...s, open }))}
        organizationId={id}
        units={units}
        levels={levels.data ?? []}
        unit={unitDialog.unit}
        parent={unitDialog.parent}
      />
      <OrganizationDialog open={orgDialog} onOpenChange={setOrgDialog} organization={o} />
      <ConfirmDialog
        open={!!deleting}
        onOpenChange={(open) => !open && setDeleting(null)}
        title={`Delete ${deleting?.name ?? ''}?`}
        description="The unit is removed from the hierarchy. Its audit history is kept."
        confirmLabel="Delete unit"
        onConfirm={async () => {
          try {
            await remove.mutateAsync(deleting!.id)
            if (selectedId === deleting!.id) setSelectedId(null)
            toast.success(`${deleting!.name} deleted`)
          } catch (e) {
            toast.error((e as Error).message)
          }
        }}
      />
    </>
  )
}
