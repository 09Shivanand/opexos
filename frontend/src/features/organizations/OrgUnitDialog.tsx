import { useMemo, useState, type FormEvent } from 'react'
import { ApiError } from '@/lib/api'
import type { OrgLevelType, OrgUnit } from '@/lib/types'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Field } from '@/components/ui/field'
import { Input, Select, Textarea } from '@/components/ui/input'
import { FormError } from '@/components/ui/states'
import { toast } from '@/components/ui/toast'
import { useSaveOrgUnit } from './api'
import { subtreeIds } from './tree'

interface Props {
  open: boolean
  onOpenChange: (o: boolean) => void
  organizationId: string
  units: OrgUnit[]
  levels: OrgLevelType[]
  /** Editing an existing unit */
  unit?: OrgUnit
  /** Creating: parent to place the new unit under (null = top level) */
  parent?: OrgUnit | null
}

/** Levels allowed under a parent according to the workspace's hierarchy configuration. */
export function allowedLevels(levels: OrgLevelType[], parentLevelCode: string | null): OrgLevelType[] {
  return levels.filter((l) => (parentLevelCode === null ? l.allows_root : l.allowed_parent_codes.includes(parentLevelCode)))
}

export function OrgUnitDialog(props: Props) {
  return (
    <Dialog open={props.open} onOpenChange={props.onOpenChange}>
      {props.open ? <OrgUnitForm key={props.unit?.id ?? `new-${props.parent?.id ?? 'root'}`} {...props} /> : null}
    </Dialog>
  )
}

function OrgUnitForm({ onOpenChange, organizationId, units, levels, unit, parent }: Props) {
  const save = useSaveOrgUnit(organizationId)
  const [form, setForm] = useState(() => {
    const parentId = unit ? unit.parent_id ?? '' : parent?.id ?? ''
    const parentLevel = units.find((u) => u.id === parentId)?.level?.code ?? null
    return {
      parent_id: parentId,
      level_type_id: unit?.level_type_id ?? allowedLevels(levels, parentLevel)[0]?.id ?? '',
      code: unit?.code ?? '',
      name: unit?.name ?? '',
      description: unit?.description ?? '',
      status: (unit?.status ?? 'active') as 'active' | 'inactive',
    }
  })

  const levelById = useMemo(() => new Map(levels.map((l) => [l.id, l])), [levels])
  const parentUnit = units.find((u) => u.id === form.parent_id)
  const options = allowedLevels(levels, parentUnit?.level?.code ?? null)
  // When editing, a unit cannot move under itself or its own descendants.
  const blocked = unit ? subtreeIds(units, unit.id) : new Set<string>()
  // The levels can arrive after the dialog opened: fall back to the first allowed level until one is chosen.
  const levelTypeId = options.some((l) => l.id === form.level_type_id) || unit ? form.level_type_id : options[0]?.id ?? ''
  const currentLevel = levelById.get(levelTypeId)
  const parentChoices = units.filter((u) => !blocked.has(u.id))

  const error = save.error instanceof ApiError ? save.error : null

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    const body = {
      parent_id: form.parent_id || null,
      level_type_id: levelTypeId,
      code: form.code,
      name: form.name,
      description: form.description || null,
      ...(unit ? { status: form.status } : {}),
    }
    const saved = await save.mutateAsync({ id: unit?.id, ...body }).catch(() => null)
    if (saved) {
      toast.success(unit ? `${saved.name} saved` : `${saved.name} added`)
      onOpenChange(false)
    }
  }

  const title = unit ? `Edit ${unit.name}` : parent ? `Add under ${parent.name}` : 'Add top-level unit'

  return (
      <DialogContent
        title={title}
        variant="drawer"
        description={unit ? 'Changing the parent moves this unit together with everything beneath it.' : 'Only levels allowed at this position are offered.'}
        footer={
          <>
            <Button variant="secondary" onClick={() => onOpenChange(false)}>Cancel</Button>
            <Button type="submit" form="unit-form" loading={save.isPending} disabled={!levelTypeId}>{unit ? 'Save changes' : 'Add unit'}</Button>
          </>
        }
      >
        <form id="unit-form" onSubmit={submit} className="flex flex-col gap-4">
          {error && error.code !== 'validation_failed' ? <FormError error={error} /> : null}

          <Field label="Placed under" error={error?.field('parent_id')}>
            <Select
              value={form.parent_id}
              onChange={(e) => {
                const p = units.find((u) => u.id === e.target.value)
                const allowed = allowedLevels(levels, p?.level?.code ?? null)
                setForm({ ...form, parent_id: e.target.value, level_type_id: allowed.some((l) => l.id === form.level_type_id) ? form.level_type_id : allowed[0]?.id ?? '' })
              }}
            >
              <option value="">Top of the hierarchy</option>
              {parentChoices.map((u) => (
                <option key={u.id} value={u.id}>
                  {'  '.repeat(u.depth)}
                  {u.name} ({u.level?.name})
                </option>
              ))}
            </Select>
          </Field>

          <Field
            label="Level"
            error={error?.field('level_type_id')}
            hint={options.length === 0 ? 'No level is configured to sit here. Adjust the hierarchy levels in workspace settings.' : undefined}
          >
            <Select value={levelTypeId} onChange={(e) => setForm({ ...form, level_type_id: e.target.value })} disabled={options.length === 0}>
              {unit && currentLevel && !options.some((o) => o.id === currentLevel.id) ? <option value={currentLevel.id}>{currentLevel.name} (not allowed here)</option> : null}
              {options.map((l) => <option key={l.id} value={l.id}>{l.name}</option>)}
            </Select>
          </Field>

          <div className="grid gap-4 sm:grid-cols-[1fr_2fr]">
            <Field label="Code" error={error?.field('code')}>
              <Input value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} maxLength={40} required />
            </Field>
            <Field label="Name" error={error?.field('name')}>
              <Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} maxLength={160} required />
            </Field>
          </div>

          <Field label="Description" optional error={error?.field('description')}>
            <Textarea value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} maxLength={1000} />
          </Field>

          {unit ? (
            <Field label="Status">
              <Select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value as 'active' | 'inactive' })}>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </Select>
            </Field>
          ) : null}
        </form>
      </DialogContent>
  )
}
