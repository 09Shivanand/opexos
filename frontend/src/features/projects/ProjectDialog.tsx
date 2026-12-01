import { useState, type FormEvent } from 'react'
import { useApiMutation } from '@/lib/hooks'
import { ApiError } from '@/lib/api'
import type { Project } from '@/lib/domain'
import { useWsNavigate } from '@/lib/ws'
import { OrganizationSelect, OrgUnitSelect, UserSelect } from '@/components/pickers'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Field } from '@/components/ui/field'
import { Input, Textarea } from '@/components/ui/input'
import { FormError } from '@/components/ui/states'

export function ProjectDialog({ open, onOpenChange, project }: { open: boolean; onOpenChange: (o: boolean) => void; project?: Project }) {
  const navigate = useWsNavigate()
  const [f, setF] = useState(() => ({
    organization_id: project?.organization_id ?? '', code: project?.code ?? '', name: project?.name ?? '', objective: project?.objective ?? '',
    primary_org_unit_id: project?.primary_org_unit_id ?? '', manager_id: project?.manager_id ?? '', starts_on: project?.starts_on ?? '', ends_on: project?.ends_on ?? '',
  }))
  const save = useApiMutation<Record<string, unknown>, Project>(project ? 'patch' : 'post', project ? `/projects/${project.id}` : '/projects', {
    onSuccess: (r) => {
      onOpenChange(false)
      if (!project) navigate(`/projects/${r.data.id}`)
    },
    silentErrors: true,
  })
  const err = save.error instanceof ApiError ? save.error : null
  const fe = (k: string) => (err?.code === 'validation_failed' ? err.field(k) : undefined)
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((s) => ({ ...s, [k]: e.target.value }))

  const submit = (e: FormEvent) => {
    e.preventDefault()
    const body: Record<string, unknown> = { ...f, primary_org_unit_id: f.primary_org_unit_id || null, manager_id: f.manager_id || null, starts_on: f.starts_on || null, ends_on: f.ends_on || null }
    if (project) delete body.organization_id
    save.mutate(body)
  }

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent title={project ? 'Edit project' : 'New project'} description="A project groups the studies for one improvement engagement." size="lg">
        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
          {err && err.code !== 'validation_failed' ? <div className="sm:col-span-2"><FormError error={err} /></div> : null}
          {!project ? (
            <Field label="Organization" error={fe('organization_id')} className="sm:col-span-2">
              <OrganizationSelect value={f.organization_id} onChange={set('organization_id')} required />
            </Field>
          ) : null}
          <Field label="Code" hint="Short reference, e.g. OPX-24-01" error={fe('code')}>
            <Input value={f.code} onChange={set('code')} required />
          </Field>
          <Field label="Name" error={fe('name')}>
            <Input value={f.name} onChange={set('name')} required />
          </Field>
          <Field label="Objective" optional error={fe('objective')} className="sm:col-span-2">
            <Textarea rows={2} value={f.objective} onChange={set('objective')} />
          </Field>
          <Field label="Main location" optional error={fe('primary_org_unit_id')}>
            <OrgUnitSelect organizationId={f.organization_id || project?.organization_id} value={f.primary_org_unit_id} onChange={set('primary_org_unit_id')} />
          </Field>
          <Field label="Project manager" optional error={fe('manager_id')}>
            <UserSelect value={f.manager_id} onChange={set('manager_id')} />
          </Field>
          <Field label="Starts" optional error={fe('starts_on')}>
            <Input type="date" value={f.starts_on} onChange={set('starts_on')} />
          </Field>
          <Field label="Ends" optional error={fe('ends_on')}>
            <Input type="date" value={f.ends_on} onChange={set('ends_on')} />
          </Field>
          <div className="flex justify-end gap-2 sm:col-span-2">
            <Button variant="secondary" onClick={() => onOpenChange(false)}>Cancel</Button>
            <Button type="submit" loading={save.isPending}>{project ? 'Save' : 'Create project'}</Button>
          </div>
        </form>
      </DialogContent>
    </Dialog>
  )
}
