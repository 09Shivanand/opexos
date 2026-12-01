import { AlertTriangle, Timer } from 'lucide-react'
import { useState } from 'react'
import { useApi } from '@/lib/hooks'
import type { KpiValue, StudyStatus } from '@/lib/domain'
import { formatMoney, formatPct, formatValue, severityTone, STUDY_STATUS } from '@/lib/labels'
import { formatRelative } from '@/lib/format'
import { WsLink } from '@/lib/ws'
import { usePermission } from '@/hooks/usePermission'
import { useSessionStore } from '@/stores/session'
import { BarList } from '@/components/charts/charts'
import { Badge } from '@/components/ui/badge'
import { Card, CardHeader } from '@/components/ui/card'
import { Stat, StatGrid } from '@/components/ui/stat'
import { EmptyState, LoadingState } from '@/components/ui/states'
import { ActionStatusBadge, StudyStatusBadge } from '@/components/ui/status-badge'
import { Tabs } from '@/components/ui/tabs'
import { GettingStarted } from './GettingStarted'
import type { ActionStatus } from '@/lib/domain'

interface Consultant {
  studies: { id: string; code: string; name: string; method: string; status: StudyStatus; role: string | null; project: { id: string; name: string }; planned: number; captured: number; captured_today: number; progress: number | null; last_capture_at: string | null; ends_on: string | null }[]
  review: { findings: { id: string; title: string }[]; recommendations: { id: string; title: string; origin: string }[]; ai_suggestions: { id: string; title: string }[]; ai_classifications: number }
  actions: { id: string; title: string; status: ActionStatus; due_on: string | null; overdue: boolean }[]
}

interface Executive {
  projects: { total: number; active: number }
  studies: { total: number; in_progress: number; completed: number; completion: number | null; by_status: Record<string, number> }
  kpis: { definition: KpiValue['definition']; projects: { project: { id: string; code: string; name: string }; value: number | null; status: string | null }[] }[]
  findings: { by_status: Record<string, number>; major: { id: string; title: string; severity: string | null; severity_semantic: string | null; study: { id: string; code: string } }[] }
  actions: { by_status: Record<string, number>; open: number; overdue_count: number; overdue: { id: string; title: string; owner: string | null; due_on: string; days_overdue: number }[] }
  benefits: { by_currency: { currency: string; expected_annual: number; realised_annual: number; count: number; verified: number }[] }
}

export function DashboardPage() {
  const session = useSessionStore((s) => s.session)
  const observe = usePermission('studies.observe')
  const manage = usePermission('studies.manage')
  const writeFindings = usePermission('findings.manage')
  const viewProjects = usePermission('projects.view')
  const viewFindings = usePermission('findings.view')
  const doesWork = observe || manage || writeFindings
  const seesProgramme = viewProjects && viewFindings
  const [tab, setTab] = useState(doesWork ? 'work' : 'programme')
  const first = session?.user.name.split(' ')[0]
  const admin = usePermission('workspace.manage')

  return (
    <>
      <header className="mb-5">
        <h1 className="text-2xl font-semibold tracking-tight text-ink">Good to see you{first ? `, ${first}` : ''}</h1>
        <p className="mt-1 text-base text-ink-secondary">{session?.tenant?.name}</p>
      </header>
      {admin ? <GettingStarted /> : null}
      {doesWork && seesProgramme ? <Tabs label="Dashboard" value={tab} onChange={setTab} className="mb-5" items={[{ id: 'work', label: 'My work' }, { id: 'programme', label: 'Programme' }]} /> : null}
      {tab === 'work' && doesWork ? <MyWork /> : null}
      {(tab === 'programme' || !doesWork) && seesProgramme ? <Programme /> : null}
      {!doesWork && !seesProgramme ? <EmptyState title="Nothing to show yet" description="Your role does not include studies or results. Ask your workspace administrator if that seems wrong." /> : null}
    </>
  )
}

