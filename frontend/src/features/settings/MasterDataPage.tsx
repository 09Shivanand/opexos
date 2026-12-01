import { Plus, Trash2 } from 'lucide-react'
import { useTerms, type TermKey } from '@/lib/terms'
import { useState } from 'react'
import { useApi, useApiMutation } from '@/lib/hooks'
import type { MasterRecord } from '@/lib/domain'
import { usePermission } from '@/hooks/usePermission'
import { OrganizationSelect, OrgUnitSelect, useOrganizationsList } from '@/components/pickers'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Field } from '@/components/ui/field'
import { Input, Select } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { Note } from '@/components/ui/stat'
import { SimpleTable } from '@/components/ui/table'
import { Tabs } from '@/components/ui/tabs'

interface FieldDef { key: string; label: string; type?: 'text' | 'time' | 'select' | 'unit' | 'number'; options?: [string, string][]; optional?: boolean }
interface Kind { id: string; label: string; path: string; permission: string; fields: FieldDef[]; show: (r: MasterRecord) => string[]; headers: string[]; hint: string }

const KINDS: Kind[] = [
  { id: 'operators', label: 'Operators', path: '/operators', permission: 'operators', hint: 'People who are observed. Analysis identifies them by code; names stay here.', headers: ['Code', 'Name', 'Active'],
    fields: [{ key: 'code', label: 'Code' }, { key: 'display_name', label: 'Display name', optional: true }], show: (r) => [String(r.code), String(r.display_name ?? '—'), r.active ? 'Yes' : 'No'] },
  { id: 'shifts', label: 'Shifts', path: '/shifts', permission: 'operators', hint: 'Observations are assigned to the shift automatically from their time, including shifts across midnight.', headers: ['Code', 'Name', 'Hours'],
    fields: [{ key: 'code', label: 'Code' }, { key: 'name', label: 'Name' }, { key: 'start_time', label: 'Starts', type: 'time' }, { key: 'end_time', label: 'Ends', type: 'time' }], show: (r) => [String(r.code), String(r.name), `${String(r.start_time).slice(0, 5)}–${String(r.end_time).slice(0, 5)}`] },
  { id: 'batches', label: 'Batches & runs', path: '/batches', permission: 'batches', hint: 'Production lots, runs, campaigns or orders observations can belong to.', headers: ['Number', 'Product', 'Campaign', 'Status'],
    fields: [{ key: 'batch_no', label: 'Number' }, { key: 'product', label: 'Product', optional: true }, { key: 'campaign', label: 'Campaign', optional: true }, { key: 'status', label: 'Status', type: 'select', options: [['planned', 'Planned'], ['in_progress', 'In progress'], ['completed', 'Completed'], ['cancelled', 'Cancelled']] }],
    show: (r) => [String(r.batch_no), String(r.product ?? '—'), String(r.campaign ?? '—'), String(r.status)] },
  { id: 'locations', label: 'Locations', path: '/locations', permission: 'locations', hint: 'Workstations, storage points and areas — used for walking distance, bottlenecks and comparisons.', headers: ['Code', 'Name', 'Kind'],
    fields: [{ key: 'code', label: 'Code' }, { key: 'name', label: 'Name' }, { key: 'kind', label: 'Kind', type: 'select', options: [['workstation', 'Workstation'], ['storage', 'Storage'], ['area', 'Area'], ['zone', 'Zone'], ['line', 'Line'], ['room', 'Room'], ['office', 'Office'], ['outdoor', 'Outdoor'], ['other', 'Other']] }, { key: 'org_unit_id', label: 'Belongs to', type: 'unit', optional: true }],
    show: (r) => [String(r.code), String(r.name), String(r.kind)] },
  { id: 'equipment', label: 'Equipment', path: '/equipment', permission: 'equipment', hint: 'Machines and assets observations can refer to.', headers: ['Code', 'Name', 'Model'],
    fields: [{ key: 'code', label: 'Code' }, { key: 'name', label: 'Name' }, { key: 'model', label: 'Model', optional: true }, { key: 'org_unit_id', label: 'Location', type: 'unit', optional: true }], show: (r) => [String(r.code), String(r.name), String(r.model ?? '—')] },
  { id: 'teams', label: 'Teams', path: '/teams', permission: 'teams', hint: 'Crews or teams for comparisons.', headers: ['Code', 'Name'],
    fields: [{ key: 'code', label: 'Code' }, { key: 'name', label: 'Name' }], show: (r) => [String(r.code), String(r.name)] },
]

/** Tabs named in the workspace's own words (e.g. "Staff members", "Clinic sessions"). */
const TERM_OF: Record<string, TermKey | undefined> = { operators: 'operator', shifts: 'shift', batches: 'batch', equipment: 'equipment', teams: 'team' }

