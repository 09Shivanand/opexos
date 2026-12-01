import { useState, type FormEvent } from 'react'
import { ApiError } from '@/lib/api'
import type { Organization } from '@/lib/types'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Field } from '@/components/ui/field'
import { Input, Select, Textarea } from '@/components/ui/input'
import { FormError } from '@/components/ui/states'
import { toast } from '@/components/ui/toast'
import { useSaveOrganization } from './api'

const INDUSTRIES = [
  { value: '', label: 'Not specified' },
  { value: 'chemical', label: 'Chemical' },
  { value: 'pharma', label: 'Pharmaceutical' },
  { value: 'pulp_paper', label: 'Paper & pulp' },
  { value: 'automotive', label: 'Automotive / discrete manufacturing' },
  { value: 'fmcg', label: 'FMCG / food & beverage' },
  { value: 'logistics', label: 'Warehousing & logistics' },
  { value: 'other', label: 'Other' },
]

function OrganizationForm({ onOpenChange, organization }: { onOpenChange: (o: boolean) => void; organization?: Organization }) {
  const save = useSaveOrganization()
  const [form, setForm] = useState({ code: organization?.code ?? '', name: organization?.name ?? '', industry_code: organization?.industry_code ?? '', description: organization?.description ?? '' })

  const error = save.error instanceof ApiError ? save.error : null
  const submit = async (e: FormEvent) => {
    e.preventDefault()
    const saved = await save
      .mutateAsync({ id: organization?.id, code: form.code, name: form.name, industry_code: form.industry_code || null, description: form.description || null })
      .catch(() => null)
    if (saved) {
      toast.success(organization ? 'Organization saved' : 'Organization created')
      onOpenChange(false)
    }
  }

  return (
    <DialogContent
        title={organization ? 'Edit organization' : 'New organization'}
        description="A customer or business whose operations you will study."
        footer={
          <>
            <Button variant="secondary" onClick={() => onOpenChange(false)}>Cancel</Button>
            <Button type="submit" form="org-form" loading={save.isPending}>{organization ? 'Save changes' : 'Create organization'}</Button>
          </>
        }
      >
        <form id="org-form" onSubmit={submit} className="flex flex-col gap-4">
          {error && error.code !== 'validation_failed' ? <FormError error={error} /> : null}
          <div className="grid gap-4 sm:grid-cols-[1fr_2fr]">
            <Field label="Code" hint="Short reference, e.g. DPP" error={error?.field('code')}>
              <Input value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value })} maxLength={40} required />
            </Field>
            <Field label="Name" error={error?.field('name')}>
              <Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} maxLength={160} required />
            </Field>
          </div>
          <Field label="Industry" optional hint="Industry templates use this from Phase 5." error={error?.field('industry_code')}>
            <Select value={form.industry_code} onChange={(e) => setForm({ ...form, industry_code: e.target.value })}>
              {INDUSTRIES.map((i) => <option key={i.value} value={i.value}>{i.label}</option>)}
            </Select>
          </Field>
          <Field label="Description" optional error={error?.field('description')}>
            <Textarea value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} maxLength={1000} />
          </Field>
        </form>
      </DialogContent>
  )
}

export function OrganizationDialog({ open, onOpenChange, organization }: { open: boolean; onOpenChange: (o: boolean) => void; organization?: Organization }) {
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      {open ? <OrganizationForm key={organization?.id ?? 'new'} onOpenChange={onOpenChange} organization={organization} /> : null}
    </Dialog>
  )
}

export function industryLabel(code: string | null): string {
  return INDUSTRIES.find((i) => i.value === code)?.label ?? code ?? 'Not specified'
}