function MyWork() {
  const q = useApi<Consultant>('/dashboards/consultant')
  if (q.isLoading) return <LoadingState />
  const d = q.data
  if (!d) return null
  const reviewCount = d.review.findings.length + d.review.recommendations.length + d.review.ai_suggestions.length + d.review.ai_classifications
  return (
    <div className="flex flex-col gap-5">
      <StatGrid>
        <Stat label="My active studies" value={d.studies.length} />
        <Stat label="Captured today" value={d.studies.reduce((a, s) => a + s.captured_today, 0)} />
        <Stat label="Waiting for my review" value={reviewCount} tone={reviewCount ? 'warning' : undefined} />
        <Stat label="My open actions" value={d.actions.length} hint={`${d.actions.filter((a) => a.overdue).length} overdue`} tone={d.actions.some((a) => a.overdue) ? 'danger' : undefined} />
      </StatGrid>
      <div className="grid gap-5 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader title="My studies" description="Studies where you are on the team and that are not closed." />
          {d.studies.length ? (
            <ul className="divide-y divide-line">
              {d.studies.map((s) => (
                <li key={s.id} className="flex flex-wrap items-center gap-3 px-4 py-3">
                  <div className="min-w-0 flex-1">
                    <WsLink to={`/studies/${s.id}`} className="font-medium text-ink hover:underline">{s.code} · {s.name}</WsLink>
                    <p className="text-xs text-ink-muted">{s.project.name} · {s.role?.replace(/_/g, ' ')} · last capture {formatRelative(s.last_capture_at)}</p>
                  </div>
                  <StudyStatusBadge status={s.status} />
                  <div className="w-32">
                    <div className="h-1.5 rounded-full bg-surface-sunken"><div className="h-1.5 rounded-full bg-primary" style={{ width: `${(s.progress ?? 0) * 100}%` }} /></div>
                    <p className="tabular mt-0.5 text-right text-xs text-ink-muted">{s.captured} / {s.planned || '—'}</p>
                  </div>
                  {['planned', 'scheduled', 'in_progress'].includes(s.status) ? <WsLink to={`/studies/${s.id}/capture`} className="inline-flex items-center gap-1 rounded-md bg-primary px-2.5 py-1.5 text-sm font-medium text-white"><Timer className="size-4" /> Capture</WsLink> : null}
                </li>
              ))}
            </ul>
          ) : <p className="px-4 py-6 text-sm text-ink-muted">No active studies assigned to you.</p>}
        </Card>
        <div className="flex flex-col gap-5">
          <Card>
            <CardHeader title="Waiting for my review" />
            <ul className="divide-y divide-line text-sm">
              {d.review.findings.map((f) => <li key={f.id} className="px-4 py-2"><Badge tone="warning">Finding</Badge> <WsLink to={`/findings/${f.id}`} className="hover:underline">{f.title}</WsLink></li>)}
              {d.review.recommendations.map((r) => <li key={r.id} className="px-4 py-2"><Badge tone="warning">Approve</Badge> {r.title}</li>)}
              {d.review.ai_suggestions.map((r) => <li key={r.id} className="px-4 py-2"><Badge tone="intel">AI proposal</Badge> {r.title}</li>)}
              {d.review.ai_classifications ? <li className="px-4 py-2"><WsLink to="/ai" className="text-primary hover:underline">{d.review.ai_classifications} AI classification suggestion(s)</WsLink></li> : null}
              {!reviewCount ? <li className="px-4 py-4 text-ink-muted">Nothing waiting.</li> : null}
            </ul>
          </Card>
          <Card>
            <CardHeader title="My actions" actions={<WsLink to="/actions" className="text-sm text-primary hover:underline">Board</WsLink>} />
            <ul className="divide-y divide-line text-sm">
              {d.actions.map((a) => (
                <li key={a.id} className="flex items-center justify-between gap-2 px-4 py-2">
                  <WsLink to={`/actions?open=${a.id}`} className="min-w-0 truncate hover:underline">{a.title}</WsLink>
                  <span className="flex shrink-0 items-center gap-1">{a.overdue ? <AlertTriangle className="size-4 text-danger" aria-label="Overdue" /> : null}<ActionStatusBadge status={a.status} /></span>
                </li>
              ))}
              {!d.actions.length ? <li className="px-4 py-4 text-ink-muted">No open actions.</li> : null}
            </ul>
          </Card>
        </div>
      </div>
    </div>
  )
}

