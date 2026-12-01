// API resource shapes (mirror backend Http/Resources). Keep in sync with docs/api/openapi.yaml.

export interface Tenant {
  id: string
  slug: string
  name: string
  status: 'active' | 'suspended' | 'pending_deletion'
  is_demo: boolean
  locale: string
  timezone: string
  currency: string
  unit_system: 'metric' | 'imperial'
  date_format: string
  branding: Record<string, unknown>
  created_at: string | null
}

export interface RoleAssignment {
  id: string
  key: string
  name: string
  organization_id: string | null
}

export interface User {
  id: string
  name: string
  email: string
  job_title: string | null
  status: 'active' | 'inactive'
  is_platform_admin: boolean
  locale: string | null
  timezone: string | null
  last_login_at: string | null
  created_at: string | null
  roles?: RoleAssignment[]
}

export interface Session {
  user: User
  tenant: Tenant | null
  permissions: string[]
  /** null = all organizations, list = only these */
  permission_scopes: Record<string, string[] | null>
}

export interface LoginResult extends Session {
  token: string
  token_type: 'Bearer'
  expires_at: string
}

export interface Organization {
  id: string
  code: string
  name: string
  industry_code: string | null
  description: string | null
  status: 'active' | 'archived'
  org_units_count?: number
  created_at: string
  updated_at: string
}

export interface OrgLevelType {
  id: string
  code: string
  name: string
  plural_name: string
  sort_order: number
  allows_root: boolean
  allowed_parent_codes: string[]
}

export interface OrgUnit {
  id: string
  organization_id: string
  parent_id: string | null
  level?: { id: string; code: string; name: string }
  level_type_id: string
  code: string
  name: string
  description: string | null
  status: 'active' | 'inactive'
  depth: number
  ancestor_ids: string[]
  sort_order: number
  children_count?: number
  custom_fields: Record<string, unknown>
  created_at: string
  updated_at: string
}

export interface Role {
  id: string
  key: string
  name: string
  description: string | null
  is_system: boolean
  is_locked: boolean
  users_count?: number
  permissions?: string[]
}

export interface Permission {
  key: string
  module: string
  description: string
}

export interface AuditLog {
  id: string
  event: string
  actor: { id: string; name: string } | null
  subject: { type: string; id: string; label: string | null } | null
  old_values: Record<string, unknown> | null
  new_values: Record<string, unknown> | null
  metadata: Record<string, unknown> | null
  ip_address: string | null
  request_id: string | null
  created_at: string
}

export interface PageMeta {
  page: number
  per_page: number
  total: number
  last_page: number
}

export interface Paginated<T> {
  data: T[]
  meta: PageMeta
}
