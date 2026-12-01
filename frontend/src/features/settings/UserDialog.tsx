import { Trash2 } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useQuery } from '@tanstack/react-query'
import { api, ApiError } from '@/lib/api'
import type { Organization, User } from '@/lib/types'
import { usePermission } from '@/hooks/usePermission'
import { useSessionStore } from '@/stores/session'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Field } from '@/components/ui/field'
import { Input, Select } from '@/components/ui/input'
import { FormError } from '@/components/ui/states'
import { toast } from '@/components/ui/toast'
import { useRoles, useSaveUser, type RoleAssignmentInput } from './api'

export function UserDialog({ open, onOpenChange, user }: { open: boolean; onOpenChange: (o: boolean) => void; user?: User }) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      {open ? <UserForm key={user?.id ?? 'new'} onOpenChange={onOpenChange} user={user} /> : null}
    </Dialog>
  )
}

function UserForm({ onOpenChange, user }: { onOpenChange: (o: boolean) => void; user?: User }) {
  const roles = useRoles()
  const orgs = useQuery({
    queryKey: ['organizations', 'options'],
    queryFn: async () => (await api.get<Organization[]>('/organizations', { per_page: 100, sort: 'name' })).data,
  })
  const save = useSaveUser()
  const canAssign = usePermission('roles.assign')
  const me = useSessionStore((s) => s.session?.user.id)
  const [form, setForm] = useState({ name: user?.name ?? '', email: user?.email ?? '', password: '', job_title: user?.job_title ?? '', status: (user?.status ?? 'active') as 'active' | 'inactive' })
  const [assignments, setAssignments] = useState<RoleAssignmentInput[]>(() => user?.roles?.map((r) => ({ role_id: r.id, organization_id: r.organization_id })) ?? [])

  const error = save.error instanceof ApiError ? save.error : null

  const submit = async (e: FormEvent) => {
    e.preventDefault()
    const body = user
      ? { id: user.id, name: form.name, email: form.email, job_title: form.job_title || null, status: form.status, ...(form.password ? { password: form.password } : {}) }
      : { name: form.name, email: form.email, password: form.password, job_title: form.job_title || null }
    const saved = await save.mutateAsync({ ...body, ...(canAssign ? { roles: assignments } : {}) }).catch(() => null)
    if (saved) {
      toast.success(user ? 'User saved' : `${saved.name} added`)
      onOpenChange(false)
    }
  }

  return (
      <DialogContent
        variant="drawer"
        title={user ? `Edit ${user.name}` : 'Add user'}
        description={user ? undefined : 'Share the temporary password with the person securely; they can change it later.'}
        footer={
          <>
            <Button variant="secondary" onClick={() => onOpenChange(false)}>Cancel</Button>
            <Button type="submit" form="user-form" loading={save.isPending}>{user ? 'Save changes' : 'Add user'}</Button>
          </>
        }
      >
        <form id="user-form" onSubmit={submit} className="flex flex-col gap-4">
          {error && error.code !== 'validation_failed' ? <FormError error={error} /> : null}
          <Field label="Full name" error={error?.field('name')}>
            <Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required maxLength={160} />
          </Field>
          <Field label="Email" error={error?.field('email')}>
            <Input type="email" value={form.email} onChange={(e) => setForm({ ...form, email: e.target.value })} required autoComplete="off" />
          </Field>
          <Field label="Job title" optional error={error?.field('job_title')}>
            <Input value={form.job_title} onChange={(e) => setForm({ ...form, job_title: e.target.value })} maxLength={120} />
          </Field>
          <Field
            label={user ? 'New password' : 'Temporary password'}
            optional={!!user}
            hint="At least 12 characters with upper- and lower-case letters and a number."
            error={error?.field('password')}
          >
            <Input type="password" value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} required={!user} autoComplete="new-password" />
          </Field>
          {user ? (
            <Field label="Status" hint={user.id === me ? 'You cannot deactivate your own account.' : 'Inactive users are signed out immediately and cannot sign in.'}>
              <Select value={form.status} onChange={(e) => setForm({ ...form, status: e.target.value as 'active' | 'inactive' })} disabled={user.id === me}>
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
              </Select>
            </Field>
          ) : null}

          {canAssign ? (
            <fieldset className="flex flex-col gap-2">
              <legend className="mb-1 text-sm font-medium text-ink">Roles</legend>
              <p className="text-xs text-ink-muted">Limit a role to one organization to give customer stakeholders access to their own data only.</p>
              {assignments.map((a, i) => (
                <div key={i} className="flex items-center gap-2">
                  <Select aria-label="Role" value={a.role_id} onChange={(e) => setAssignments(assignments.map((x, j) => (j === i ? { ...x, role_id: e.target.value } : x)))}>
                    {roles.data?.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
                  </Select>
                  <Select
                    aria-label="Organization scope"
                    value={a.organization_id ?? ''}
                    onChange={(e) => setAssignments(assignments.map((x, j) => (j === i ? { ...x, organization_id: e.target.value || null } : x)))}
                  >
                    <option value="">All organizations</option>
                    {orgs.data?.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
                  </Select>
                  <Button variant="ghost" size="icon" aria-label="Remove role" onClick={() => setAssignments(assignments.filter((_, j) => j !== i))}>
                    <Trash2 />
                  </Button>
                </div>
              ))}
              {error?.field('roles') || error?.field('roles.0.role_id') ? <p className="text-xs text-danger">{error.field('roles') ?? error.field('roles.0.role_id')}</p> : null}
              <Button
                variant="secondary"
                size="sm"
                className="self-start"
                disabled={!roles.data?.length}
                onClick={() => setAssignments([...assignments, { role_id: roles.data!.find((r) => r.key === 'consultant')?.id ?? roles.data![0]!.id, organization_id: null }])}
              >
                Add role
              </Button>
            </fieldset>
          ) : null}
        </form>
      </DialogContent>
  )
}
