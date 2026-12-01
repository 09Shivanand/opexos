import { ChevronRight, Download, MoreHorizontal, Plus } from 'lucide-react'
import { useEffect, useMemo, useState, type FormEvent } from 'react'
import { useSearchParams } from 'react-router-dom'
import { ApiError } from '@/lib/api'
import { useApi, useApiMutation } from '@/lib/hooks'
import { formatSeconds } from '@/lib/labels'
import { usePermission } from '@/hooks/usePermission'
import { ClassificationSelect, OrganizationSelect, treeOrder, useOrganizationsList } from '@/components/pickers'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Field } from '@/components/ui/field'
import { Input, Select, Textarea } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { EmptyState, ErrorState, FormError, LoadingState } from '@/components/ui/states'
import { Note } from '@/components/ui/stat'
import { cn } from '@/lib/utils'

interface LevelType {
  id: string
  code: string
  name: string
  plural_name: string
  allows_root: boolean
  capturable: boolean
  allowed_parent_codes: string[]
}

interface Node {
  id: string
  organization_id: string
  parent_id: string | null
  level_type_id: string
  level?: { id: string; code: string; name: string; capturable: boolean }
  code: string
  name: string
  description: string | null
  default_value_class_value_id: string | null
  standard_time_ms: number | null
  status: 'active' | 'inactive'
  depth: number
  sort_order: number
  children_count?: number
}

interface LibraryNode {
  key: string
  level: string
  code: string
  name: string
  children?: LibraryNode[]
}

/**
 * The process library of one organization: processes, sub-processes, activities, tasks …
 * (levels are configuration). Studies choose their scope from here; capture offers the
 * capturable levels.
 */
