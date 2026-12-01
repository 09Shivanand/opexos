import {
  Boxes, Building2, ClipboardCheck, ClipboardList, Database, FileText, FolderKanban, Gauge, KanbanSquare, Layers, Lightbulb, MapPinned,
  ScrollText, ServerCog, ShieldCheck, Sparkles, Workflow, SlidersHorizontal, Timer, Users, LockKeyhole, Palette, type LucideIcon } from 'lucide-react'

export interface NavItem {
  /** Workspace-relative path (prefixed with /{workspace} at render) or absolute for platform */
  to: string
  label: string
  icon: LucideIcon
  /** Shown only when the user holds this permission (UI only; the API enforces it). */
  permission?: string
  platformOnly?: boolean
}

export interface NavGroup {
  label?: string
  items: NavItem[]
}

export const workspaceNav: NavGroup[] = [
  {
    items: [
      { to: '/', label: 'Dashboard', icon: Gauge },
      { to: '/sites', label: 'Sites', icon: MapPinned, permission: 'org_units.view' },
    ],
  },
  {
    label: 'Studies',
    items: [
      { to: '/projects', label: 'Projects', icon: FolderKanban, permission: 'projects.view' },
      { to: '/studies', label: 'Studies', icon: Timer, permission: 'studies.view' },
    ],
  },
  {
    label: 'Improvement',
    items: [
      { to: '/findings', label: 'Findings', icon: Lightbulb, permission: 'findings.view' },
      { to: '/actions', label: 'Actions', icon: KanbanSquare, permission: 'actions.view' },
      { to: '/reports', label: 'Reports', icon: FileText, permission: 'reports.view' },
      { to: '/ai', label: 'AI review', icon: Sparkles, permission: 'ai.review' },
    ],
  },
  {
    label: 'Configuration',
    items: [
      { to: '/organizations', label: 'Organizations', icon: Building2, permission: 'organizations.view' },
      { to: '/processes', label: 'Process library', icon: Workflow, permission: 'processes.view' },
      { to: '/settings/master-data', label: 'Master data', icon: Database, permission: 'operators.view' },
      { to: '/settings/templates', label: 'Industry templates', icon: Boxes, permission: 'configuration.manage' },
      { to: '/settings/kpis', label: 'KPI definitions', icon: ClipboardCheck, permission: 'kpis.manage' },
      { to: '/settings/ai', label: 'AI settings', icon: SlidersHorizontal, permission: 'ai.manage' },
    ],
  },
  {
    label: 'Workspace settings',
    items: [
      { to: '/settings/users', label: 'Users', icon: Users, permission: 'users.view' },
      { to: '/settings/roles', label: 'Roles & permissions', icon: ShieldCheck, permission: 'roles.view' },
      { to: '/settings/hierarchy', label: 'Hierarchy levels', icon: Layers, permission: 'configuration.manage' },
      { to: '/settings/branding', label: 'Branding', icon: Palette, permission: 'branding.manage' },
      { to: '/settings/security', label: 'Security & data', icon: LockKeyhole, permission: 'workspace.manage' },
      { to: '/settings/audit', label: 'Audit log', icon: ScrollText, permission: 'audit.view' },
    ],
  },
]

export const platformNav: NavGroup[] = [
  { items: [{ to: '/platform/tenants', label: 'Workspaces', icon: ServerCog, platformOnly: true }] },
  { label: 'Reference', items: [{ to: '/platform/about', label: 'Platform status', icon: ClipboardList, platformOnly: true }] },
]
