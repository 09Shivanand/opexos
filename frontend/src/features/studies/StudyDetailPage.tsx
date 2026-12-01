import { ChevronDown, Map, Timer } from 'lucide-react'
import { useState } from 'react'
import { useParams, useSearchParams } from 'react-router-dom'
import { useApi, useApiMutation } from '@/lib/hooks'
import type { KpiValue, Study, StudyStatus } from '@/lib/domain'
import { STUDY_TRANSITIONS, transitionLabel } from '@/lib/labels'
import { useWsNavigate } from '@/lib/ws'
import { usePermission } from '@/hooks/usePermission'
import { useSessionStore } from '@/stores/session'
import { AnalysisTab } from '@/features/analysis/AnalysisTab'
import { PatternsPanel } from '@/features/ai/PatternsPanel'
import { StudyFindings } from '@/features/findings/StudyFindings'
import { KpiGrid } from '@/features/kpis/KpiGrid'
import { ReportsPanel } from '@/features/reports/ReportsPanel'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { PageHeader } from '@/components/ui/page-header'
import { Note } from '@/components/ui/stat'
import { EmptyState, ErrorState, LoadingState } from '@/components/ui/states'
import { StudyStatusBadge } from '@/components/ui/status-badge'
import { Tabs } from '@/components/ui/tabs'
import { LifecycleStepper } from './LifecycleStepper'
import { ObservationsTab } from './ObservationsTab'
import { StudyOverview } from './StudyOverview'

const CAPTURE_OPEN: StudyStatus[] = ['planned', 'scheduled', 'in_progress']

export function StudyDetailPage() {
  const { id = '' } = useParams()
  const [params, setParams] = useSearchParams()
  const tab = params.get('tab') ?? 'overview'
  const setTab = (t: string) => setParams({ tab: t }, { replace: true })
  const navigate = useWsNavigate()
  const me = useSessionStore((s) => s.session?.user.id)
  const study = useApi<Study>(`/studies/${id}`)
  const kpis = useApi<KpiValue[]>(study.data?.results_visible ? `/studies/${id}/kpis` : null)
  const canManage = usePermission('studies.manage')
  const canObserve = usePermission('studies.observe')
  const canReview = usePermission('studies.review')
  const [pending, setPending] = useState<StudyStatus | null>(null)
  const transition = useApiMutation<{ status: StudyStatus }>('post', `/studies/${id}/transition`, { onSuccess: () => setPending(null) })

  if (study.isLoading) return <LoadingState />
  if (study.error || !study.data) return <ErrorState error={study.error} onRetry={study.refetch} />
  const s = study.data
  const isMember = (s.members ?? []).some((m) => m.user_id === me)
  const canEdit = canManage || ['lead', 'project_manager', 'industrial_engineer', 'analyst'].includes(s.my_role ?? '')
  // Mirrors TransitionStudy: running roles move the study; reviewers sign off (and reopen signed-off work).
  const signOff = (to: StudyStatus) => ['report_generation', 'completed', 'archived'].includes(to) || ['completed', 'archived'].includes(s.status)
  const moves = (STUDY_TRANSITIONS[s.status] ?? []).filter((to) => canEdit || (canReview && isMember && signOff(to)))
  const captureOpen = CAPTURE_OPEN.includes(s.status)
  const isProcess = s.method === 'process'
  const analyses = s.method_info?.analyses ?? []

  return (
    <>
      <PageHeader
        crumbs={[{ label: 'Projects', to: '/projects' }, { label: s.project?.code ?? 'Project', to: `/projects/${s.project_id}` }, { label: s.code }]}
        title={<span className="flex flex-wrap items-center gap-3">{s.name} <StudyStatusBadge status={s.status} /></span>}
        description={<span className="flex flex-wrap items-center gap-2"><Badge tone="primary">{s.method_info?.name ?? s.method}</Badge>{s.org_unit?.name}{s.my_role ? <span className="text-ink-muted">· you are on the team</span> : null}</span>}
        actions={
          <>
            {isProcess && (canEdit || isMember) ? <Button variant="secondary" onClick={() => navigate(`/studies/${s.id}/map`)}><Map /> Process map</Button> : null}
            {captureOpen && canObserve && (isMember || canManage) ? <Button onClick={() => navigate(`/studies/${s.id}/capture`)}><Timer /> Capture</Button> : null}
            {moves.length ? (
              <DropdownMenu>
                <DropdownMenuTrigger asChild><Button variant="secondary">Move study <ChevronDown /></Button></DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                  <DropdownMenuLabel>Change status</DropdownMenuLabel>
                  {moves.map((to) => (
                    <DropdownMenuItem key={to} tone={to === 'cancelled' ? 'danger' : undefined} onSelect={() => setPending(to)}>{transitionLabel(s.status, to)}</DropdownMenuItem>
                  ))}
                </DropdownMenuContent>
              </DropdownMenu>
            ) : null}
          </>
        }
      />
      <div className="mb-5"><LifecycleStepper status={s.status} /></div>
      <Tabs label="Study sections" value={tab} onChange={setTab} className="mb-5" items={[
        { id: 'overview', label: 'Overview' },
        { id: 'observations', label: 'Observations', count: s.captured_observation_count ?? undefined },
        { id: 'analysis', label: 'Analysis', disabled: !s.results_visible },
        { id: 'kpis', label: 'KPIs', disabled: !s.results_visible },
        { id: 'patterns', label: 'Patterns & AI', disabled: !s.results_visible },
        { id: 'findings', label: 'Findings' },
        { id: 'reports', label: 'Reports', disabled: !s.results_visible },
      ]} />
      {!s.results_visible ? <Note className="mb-5">Results become visible to you when the study reaches review.</Note> : null}

      {tab === 'overview' ? <StudyOverview study={s} canEdit={canEdit} /> : null}
      {tab === 'observations' ? <ObservationsTab study={s} /> : null}
      {tab === 'analysis' && s.results_visible ? <AnalysisTab study={s} analyses={analyses} canEdit={canEdit} /> : null}
      {tab === 'kpis' && s.results_visible ? <KpiGrid kpis={kpis.data} empty={`No KPI applies to a ${s.method_info?.name ?? 'study'} yet, or there is not enough data.`} /> : null}
      {tab === 'patterns' && s.results_visible ? <PatternsPanel study={s} /> : null}
      {tab === 'findings' ? <StudyFindings study={s} /> : null}
      {tab === 'reports' && s.results_visible ? <ReportsPanel scope="studies" scopeId={s.id} defaultTemplate={s.method_info?.report_template} /> : null}
      {!['overview', 'observations', 'analysis', 'kpis', 'patterns', 'findings', 'reports'].includes(tab) ? <EmptyState title="Unknown section" /> : null}

      <ConfirmDialog
        open={!!pending}
        onOpenChange={(o) => !o && setPending(null)}
        title={pending ? `${transitionLabel(s.status, pending)}?` : ''}
        description={pending === 'cancelled' ? 'Cancelling stops the study; observations are kept for the record.' : pending === 'data_collection_complete' ? 'Observers can no longer capture. All open capture sessions must be submitted first.' : 'The study moves to the next stage of its lifecycle. Every change is recorded in the audit log.'}
        confirmLabel={pending ? transitionLabel(s.status, pending) : ''}
        tone={pending === 'cancelled' ? 'danger' : 'primary'}
        onConfirm={async () => { await transition.mutateAsync({ status: pending! }).catch(() => undefined) }}
      />
    </>
  )
}