export function ProcessLibraryPage() {
  const [params, setParams] = useSearchParams()
  const orgs = useOrganizationsList()
  const org = params.get('org') ?? ''
  const canManage = usePermission('processes.manage', org || undefined)
  const levels = useApi<LevelType[]>('/process-level-types', undefined, { key: ['process-level-types'] })
  const tree = useApi<Node[]>(org ? '/process-nodes/tree' : null, { organization_id: org })
  const [collapsed, setCollapsed] = useState<Set<string>>(new Set())
  const [editing, setEditing] = useState<{ node?: Node; parent?: Node | null } | null>(null)
  const [deleting, setDeleting] = useState<Node | null>(null)
  const [importing, setImporting] = useState(false)
  const remove = useApiMutation<string>('delete', (id) => `/process-nodes/${id}`, { success: 'Process element removed.', invalidate: ['/process-nodes'] })

  useEffect(() => {
    if (!org && orgs.data?.length) setParams({ org: orgs.data[0]!.id }, { replace: true })
  }, [org, orgs.data, setParams])

  const ordered = useMemo(() => treeOrder(tree.data ?? []), [tree.data])
  const hiddenBy = (n: Node): boolean => {
    const byId = new Map((tree.data ?? []).map((x) => [x.id, x]))
    let p = n.parent_id ? byId.get(n.parent_id) : undefined
    while (p) {
      if (collapsed.has(p.id)) return true
      p = p.parent_id ? byId.get(p.parent_id) : undefined
    }
    return false
  }

  return (
    <>
      <PageHeader
        crumbs={[{ label: 'Configuration' }, { label: 'Process library' }]}
        title="Process library"
        description="Processes, sub-processes, activities and tasks that studies observe. Levels and names come from your industry configuration."
        actions={canManage && org ? (
          <>
            <Button variant="secondary" onClick={() => setImporting(true)}><Download /> Import from industry library</Button>
            <Button onClick={() => setEditing({ parent: null })}><Plus /> Add process</Button>
          </>
        ) : null}
      />
      <OrganizationSelect value={org} onChange={(e) => setParams({ org: e.target.value })} className="mb-4 h-9 max-w-sm" aria-label="Organization" />

      {tree.isLoading ? <LoadingState /> : tree.error ? <ErrorState error={tree.error} onRetry={tree.refetch} /> : !ordered.length ? (
        <EmptyState
          title="No processes yet"
          description="Import a ready-made process library for the industry, or add your first process."
          action={canManage ? <div className="flex gap-2"><Button variant="secondary" onClick={() => setImporting(true)}><Download /> Import</Button><Button onClick={() => setEditing({ parent: null })}><Plus /> Add process</Button></div> : undefined}
        />
      ) : (
        <div role="tree" aria-label="Process library" className="rounded-lg border border-line bg-surface">
          {ordered.filter((n) => !hiddenBy(n)).map((n) => {
            const hasChildren = (n.children_count ?? 0) > 0
            const isCollapsed = collapsed.has(n.id)
            return (
              <div key={n.id} role="treeitem" aria-level={n.depth + 1} aria-expanded={hasChildren ? !isCollapsed : undefined}
                className="flex items-center gap-2 border-b border-line px-3 py-1.5 last:border-0 hover:bg-surface-sunken/60" style={{ paddingLeft: 12 + n.depth * 20 }}>
                <button type="button" aria-label={isCollapsed ? `Expand ${n.name}` : `Collapse ${n.name}`} disabled={!hasChildren}
                  onClick={() => setCollapsed((s) => { const x = new Set(s); if (x.has(n.id)) x.delete(n.id); else x.add(n.id); return x })}
                  className={cn('grid size-5 place-items-center rounded text-ink-muted hover:bg-surface-sunken', !hasChildren && 'invisible')}>
                  <ChevronRight className={cn('size-3.5 transition-transform', !isCollapsed && 'rotate-90')} />
                </button>
                <span className="tabular w-28 shrink-0 truncate text-sm text-ink-secondary">{n.code}</span>
                <span className={cn('min-w-0 flex-1 truncate text-sm', n.status === 'inactive' ? 'text-ink-muted line-through' : 'text-ink')}>{n.name}</span>
                <Badge tone={n.level?.capturable ? 'primary' : 'neutral'} title={n.level?.capturable ? 'Observers can time this level' : undefined}>{n.level?.name}</Badge>
                {n.standard_time_ms ? <span className="tabular hidden w-24 text-right text-xs text-ink-secondary sm:inline" title="Published standard time">{formatSeconds(n.standard_time_ms / 1000)}</span> : <span className="hidden w-24 sm:inline" />}
                {canManage ? (
                  <DropdownMenu>
                    <DropdownMenuTrigger asChild><Button variant="ghost" size="icon" aria-label={`Actions for ${n.name}`}><MoreHorizontal /></Button></DropdownMenuTrigger>
                    <DropdownMenuContent>
                      <DropdownMenuItem onSelect={() => setEditing({ parent: n })}>Add under {n.name}</DropdownMenuItem>
                      <DropdownMenuItem onSelect={() => setEditing({ node: n, parent: (tree.data ?? []).find((x) => x.id === n.parent_id) ?? null })}>Edit</DropdownMenuItem>
                      <DropdownMenuItem tone="danger" onSelect={() => setDeleting(n)}>Remove</DropdownMenuItem>
                    </DropdownMenuContent>
                  </DropdownMenu>
                ) : null}
              </div>
            )
          })}
        </div>
      )}

      {editing ? <NodeDialog org={org} levels={levels.data ?? []} {...editing} onClose={() => setEditing(null)} /> : null}
      {importing ? <ImportDialog org={org} onClose={() => setImporting(false)} /> : null}
      <ConfirmDialog open={!!deleting} onOpenChange={(o) => !o && setDeleting(null)}
        title={`Remove ${deleting?.name ?? ''}?`}
        description="Elements with children or with observations cannot be removed; set them inactive instead so history stays intact."
        confirmLabel="Remove" onConfirm={async () => { await remove.mutateAsync(deleting!.id).catch(() => undefined) }} />
    </>
  )
}

