import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '@/lib/api'
import type { Organization, OrgLevelType, OrgUnit, PageMeta } from '@/lib/types'
import type { TableQuery } from '@/components/ui/data-table'

export const orgKeys = {
  all: ['organizations'] as const,
  list: (q: TableQuery, status: string) => ['organizations', 'list', q, status] as const,
  one: (id: string) => ['organizations', id] as const,
  tree: (id: string) => ['org-units', 'tree', id] as const,
  levels: ['org-level-types'] as const,
}

export function useOrganizations(q: TableQuery, status = '') {
  return useQuery({
    queryKey: orgKeys.list(q, status),
    queryFn: async () => {
      const r = await api.get<Organization[]>('/organizations', { page: q.page, per_page: q.perPage, sort: q.sort, q: q.q, 'filter[status]': status })
      return { data: r.data, meta: r.meta as unknown as PageMeta }
    },
    placeholderData: keepPreviousData,
  })
}

export function useOrganization(id: string) {
  return useQuery({ queryKey: orgKeys.one(id), queryFn: async () => (await api.get<Organization>(`/organizations/${id}`)).data })
}

export function useOrgTree(organizationId: string) {
  return useQuery({
    queryKey: orgKeys.tree(organizationId),
    queryFn: async () => (await api.get<OrgUnit[]>('/org-units/tree', { organization_id: organizationId })).data,
  })
}

export function useLevelTypes() {
  return useQuery({ queryKey: orgKeys.levels, queryFn: async () => (await api.get<OrgLevelType[]>('/org-level-types')).data, staleTime: 5 * 60_000 })
}

export type OrganizationInput = Pick<Organization, 'code' | 'name'> & Partial<Pick<Organization, 'industry_code' | 'description' | 'status'>>

export function useSaveOrganization() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, ...body }: OrganizationInput & { id?: string }) =>
      (id ? await api.patch<Organization>(`/organizations/${id}`, body) : await api.post<Organization>('/organizations', body)).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: orgKeys.all }),
  })
}

export function useDeleteOrganization() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => api.delete(`/organizations/${id}`),
    onSuccess: () => qc.invalidateQueries({ queryKey: orgKeys.all }),
  })
}

export interface OrgUnitInput {
  organization_id?: string
  parent_id?: string | null
  level_type_id?: string
  code?: string
  name?: string
  description?: string | null
  status?: 'active' | 'inactive'
}

export function useSaveOrgUnit(organizationId: string) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, ...body }: OrgUnitInput & { id?: string }) =>
      (id ? await api.patch<OrgUnit>(`/org-units/${id}`, body) : await api.post<OrgUnit>('/org-units', { ...body, organization_id: organizationId })).data,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: orgKeys.tree(organizationId) })
      qc.invalidateQueries({ queryKey: orgKeys.all })
    },
  })
}

export function useDeleteOrgUnit(organizationId: string) {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => api.delete(`/org-units/${id}`),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: orgKeys.tree(organizationId) })
      qc.invalidateQueries({ queryKey: orgKeys.all })
    },
  })
}
