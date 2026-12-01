import { forwardRef, type SelectHTMLAttributes } from 'react'
import { useApi } from '@/lib/hooks'
import type { Organization, OrgUnit, User } from '@/lib/types'
import type { ClassificationScheme } from '@/lib/domain'
import { Select } from '@/components/ui/input'

type SelectProps = Omit<SelectHTMLAttributes<HTMLSelectElement>, 'children'> & { placeholder?: string }

export function useOrganizationsList() {
  return useApi<Organization[]>('/organizations', { per_page: 100, sort: 'name', 'filter[status]': 'active' })
}

export function useOrgUnits(organizationId: string | null | undefined) {
  return useApi<OrgUnit[]>(organizationId ? '/org-units' : null, { per_page: 100, sort: 'name', 'filter[organization_id]': organizationId ?? '' })
}

export function useUsers() {
  return useApi<User[]>('/users', { per_page: 100, sort: 'name', 'filter[status]': 'active' })
}

export interface ProcessNodeLite {
  id: string
  code: string
  name: string
  parent_id: string | null
  depth?: number
  level?: { code: string; name: string; capturable?: boolean }
}

export function useProcessNodes(organizationId: string | null | undefined) {
  // The tree endpoint returns the whole library (lists are paginated at 100).
  return useApi<ProcessNodeLite[]>(organizationId ? '/process-nodes/tree' : null, { organization_id: organizationId ?? '' })
}

export function useClassifications() {
  return useApi<ClassificationScheme[]>('/classifications', { per_page: 100 }, { key: ['classifications'] })
}

/** Values of a scheme by code (industry scheme first, generic as fallback). */
export function schemeValues(schemes: ClassificationScheme[] | undefined, code: string) {
  return (schemes ?? []).filter((s) => s.code === code && s.active).flatMap((s) => s.values.filter((v) => v.active))
}

export const OrganizationSelect = forwardRef<HTMLSelectElement, SelectProps>(({ placeholder = 'Choose an organization', ...props }, ref) => {
  const { data } = useOrganizationsList()
  return (
    <Select ref={ref} {...props}>
      <option value="">{placeholder}</option>
      {(data ?? []).map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
    </Select>
  )
})
OrganizationSelect.displayName = 'OrganizationSelect'

export const OrgUnitSelect = forwardRef<HTMLSelectElement, SelectProps & { organizationId: string | null | undefined }>(({ organizationId, placeholder = 'Choose a location in the hierarchy', ...props }, ref) => {
  const { data } = useOrgUnits(organizationId)
  const units = treeOrder(data ?? [])
  return (
    <Select ref={ref} disabled={!organizationId} {...props}>
      <option value="">{placeholder}</option>
      {units.map((u) => (
        <option key={u.id} value={u.id}>{'  '.repeat(u.depth ?? 0)}{u.code} · {u.name}</option>
      ))}
    </Select>
  )
})
OrgUnitSelect.displayName = 'OrgUnitSelect'

export const UserSelect = forwardRef<HTMLSelectElement, SelectProps>(({ placeholder = 'Choose a person', ...props }, ref) => {
  const { data } = useUsers()
  return (
    <Select ref={ref} {...props}>
      <option value="">{placeholder}</option>
      {(data ?? []).map((u) => <option key={u.id} value={u.id}>{u.name}{u.job_title ? ` — ${u.job_title}` : ''}</option>)}
    </Select>
  )
})
UserSelect.displayName = 'UserSelect'

export const ClassificationSelect = forwardRef<HTMLSelectElement, SelectProps & { scheme: string }>(({ scheme, placeholder = 'Not set', ...props }, ref) => {
  const { data } = useClassifications()
  return (
    <Select ref={ref} {...props}>
      <option value="">{placeholder}</option>
      {schemeValues(data, scheme).map((v) => <option key={v.id} value={v.id}>{v.label}</option>)}
    </Select>
  )
})
ClassificationSelect.displayName = 'ClassificationSelect'

/** Depth-first order so children follow their parent in flat lists. */
export function treeOrder<T extends { id: string; parent_id: string | null; sort_order?: number; name: string }>(items: T[]): T[] {
  const byParent = new Map<string | null, T[]>()
  const ids = new Set(items.map((i) => i.id))
  for (const i of items) {
    const key = i.parent_id && ids.has(i.parent_id) ? i.parent_id : null
    byParent.set(key, [...(byParent.get(key) ?? []), i])
  }
  const out: T[] = []
  const walk = (parent: string | null) => {
    for (const i of (byParent.get(parent) ?? []).sort((a, b) => (a.sort_order ?? 0) - (b.sort_order ?? 0) || a.name.localeCompare(b.name))) {
      out.push(i)
      walk(i.id)
    }
  }
  walk(null)
  return out
}