export function MasterDataPage() {
  const t = useTerms()
  const [tab, setTab] = useState('operators')
  const orgs = useOrganizationsList()
  const [org, setOrg] = useState('')
  const organizationId = org || orgs.data?.[0]?.id || ''
  const kind = KINDS.find((k) => k.id === tab)!
  return (
    <>
      <PageHeader crumbs={[{ label: 'Configuration' }, { label: 'Master data' }]} title="Master data" description="The people, shifts, batches, locations and equipment that give observations their context." />
      <OrganizationSelect value={organizationId} onChange={(e) => setOrg(e.target.value)} className="mb-4 h-9 max-w-sm" aria-label="Organization" />
      <Tabs label="Master data" value={tab} onChange={setTab} className="mb-4" items={KINDS.map((k) => ({ id: k.id, label: TERM_OF[k.id] ? t(TERM_OF[k.id]!, { plural: true }) : k.label }))} />
      {organizationId ? <MasterList key={`${kind.id}${organizationId}`} kind={kind} organizationId={organizationId} /> : <Note>Add an organization first.</Note>}
    </>
  )
}

function MasterList({ kind, organizationId }: { kind: Kind; organizationId: string }) {
  const list = useApi<MasterRecord[]>(kind.path, { per_page: 100, 'filter[organization_id]': organizationId })
  const canManage = usePermission(`${kind.permission}.manage`)
  const [editing, setEditing] = useState<MasterRecord | 'new' | null>(null)
  const remove = useApiMutation<string>('delete', (id) => `${kind.path}/${id}`, { invalidate: [kind.path] })
  return (
    <>
      <div className="mb-3 flex items-center justify-between gap-2">
        <p className="text-sm text-ink-secondary">{kind.hint}</p>
        {canManage ? <Button size="sm" onClick={() => setEditing('new')}><Plus /> Add</Button> : null}
      </div>
      <SimpleTable caption={kind.label} rows={list.data ?? []} getKey={(r) => r.id} onRowClick={canManage ? (r) => setEditing(r) : undefined} empty={`No ${kind.label.toLowerCase()} yet.`} columns={[
        ...kind.headers.map((h, i) => ({ header: h, cell: (r: MasterRecord) => kind.show(r)[i] })),
        ...(canManage ? [{ header: <span className="sr-only">Delete</span>, cell: (r: MasterRecord) => <Button size="icon" variant="ghost" aria-label="Delete" onClick={(e) => { e.stopPropagation(); remove.mutate(r.id) }}><Trash2 /></Button> }] : []),
      ]} />
      {editing ? <MasterDialog kind={kind} organizationId={organizationId} record={editing === 'new' ? null : editing} onClose={() => setEditing(null)} /> : null}
    </>
  )
}

function MasterDialog({ kind, organizationId, record, onClose }: { kind: Kind; organizationId: string; record: MasterRecord | null; onClose: () => void }) {
  const [f, setF] = useState<Record<string, string>>(() => Object.fromEntries(kind.fields.map((d) => [d.key, record?.[d.key] !== undefined && record?.[d.key] !== null ? String(record[d.key]).slice(0, d.type === 'time' ? 5 : undefined) : d.options?.[0]?.[0] ?? ''])))
  const save = useApiMutation<Record<string, unknown>>(record ? 'patch' : 'post', record ? `${kind.path}/${record.id}` : kind.path, { invalidate: [kind.path], onSuccess: onClose })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title={`${record ? 'Edit' : 'Add'} ${kind.label.toLowerCase().replace(/s$/, '')}`}>
        <div className="flex flex-col gap-3">
          {kind.fields.map((d) => (
            <Field key={d.key} label={d.label} optional={d.optional}>
              {d.type === 'select' ? (
                <Select value={f[d.key]} onChange={(e) => setF((s) => ({ ...s, [d.key]: e.target.value }))}>{d.options!.map(([v, l]) => <option key={v} value={v}>{l}</option>)}</Select>
              ) : d.type === 'unit' ? (
                <OrgUnitSelect organizationId={organizationId} value={f[d.key]} onChange={(e) => setF((s) => ({ ...s, [d.key]: e.target.value }))} />
              ) : (
                <Input type={d.type === 'time' ? 'time' : 'text'} value={f[d.key]} onChange={(e) => setF((s) => ({ ...s, [d.key]: e.target.value }))} />
              )}
            </Field>
          ))}
        </div>
        <div className="mt-5 flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button loading={save.isPending} onClick={() => save.mutate({ ...(record ? {} : { organization_id: organizationId }), ...Object.fromEntries(Object.entries(f).map(([k, v]) => [k, v === '' ? null : v])) })}>Save</Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}
