import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { FolderPlus, Plus } from 'lucide-react'
import { useState } from 'react'
import { api } from '@/lib/api'
import type { Project } from '@/lib/domain'
import type { PageMeta } from '@/lib/types'
import { useWsNavigate } from '@/lib/ws'
import { usePermission } from '@/hooks/usePermission'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { DataTable, useTableQuery, type Column } from '@/components/ui/data-table'
import { Select } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { ProjectDialog } from './ProjectDialog'

export const PROJECT_STATUS: Record<string, { label: string; tone: 'neutral' | 'primary' | 'success' | 'warning' | 'danger' }> = {
  draft: { label: 'Draft', tone: 'neutral' },
  active: { label: 'Active', tone: 'primary' },
  on_hold: { label: 'On hold', tone: 'warning' },
  completed: { label: 'Completed', tone: 'success' },
  cancelled: { label: 'Cancelled', tone: 'danger' },
}

export function ProjectsPage() {
  const [query, setQuery] = useTableQuery({ sort: '-created_at' })
  const [status, setStatus] = useState('')
  const [open, setOpen] = useState(false)
  const canManage = usePermission('projects.manage')
  const navigate = useWsNavigate()
  const list = useQuery({
    queryKey: ['/projects', query, status],
    queryFn: async () => {
      const r = await api.get<Project[]>('/projects', { page: query.page, per_page: query.perPage, sort: query.sort, q: query.q, 'filter[status]': status })
      return { data: r.data, meta: r.meta as unknown as PageMeta }
    },
    placeholderData: keepPreviousData,
  })

  const columns: Column<Project>[] = [
    { id: 'code', header: 'Code', sortKey: 'code', cell: (p) => <span className="font-medium text-ink">{p.code}</span> },
    { id: 'name', header: 'Project', sortKey: 'name', cell: (p) => <div><p className="text-ink">{p.name}</p>{p.objective ? <p className="line-clamp-1 text-xs text-ink-muted">{p.objective}</p> : null}</div> },
    { id: 'org', header: 'Organization', hideable: true, cell: (p) => <span className="text-ink-secondary">{p.organization?.name}</span> },
    { id: 'manager', header: 'Manager', hideable: true, cell: (p) => <span className="text-ink-secondary">{p.manager?.name ?? '—'}</span> },
    { id: 'studies', header: 'Studies', numeric: true, cell: (p) => p.studies_count ?? 0 },
    { id: 'status', header: 'Status', cell: (p) => <Badge tone={PROJECT_STATUS[p.status]?.tone}>{PROJECT_STATUS[p.status]?.label ?? p.status}</Badge> },
    { id: 'dates', header: 'Dates', hideable: true, cell: (p) => <span className="tabular text-ink-secondary">{p.starts_on ?? '—'} → {p.ends_on ?? '—'}</span> },
  ]

  return (
    <>
      <PageHeader title="Projects" description="Improvement engagements and the studies that measure them." actions={canManage ? <Button onClick={() => setOpen(true)}><Plus /> New project</Button> : null} />
      <DataTable
        caption="Projects"
        columns={columns}
        rows={list.data?.data}
        meta={list.data?.meta}
        query={query}
        onQueryChange={setQuery}
        getRowId={(p) => p.id}
        isLoading={list.isLoading}
        error={list.error}
        onRetry={list.refetch}
        searchPlaceholder="Search projects"
        onRowClick={(p) => navigate(`/projects/${p.id}`)}
        toolbar={
          <Select aria-label="Status" value={status} onChange={(e) => { setStatus(e.target.value); setQuery({ ...query, page: 1 }) }} className="h-8 w-36 text-sm">
            <option value="">All statuses</option>
            {Object.entries(PROJECT_STATUS).map(([k, v]) => <option key={k} value={k}>{v.label}</option>)}
          </Select>
        }
        empty={{ title: 'No projects yet', description: 'Create a project to plan studies for an improvement engagement.', action: canManage ? <Button onClick={() => setOpen(true)}><FolderPlus /> Create project</Button> : undefined }}
      />
      {open ? <ProjectDialog open={open} onOpenChange={setOpen} /> : null}
    </>
  )
}