function NodeDialog({ org, levels, node, parent, onClose }: { org: string; levels: LevelType[]; node?: Node; parent?: Node | null; onClose: () => void }) {
  const allowed = levels.filter((l) => (parent ? l.allowed_parent_codes.includes(parent.level?.code ?? '') : l.allows_root))
  const [form, setForm] = useState({
    level_type_id: node?.level_type_id ?? allowed[0]?.id ?? '',
    code: node?.code ?? '',
    name: node?.name ?? '',
    description: node?.description ?? '',
    default_value_class_value_id: node?.default_value_class_value_id ?? '',
    status: node?.status ?? 'active',
  })
  const save = useApiMutation<typeof form>(node ? 'patch' : 'post', node ? `/process-nodes/${node.id}` : '/process-nodes', {
    success: node ? 'Saved.' : 'Process element added.', invalidate: ['/process-nodes'], onSuccess: onClose, silentErrors: true,
  })
  const err = save.error instanceof ApiError ? save.error : null
  const submit = (e: FormEvent) => {
    e.preventDefault()
    save.mutate({ ...form, ...(node ? {} : { organization_id: org, parent_id: parent?.id ?? null }), default_value_class_value_id: form.default_value_class_value_id || null } as typeof form)
  }
  const set = (k: keyof typeof form) => (e: { target: { value: string } }) => setForm((f) => ({ ...f, [k]: e.target.value }))
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title={node ? `Edit ${node.name}` : parent ? `Add under ${parent.name}` : 'Add process'}
        footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button type="submit" form="node-form" loading={save.isPending} disabled={!form.level_type_id}>{node ? 'Save' : 'Add'}</Button></>}>
        <form id="node-form" onSubmit={submit} className="flex flex-col gap-4">
          {err && err.code !== 'validation_failed' ? <FormError error={err} /> : null}
          {!allowed.length && !node ? <Note tone="warning">No level can be placed here. Check the process levels of your industry configuration.</Note> : null}
          <Field label="Level" hint="What kind of element this is; capturable levels can be timed." error={err?.field('level_type_id')}>
            <Select value={form.level_type_id} onChange={set('level_type_id')} disabled={!!node}>
              {(node ? levels : allowed).map((l) => <option key={l.id} value={l.id}>{l.name}{l.capturable ? ' (capturable)' : ''}</option>)}
            </Select>
          </Field>
          <div className="grid gap-4 sm:grid-cols-[10rem_1fr]">
            <Field label="Code" error={err?.field('code')}><Input value={form.code} onChange={set('code')} required /></Field>
            <Field label="Name" error={err?.field('name')}><Input value={form.name} onChange={set('name')} required /></Field>
          </div>
          <Field label="Default value class" optional hint="Applied to observations of this element unless the observer changes it.">
            <ClassificationSelect scheme="value_class" value={form.default_value_class_value_id} onChange={set('default_value_class_value_id')} />
          </Field>
          <Field label="Description" optional><Textarea rows={2} value={form.description} onChange={set('description')} /></Field>
          {node ? (
            <Field label="Status"><Select value={form.status} onChange={set('status')}><option value="active">Active</option><option value="inactive">Inactive (kept for history)</option></Select></Field>
          ) : null}
        </form>
      </DialogContent>
    </Dialog>
  )
}

interface TemplateItem {
  code: string
  name: string
  latest_version_id: string
}

function ImportDialog({ org, onClose }: { org: string; onClose: () => void }) {
  const templates = useApi<TemplateItem[]>('/templates')
  const [code, setCode] = useState('')
  const library = useApi<{ version_id: string; nodes: LibraryNode[] }>(code ? `/templates/${code}/library` : null)
  const [picked, setPicked] = useState<Set<string>>(new Set())
  const run = useApiMutation<{ version_id: string; organization_id: string; node_keys: string[] }>('post', '/process-library/import', { invalidate: ['/process-nodes'], onSuccess: onClose })

  const flat: (LibraryNode & { depth: number })[] = []
  const walk = (ns: LibraryNode[], depth: number) => ns.forEach((n) => { flat.push({ ...n, depth }); walk(n.children ?? [], depth + 1) })
  walk(library.data?.nodes ?? [], 0)

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent size="lg" title="Import from an industry library" description="Choose processes or activities; selecting a parent brings everything under it. Existing codes are skipped."
        footer={<><Button variant="secondary" onClick={onClose}>Cancel</Button><Button disabled={!picked.size} loading={run.isPending} onClick={() => run.mutate({ version_id: library.data!.version_id, organization_id: org, node_keys: [...picked] })}>Import {picked.size || ''} selected</Button></>}>
        <Field label="Industry library">
          <Select value={code} onChange={(e) => { setCode(e.target.value); setPicked(new Set()) }}>
            <option value="">Choose an industry</option>
            {(templates.data ?? []).map((t) => <option key={t.code} value={t.code}>{t.name}</option>)}
          </Select>
        </Field>
        <div className="mt-3 max-h-80 overflow-y-auto rounded-md border border-line">
          {library.isLoading ? <LoadingState rows={3} /> : flat.map((n) => (
            <label key={n.key} className="flex cursor-pointer items-center gap-2 border-b border-line px-3 py-1.5 text-sm last:border-0 hover:bg-surface-sunken" style={{ paddingLeft: 12 + n.depth * 18 }}>
              <input type="checkbox" checked={picked.has(n.key)} onChange={(e) => setPicked((s) => { const x = new Set(s); if (e.target.checked) x.add(n.key); else x.delete(n.key); return x })} />
              <span className="tabular w-24 shrink-0 text-ink-secondary">{n.code}</span>
              <span className="text-ink">{n.name}</span>
              <span className="ml-auto text-xs text-ink-muted">{n.level.replace(/_/g, ' ')}</span>
            </label>
          ))}
        </div>
      </DialogContent>
    </Dialog>
  )
}
