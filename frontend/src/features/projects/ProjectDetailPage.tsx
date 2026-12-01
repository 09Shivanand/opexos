import { Plus } from 'lucide-react'
import { useState } from 'react'
import { useParams } from 'react-router-dom'
import { useApi, useApiMutation } from '@/lib/hooks'
import type { KpiValue, Project, Study } from '@/lib/domain'
import { formatPct } from '@/lib/labels'
import { WsLink, useWsNavigate } from '@/lib/ws'
import { usePermission } from '@/hooks/usePermission'
import { KpiGrid } from '@/features/kpis/KpiGrid'
import { ReportsPanel } from '@/features/reports/ReportsPanel'
import { BarList, RunChart } from '@/components/charts/charts'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { PageHeader } from '@/components/ui/page-header'
import { DescriptionList, Stat, StatGrid } from '@/components/ui/stat'
import { ErrorState, LoadingState } from '@/components/ui/states'
import { StudyStatusBadge } from '@/components/ui/status-badge'
import { SimpleTable } from '@/components/ui/table'
import { Tabs } from '@/components/ui/tabs'
import { PROJECT_STATUS } from './ProjectsPage'
import { ProjectDialog } from './ProjectDialog'
import { severityTone } from '@/lib/labels'

interface ProjectDashboard {
  studies: { id: string; code: string; name: string; method: string; status: Study['status']; planned: number; captured: number; progress: number | null }[]
  kpis: KpiValue[]
  findings: { by_severity: { severity: string; semantic: string; count: number }[]; total: number }
  recommendations: { by_status: Record<string, number> }
  actions: { by_status: Record<string, number>; overdue: number; burndown: { week: string; open: number; planned_open: number }[] }
}

const PROJECT_MOVES: Record<string, string[]> = {
  draft: ['active', 'cancelled'], active: ['on_hold', 'completed', 'cancelled'], on_hold: ['active', 'cancelled'], completed: ['active'], cancelled: [],
}

