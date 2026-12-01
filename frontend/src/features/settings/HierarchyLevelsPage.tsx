import { Plus } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { ApiError } from '@/lib/api'
import type { OrgLevelType } from '@/lib/types'
import { useLevelTypes } from '@/features/organizations/api'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Field } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { EmptyState, ErrorState, FormError, LoadingState } from '@/components/ui/states'
import { toast } from '@/components/ui/toast'
import { useDeleteLevel, useSaveLevel } from './api'

/** Hierarchy vocabulary for the workspace: the core of industry neutrality at the org level. */
export function HierarchyLevelsPage() {
  const levels = useLevelTypes()
  const [dialog, setDialog] = useState<{ open: boolean; level?: OrgLevelType }>({ open: false })
  const [deleting, setDeleting] = useState<OrgLevelType | null>(null)
  const remove = useDeleteLevel()

  const nameOf = (code: string) => levels.data?.find((l) => l.code === code)?.name ?? code

  return (
    <>
      <PageHeader
        crumbs={[{ label: 'Workspace settings' }, { label: 'Hierarchy levels' }]}
        title="Hierarchy levels"
        description="The names and nesting rules your organizations use — Site and Plant, Mill and Machine, or Shop and Station. Changing them never requires a software change."
        actions={<Button onClick={() => setDialog({ open: true })}><Plus /> Add level</Button>}
      />
      <div className="rounded-lg border border-line bg-surface">
        {levels.error ? (
          <ErrorState error={levels.error} onRetry={levels.refetch} />
        ) : !levels.data ? (
          <LoadingState />
        ) : levels.data.length === 0 ? (
          <EmptyState title="No levels configured" description="Add at least one level that can sit at the top of the hierarchy." />
        ) : (
          <table className="w-full border-collapse text-base">
            <caption className="sr-only">Hierarchy levels</caption>
            <thead className="bg-surface-sunken">
              <tr className="text-left text-sm text-ink-secondary">
                <th scope="col" className="border-b border-line px-3 py-2 font-medium">Level</th>
                <th scope="col" className="border-b border-line px-3 py-2 font-medium">Code</th>
                <th scope="col" className="border-b border-line px-3 py-2 font-medium">Can sit under</th>
                <th scope="col" className="w-40 border-b border-line px-3 py-2"><span className="sr-only">Actions</span></th>
              </tr>
            </thead>
            <tbody>
              {levels.data.map((l) => (
                <tr key={l.id} className="border-b border-line last:border-0">
                  <td className="px-3 py-2.5"><span className="font-medium text-ink">{l.name}</span> <span className="text-sm text-ink-muted">/ {l.plural_name}</span></td>
                  <td className="px-3 py-2.5 text-sm text-ink-secondary">{l.code}</td>
                  <td className="px-3 py-2.5 text-sm text-ink-secondary">
                    {[l.allows_root ? 'Top of hierarchy' : null, ...l.allowed_parent_codes.map(nameOf)].filter(Boolean).join(', ') || <span className="text-warning">Nowhere — this level cannot be used</span>}
                  </td>
                  <td className="px-3 py-1.5 text-right">
                    <Button variant="ghost" size="sm" onClick={() => setDialog({ open: true, level: l })}>Edit</Button>
                    <Button variant="ghost" size="sm" className="text-danger" onClick={() => setDeleting(l)}>Delete</Button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </div>
      <LevelDialog open={dialog.open} onOpenChange={(open) => setDialog((d) => ({ ...d, open }))} level={dialog.level} all={levels.data ?? []} />
      <ConfirmDialog
        open={!!deleting}
        onOpenChange={(o) => !o && setDeleting(null)}
        title={`Delete the ${deleting?.name ?? ''} level?`}
        description="Levels that are used by org units cannot be deleted. Other levels stop listing it as an allowed parent."
        confirmLabel="Delete level"
        onConfirm={async () => {
          try {
            await remove.mutateAsync(deleting!.id)
            toast.success('Level deleted')
          } catch (e) {
            toast.error((e as Error).message)
          }
        }}
      />
    </>
  )
}

function LevelDialog({ open, onOpenChange, level, all }: { open: boolean; onOpenChange: (o: boolean) => void; level?: OrgLevelType; all: OrgLevelType[] }) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      {open ? <LevelForm key={level?.id ?? 'new'} onOpenChange={onOpenChange} level={level} all={all} /> : null}
    </Dialog>
  )
}

function LevelForm({ onOpenChange, level, all }: { onOpenChange: (o: boolean) => void; level?: OrgLevelType; all: OrgLevelType[] }) {
  const save = useSaveLevel()
  const [form, setForm] = useState({ code: level?.code ?? '', name: level?.name ?? '', plural_name: level?.plural_name ?? '', allows_root: level?.allows_root ?? false, parents: new Set(level?.allowed_parent_codes ?? []) })

  const error = save.error instanceof ApiError ? save.error : null

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    const body = {
      name: form.name,
      plural_name: form.plural_name,
      allows_root: form.allows_root,
      allowed_parent_codes: [...form.parents],
      ...(level ? { id: level.id } : { code: form.code, sort_order: (Math.max(0, ...all.map((l) => l.sort_order)) + 10) }),
    }
    if (await save.mutateAsync(body).catch(() => null)) {
      toast.success(level ? 'Level saved' : 'Level added')
      onOpenChange(false)
    }
  }

  return (
      <DialogContent
        title={level ? `Edit ${level.name}` : 'Add level'}
        footer={<><Button variant="secondary" onClick={() => onOpenChange(false)}>Cancel</Button><Button type="submit" form="level-form" loading={save.isPending}>{level ? 'Save changes' : 'Add level'}</Button></>}
      >
        <form id="level-form" onSubmit={submit} className="flex flex-col gap-4">
          {error && error.code !== 'validation_failed' ? <FormError error={error} /> : null}
          <div className="grid gap-4 sm:grid-cols-2">
            <Field label="Name" error={error?.field('name')}>
              <Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required maxLength={80} placeholder="Machine" />
            </Field>
            <Field label="Plural" error={error?.field('plural_name')}>
              <Input value={form.plural_name} onChange={(e) => setForm({ ...form, plural_name: e.target.value })} required maxLength={80} placeholder="Machines" />
            </Field>
          </div>
          <Field label="Code" hint={level ? 'Codes are permanent identifiers.' : 'Lower-case letters, numbers and underscores, e.g. paper_machine.'} error={error?.field('code')}>
            <Input value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} disabled={!!level} required pattern="[a-z][a-z0-9_]*" />
          </Field>
          <fieldset>
            <legend className="mb-2 text-sm font-medium text-ink">Can sit under</legend>
            <div className="grid gap-1.5 sm:grid-cols-2">
              <label className="flex items-center gap-2 text-base text-ink">
                <input type="checkbox" checked={form.allows_root} onChange={(e) => setForm({ ...form, allows_root: e.target.checked })} className="size-4 accent-[var(--primary)]" />
                Top of the hierarchy
              </label>
              {all.filter((l) => l.code !== form.code).map((l) => (
                <label key={l.id} className="flex items-center gap-2 text-base text-ink">
                  <input
                    type="checkbox"
                    checked={form.parents.has(l.code)}
                    onChange={(e) => {
                      const parents = new Set(form.parents)
                      if (e.target.checked) parents.add(l.code)
                      else parents.delete(l.code)
                      setForm({ ...form, parents })
                    }}
                    className="size-4 accent-[var(--primary)]"
                  />
                  {l.name}
                </label>
              ))}
            </div>
            <p className="mt-2 text-xs text-ink-muted">Existing units keep their place if you tighten these rules; the rules apply to new placements and moves.</p>
          </fieldset>
        </form>
      </DialogContent>
  )
}