export function Programme() {
  const q = useApi<Executive>('/dashboards/executive')
  if (q.isLoading) return <LoadingState />
  const d = q.data
  if (!d) return null
  return (
    <div className="flex flex-col gap-5">
      <StatGrid>
        <Stat label="Active projects" value={d.projects.active} hint={`${d.projects.total} in total`} />
        <Stat label="Studies completed" value={formatPct(d.studies.completion, 0)} hint={`${d.studies.completed} of ${d.studies.total} · ${d.studies.in_progress} capturing`} />
        <Stat label="Open actions" value={d.actions.open} hint={`${d.actions.overdue_count} overdue`} tone={d.actions.overdue_count ? 'danger' : undefined} />
        {d.benefits.by_currency[0] ? (
          <Stat label="Verified benefit (annual)" value={formatMoney(d.benefits.by_currency[0].realised_annual, d.benefits.by_currency[0].currency)} hint={`target ${formatMoney(d.benefits.by_currency[0].expected_annual, d.benefits.by_currency[0].currency)}`} tone="success" />
        ) : <Stat label="Verified benefit" value="—" hint="Benefits are counted once verified" />}
      </StatGrid>
      <div className="grid gap-5 lg:grid-cols-2">
        <Card>
          <CardHeader title="Studies by status" />
          <div className="p-4">
            <BarList label="Studies by status" items={Object.entries(d.studies.by_status).map(([k, v]) => ({ key: k, label: STUDY_STATUS[k as StudyStatus]?.label ?? k, value: v, display: v }))} />
          </div>
        </Card>
        <Card>
          <CardHeader title="Major findings" description="Approved findings rated high or critical." />
          <ul className="divide-y divide-line text-sm">
            {d.findings.major.map((f) => (
              <li key={f.id} className="flex items-center gap-2 px-4 py-2">
                <Badge tone={severityTone(f.severity_semantic)}>{f.severity}</Badge>
                <WsLink to={`/findings/${f.id}`} className="min-w-0 flex-1 truncate hover:underline">{f.title}</WsLink>
                <span className="text-xs text-ink-muted">{f.study.code}</span>
              </li>
            ))}
            {!d.findings.major.length ? <li className="px-4 py-4 text-ink-muted">None so far.</li> : null}
          </ul>
        </Card>
      </div>
      {d.kpis.length ? (
        <Card>
          <CardHeader title="Key KPIs by project" />
          <div className="overflow-x-auto">
            <table className="w-full text-sm">
              <thead><tr className="border-b border-line text-left text-xs text-ink-secondary"><th className="px-4 py-2 font-medium">KPI</th>{(d.kpis[0]?.projects ?? []).map((p) => <th key={p.project.id} className="px-4 py-2 text-right font-medium">{p.project.code}</th>)}</tr></thead>
              <tbody>
                {d.kpis.slice(0, 10).map((k) => (
                  <tr key={k.definition.code} className="border-b border-line last:border-0">
                    <td className="px-4 py-2 text-ink">{k.definition.name}</td>
                    {k.projects.map((p) => <td key={p.project.id} className={`tabular px-4 py-2 text-right ${p.status === 'critical' ? 'text-danger' : p.status === 'warning' ? 'text-warning' : ''}`}>{formatValue(p.value, k.definition.display_format, k.definition.unit)}</td>)}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>
      ) : null}
      {d.actions.overdue.length ? (
        <Card>
          <CardHeader title="Overdue actions" />
          <ul className="divide-y divide-line text-sm">
            {d.actions.overdue.map((a) => (
              <li key={a.id} className="flex items-center justify-between gap-2 px-4 py-2">
                <WsLink to={`/actions?open=${a.id}`} className="hover:underline">{a.title}</WsLink>
                <span className="text-xs text-danger">{a.owner} · {a.days_overdue} days late</span>
              </li>
            ))}
          </ul>
        </Card>
      ) : null}
    </div>
  )
}