export function ProjectDetailPage() {
  const { id = '' } = useParams()
  const [tab, setTab] = useState('overview')
  const [edit, setEdit] = useState(false)
  const navigate = useWsNavigate()
  const canManage = usePermission('projects.manage')
  const canStudy = usePermission('studies.manage')
  const project = useApi<Project>(`/projects/${id}`)
  const dash = useApi<ProjectDashboard>(`/dashboards/projects/${id}`)
  const transition = useApiMutation<{ status: string }>('post', `/projects/${id}/transition`)

  if (project.isLoading) return <LoadingState />
  if (project.error || !project.data) return <ErrorState error={project.error} onRetry={project.refetch} />
  const p = project.data
  const d = dash.data
  const actionTotal = Object.values(d?.actions.by_status ?? {}).reduce((a, b) => a + b, 0)

  return (
    <>
      <PageHeader
        crumbs={[{ label: 'Projects', to: '/projects' }, { label: p.code }]}
        title={<span className="flex items-center gap-3">{p.name} <Badge tone={PROJECT_STATUS[p.status]?.tone}>{PROJECT_STATUS[p.status]?.label}</Badge></span>}
        description={p.objective ?? undefined}
        actions={
          <>
            {canStudy ? <Button onClick={() => navigate(`/studies/new?project=${p.id}`)}><Plus /> New study</Button> : null}
            {canManage ? (
              <DropdownMenu>
                <DropdownMenuTrigger asChild><Button variant="secondary">Manage</Button></DropdownMenuTrigger>
                <DropdownMenuContent>
                  <DropdownMenuItem onSelect={() => setEdit(true)}>Edit details</DropdownMenuItem>
                  {(PROJECT_MOVES[p.status] ?? []).map((s) => (
                    <DropdownMenuItem key={s} onSelect={() => transition.mutate({ status: s })}>Set to {PROJECT_STATUS[s]?.label.toLowerCase() ?? s}</DropdownMenuItem>
                  ))}
                </DropdownMenuContent>
              </DropdownMenu>
            ) : null}
          </>
        }
      />
      <Tabs label="Project sections" value={tab} onChange={setTab} className="mb-5" items={[
        { id: 'overview', label: 'Overview' }, { id: 'studies', label: 'Studies', count: d?.studies.length }, { id: 'kpis', label: 'KPIs' }, { id: 'reports', label: 'Reports' },
      ]} />

      {tab === 'overview' ? (
        <div className="flex flex-col gap-5">
          <StatGrid>
            <Stat label="Studies" value={d?.studies.length ?? '—'} hint={`${d?.studies.filter((s) => ['completed', 'archived'].includes(s.status)).length ?? 0} completed`} />
            <Stat label="Findings" value={d?.findings.total ?? '—'} />
            <Stat label="Actions" value={actionTotal} hint={`${(d?.actions.by_status.validated ?? 0) + (d?.actions.by_status.closed ?? 0)} validated or closed`} />
            <Stat label="Overdue actions" value={d?.actions.overdue ?? 0} tone={d?.actions.overdue ? 'danger' : undefined} />
          </StatGrid>
          <div className="grid gap-5 lg:grid-cols-2">
            <Card>
              <CardHeader title="Findings by severity" />
              <div className="p-4">
                <BarList label="Findings by severity" items={(d?.findings.by_severity ?? []).map((r) => ({ key: r.severity, label: r.severity, value: r.count, display: r.count, tone: severityTone(r.semantic) === 'danger' ? 'danger' : severityTone(r.semantic) === 'warning' ? 'warning' : 'primary' }))} />
                {!d?.findings.by_severity.length ? <p className="text-sm text-ink-muted">No findings yet.</p> : null}
              </div>
            </Card>
            <Card>
              <CardHeader title="Open actions by week" description="Open actions at the end of each week." />
              <div className="p-4">
                {d?.actions.burndown.length ? <RunChart label="Open actions per week" points={d.actions.burndown.map((b) => ({ x: Number(b.week.slice(8)), y: b.open, title: `${b.week}: ${b.open} open` }))} yFormat={(v) => v.toFixed(0)} height={180} /> : <p className="text-sm text-ink-muted">No actions yet.</p>}
              </div>
            </Card>
          </div>
          <Card>
            <CardHeader title="Details" />
            <div className="p-4">
              <DescriptionList items={[
                { term: 'Organization', detail: p.organization?.name },
                { term: 'Main location', detail: p.primary_org_unit?.name },
                { term: 'Project manager', detail: p.manager?.name },
                { term: 'Dates', detail: `${p.starts_on ?? '—'} → ${p.ends_on ?? '—'}` },
              ]} />
            </div>
          </Card>
        </div>
      ) : null}

      {tab === 'studies' ? (
        <SimpleTable
          caption="Studies of this project"
          rows={d?.studies ?? []}
          getKey={(s) => s.id}
          onRowClick={(s) => navigate(`/studies/${s.id}`)}
          empty="No studies yet. Create the first one to start measuring."
          columns={[
            { header: 'Code', cell: (s) => <WsLink to={`/studies/${s.id}`} className="font-medium text-primary hover:underline">{s.code}</WsLink> },
            { header: 'Study', cell: (s) => s.name },
            { header: 'Method', cell: (s) => <span className="text-ink-secondary">{s.method.replace('_', ' ')}</span> },
            { header: 'Status', cell: (s) => <StudyStatusBadge status={s.status} /> },
            { header: 'Captured', numeric: true, cell: (s) => `${s.captured} / ${s.planned || '—'}` },
            { header: 'Progress', numeric: true, cell: (s) => formatPct(s.progress, 0) },
          ]}
        />
      ) : null}

      {tab === 'kpis' ? <KpiGrid kpis={d?.kpis} empty="Project KPIs aggregate the studies once they reach review." /> : null}
      {tab === 'reports' ? <ReportsPanel scope="projects" scopeId={p.id} /> : null}
      {edit ? <ProjectDialog open={edit} onOpenChange={setEdit} project={p} /> : null}
    </>
  )
}
