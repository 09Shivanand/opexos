import { useParams } from 'react-router-dom'
import { useApi } from '@/lib/hooks'
import type { KpiValue, StudyStatus } from '@/lib/domain'
import { formatMoney, severityTone, STUDY_STATUS } from '@/lib/labels'
import { WsLink } from '@/lib/ws'
import { KpiGrid } from '@/features/kpis/KpiGrid'
import { BarList } from '@/components/charts/charts'
import { Badge } from '@/components/ui/badge'
import { Card, CardHeader } from '@/components/ui/card'
import { PageHeader } from '@/components/ui/page-header'
import { Note, Stat, StatGrid } from '@/components/ui/stat'
import { ErrorState, LoadingState } from '@/components/ui/states'
import { StudyStatusBadge } from '@/components/ui/status-badge'

interface SiteDashboard {
  site: { id: string; code: string; name: string; level: string | null; units: number }
  studies: { total: number; by_status: Record<string, number>; by_methodology: Record<string, number> }
  highlights: { study: { id: string; code: string; name: string; method: string; status: StudyStatus; unit: string | null }; kpis: KpiValue[] }[]
  findings: { by_severity: { severity: string; semantic: string; count: number }[] }
  actions: { by_status: Record<string, number>; open: number; overdue: number }
  opportunities: { label: string; totals: { method: string; unit: string | null; estimated: number; count: number }[] }
  benefits: { currency: string; expected_annual: number; realised_annual: number }[]
}

const METHOD_NAME: Record<string, string> = { time: 'Time study', motion: 'Motion study', time_motion: 'Time & motion', work_sampling: 'Work sampling', process: 'Process study' }

export function SiteDashboardPage() {
  const { unitId = '' } = useParams()
  const q = useApi<SiteDashboard>(`/dashboards/sites/${unitId}`)
  if (q.isLoading) return <LoadingState />
  if (q.error || !q.data) return <ErrorState error={q.error} onRetry={q.refetch} />
  const d = q.data
  return (
    <>
      <PageHeader crumbs={[{ label: 'Sites', to: '/sites' }, { label: d.site.name }]} title={d.site.name} description={`${d.site.level ?? 'Unit'} ${d.site.code} · includes ${d.site.units} unit(s) below it`} />
      <StatGrid className="mb-5">
        <Stat label="Studies" value={d.studies.total} />
        <Stat label="Open actions" value={d.actions.open} hint={`${d.actions.overdue} overdue`} tone={d.actions.overdue ? 'danger' : undefined} />
        {d.opportunities.totals.map((t) => (
          <Stat key={`${t.method}${t.unit}`} label="Estimated opportunity" value={t.unit && t.unit.length === 3 ? formatMoney(t.estimated, t.unit) : `${t.estimated} ${t.unit ?? ''}`} hint={`${t.count} estimate(s) · not realised`} />
        )).slice(0, 1)}
        {d.benefits[0] ? <Stat label="Verified benefit (annual)" value={formatMoney(d.benefits[0].realised_annual, d.benefits[0].currency)} tone="success" /> : null}
      </StatGrid>
      <Note className="mb-5">{d.opportunities.label}. Estimates and verified benefits are shown separately and never added together.</Note>
      <div className="mb-5 grid gap-5 lg:grid-cols-3">
        <Card><CardHeader title="Studies by methodology" /><div className="p-4"><BarList label="By methodology" items={Object.entries(d.studies.by_methodology).map(([k, v]) => ({ key: k, label: METHOD_NAME[k] ?? k, value: v, display: v }))} /></div></Card>
        <Card><CardHeader title="Studies by status" /><div className="p-4"><BarList label="By status" items={Object.entries(d.studies.by_status).map(([k, v]) => ({ key: k, label: STUDY_STATUS[k as StudyStatus]?.label ?? k, value: v, display: v }))} /></div></Card>
        <Card><CardHeader title="Approved findings" /><div className="flex flex-wrap gap-2 p-4">{d.findings.by_severity.map((f) => <Badge key={f.severity} tone={severityTone(f.semantic)}>{f.severity}: {f.count}</Badge>)}{!d.findings.by_severity.length ? <span className="text-sm text-ink-muted">None yet.</span> : null}</div></Card>
      </div>
      {d.highlights.map((h) => (
        <section key={h.study.id} className="mb-6">
          <h2 className="mb-3 flex flex-wrap items-center gap-2 text-lg font-semibold text-ink"><WsLink to={`/studies/${h.study.id}`} className="hover:underline">{h.study.code} · {h.study.name}</WsLink><StudyStatusBadge status={h.study.status} /><span className="text-sm font-normal text-ink-muted">{h.study.unit}</span></h2>
          <KpiGrid kpis={h.kpis} />
        </section>
      ))}
      {!d.highlights.length ? <Note>KPI highlights appear here once studies of this site reach review.</Note> : null}
    </>
  )
}
