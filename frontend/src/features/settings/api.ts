import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { api } from '@/lib/api'
import type { AuditLog, OrgLevelType, PageMeta, Permission, Role, User } from '@/lib/types'
import type { TableQuery } from '@/components/ui/data-table'

export function useUsers(q: TableQuery, status: string) {
  return useQuery({
    queryKey: ['users', q, status],
    queryFn: async () => {
      const r = await api.get<User[]>('/users', { page: q.page, per_page: q.perPage, sort: q.sort, q: q.q, 'filter[status]': status })
      return { data: r.data, meta: r.meta as unknown as PageMeta }
    },
    placeholderData: keepPreviousData,
  })
}

export function useRoles() {
  return useQuery({ queryKey: ['roles'], queryFn: async () => (await api.get<Role[]>('/roles')).data })
}

export function usePermissions() {
  return useQuery({ queryKey: ['permissions'], queryFn: async () => (await api.get<Permission[]>('/permissions')).data, staleTime: Infinity })
}

export interface UserInput {
  name?: string
  email?: string
  password?: string
  job_title?: string | null
  status?: 'active' | 'inactive'
}
export type RoleAssignmentInput = { role_id: string; organization_id?: string | null }

export function useSaveUser() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, roles, ...body }: UserInput & { id?: string; roles?: RoleAssignmentInput[] }) => {
      if (!id) return (await api.post<User>('/users', { ...body, roles })).data
      const user = Object.keys(body).length ? (await api.patch<User>(`/users/${id}`, body)).data : null
      if (roles) return (await api.put<User>(`/users/${id}/roles`, { roles })).data
      return user!
    },
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['users'] })
      qc.invalidateQueries({ queryKey: ['roles'] })
      qc.invalidateQueries({ queryKey: ['session'] })
    },
  })
}

export function useSaveRolePermissions() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, permissions }: { id: string; permissions: string[] }) => (await api.put<Role>(`/roles/${id}/permissions`, { permissions })).data,
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: ['roles'] })
      qc.invalidateQueries({ queryKey: ['session'] })
    },
  })
}

export function useSaveLevel() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: async ({ id, ...body }: Partial<OrgLevelType> & { id?: string }) =>
      (id ? await api.patch<OrgLevelType>(`/org-level-types/${id}`, body) : await api.post<OrgLevelType>('/org-level-types', body)).data,
    onSuccess: () => qc.invalidateQueries({ queryKey: ['org-level-types'] }),
  })
}

export function useDeleteLevel() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (id: string) => api.delete(`/org-level-types/${id}`),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['org-level-types'] }),
  })
}

export function useAuditLogs(q: TableQuery, event: string) {
  return useQuery({
    queryKey: ['audit-logs', q, event],
    queryFn: async () => {
      const r = await api.get<AuditLog[]>('/audit-logs', { page: q.page, per_page: q.perPage, 'filter[event]': event })
      return { data: r.data, meta: r.meta as unknown as PageMeta }
    },
    placeholderData: keepPreviousData,
  })
}
