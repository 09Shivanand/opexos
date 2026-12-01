import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { Plus, Timer } from 'lucide-react'
import { useState } from 'react'
import { api } from '@/lib/api'
import type { Study } from '@/lib/domain'
import type { PageMeta } from '@/lib/types'
import { formatPct, STUDY_STATUS } from '@/lib/labels'
import { useWsNavigate } from '@/lib/ws'
import { usePermission } from '@/hooks/usePermission'
import { Button } from '@/components/ui/button'
import { DataTable, useTableQuery, type Column } from '@/components/ui/data-table'
import { Select } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { StudyStatusBadge } from '@/components/ui/status-badge'

export function StudiesPage() {
  const [query, setQuery] = useTableQuery({ sort: '-created_at' })
  const [status, setStatus] = useState('')
  const [method, setMethod] = useState('')
  const canManage = usePermission('studies.manage')
  const navigate = useWsNavigate()
  const list = useQuery({
    queryKey: ['/studies', query, status, method],
    queryFn: async () => {
      const r = await api.get<Study[]>('/studies', { page: query.page, per_page: query.perPage, sort: query.sort, q: query.q, 'filter[status]': status, 'filter[method]': method })
      return { data: r.data, meta: r.meta as unknown as PageMeta }
    },
    placeholderData: keepPreviousData,
  })

  const columns: Column<Study>[] = [
    { id: 'code', header: 'Code', sortKey: 'code', cell: (s) => <span className="font-medium text-ink">{s.code}</span> },
    { id: 'name', header: 'Study', sortKey: 'name', cell: (s) => <div><p className="text-ink">{s.name}</p><p className="text-xs text-ink-muted">{s.project?.name}</p></div> },
    { id: 'method', header: 'Methodology', cell: (s) => <span className="text-ink-secondary">{s.method_info?.name ?? s.method}</span> },
    { id: 'unit', header: 'Location', hideable: true, cell: (s) => <span className="text-ink-secondary">{s.org_unit?.name}</span> },
    { id: 'status', header: 'Status', sortKey: 'status', cell: (s) => <StudyStatusBadge status={s.status} /> },
    { id: 'progress', header: 'Captured', numeric: true, cell: (s) => <span title={`${s.captured_observation_count ?? 0} of ${s.planned_observation_count} planned`}>{s.captured_observation_count ?? 0} · {formatPct(s.progress, 0)}</span> },
    { id: 'starts', header: 'Starts', sortKey: 'starts_on', hideable: true, cell: (s) => <span className="tabular text-ink-secondary">{s.starts_on ?? '—'}</span> },
  ]

  return (
    <>
      <PageHeader title="Studies" description="Time, motion, work-sampling and process studies across your projects." actions={canManage ? <Button onClick={() => navigate('/studies/new')}><Plus /> New study</Button> : null} />
      <DataTable
        caption="Studies"
        columns={columns}
        rows={list.data?.data}
        meta={list.data?.meta}
        query={query}
        onQueryChange={setQuery}
        getRowId={(s) => s.id}
        isLoading={list.isLoading}
        error={list.error}
        onRetry={list.refetch}
        searchPlaceholder="Search studies"
        onRowClick={(s) => navigate(`/studies/${s.id}`)}
        toolbar={
          <>
            <Select aria-label="Status" value={status} onChange={(e) => { setStatus(e.target.value); setQuery({ ...query, page: 1 }) }} className="h-8 w-44 text-sm">
              <option value="">All statuses</option>
              {Object.entries(STUDY_STATUS).map(([k, v]) => <option key={k} value={k}>{v.label}</option>)}
            </Select>
            <Select aria-label="Methodology" value={method} onChange={(e) => { setMethod(e.target.value); setQuery({ ...query, page: 1 }) }} className="h-8 w-44 text-sm">
              <option value="">All methodologies</option>
              <option value="time">Time study</option>
              <option value="motion">Motion study</option>
              <option value="time_motion">Time &amp; motion</option>
              <option value="work_sampling">Work sampling</option>
              <option value="process">Process study</option>
            </Select>
          </>
        }
        empty={{ title: 'No studies yet', description: 'Studies measure how work is done today. Start with a methodology and a scope.', action: canManage ? <Button onClick={() => navigate('/studies/new')}><Timer /> Plan a study</Button> : undefined }}
      />
    </>
  )
}
