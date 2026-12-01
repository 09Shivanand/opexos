import { RefreshCw } from 'lucide-react'
import { useState, type ReactElement } from 'react'
import { useApi, useApiMutation } from '@/lib/hooks'
import type { Study } from '@/lib/domain'
import { ANALYSIS_LABEL, formatPct, formatSeconds } from '@/lib/labels'
import { formatDateTime } from '@/lib/format'
import { Button } from '@/components/ui/button'
import { Select } from '@/components/ui/input'
import { Stat, StatGrid } from '@/components/ui/stat'
import { EmptyState, ErrorState, LoadingState } from '@/components/ui/states'
import { Tabs } from '@/components/ui/tabs'
import { BottleneckView, ComparisonView, CycleView, DelaysView, MotionView, ProcessView, SampleSizeView, SamplingView, TimeView, ValueView, type A } from './views'
import { LineBalanceView, SmedView } from './planners'
import { OeeView } from './oee'

export function useAnalysis(studyId: string, kind: string, query?: Record<string, string>) {
  return useApi<A>(`/studies/${studyId}/analysis/${kind}`, query)
}

export function Summary({ study }: { study: Study }) {
  const q = useAnalysis(study.id, 'summary')
  const s = q.data as Record<string, number | null> | undefined
  if (!s) return null
  const tiles: [string, string, string?][] = []
  const add = (label: string, v: string, hint?: string) => tiles.push([label, v, hint])
  add('Observations', String(s.observation_count ?? 0))
  if (s.cycle_mean_s !== null && s.cycle_mean_s !== undefined) add('Mean cycle', formatSeconds(s.cycle_mean_s), `median ${formatSeconds(s.cycle_median_s)} · CV ${formatPct(s.cycle_cv)}`)
  if (s.standard_time_s) add('Standard time', formatSeconds(s.standard_time_s))
  if (!['process', 'oee'].includes(study.method) && s.va_share !== null && s.va_share !== undefined) add('Value-adding', formatPct(s.va_share), `waiting ${formatPct(s.waiting_share)}`)
  if (s.distance_per_cycle_m) add('Distance per cycle', `${s.distance_per_cycle_m} m`)
  if (s.utilisation !== null && s.utilisation !== undefined) add('Utilisation', formatPct(s.utilisation), `${s.samples} snapshots`)
  if (s.lead_time_mean_s !== null && s.lead_time_mean_s !== undefined) add('Mean lead time', formatSeconds(s.lead_time_mean_s), `${s.cases} cases`)
  if (s.process_efficiency !== null && s.process_efficiency !== undefined) add('Process efficiency', formatPct(s.process_efficiency), `${s.handoffs_mean?.toFixed(1)} handoffs · ${s.rework_mean?.toFixed(2)} rework per case`)
  if (s.changeovers) add('Changeovers', String(s.changeovers), `mean ${formatSeconds(s.changeover_mean_s)}`)
  if (s.internal_s !== null && s.internal_s !== undefined) add('Machine stopped', formatSeconds(s.internal_s), s.internal_reduction_share ? `${formatPct(s.internal_reduction_share)} less with the plan` : 'per changeover')
  if (s.takt_s !== null && s.takt_s !== undefined) add('Takt', formatSeconds(s.takt_s), s.min_stations ? `min. ${s.min_stations} stations` : undefined)
  if (s.line_cycle_time_s !== null && s.line_cycle_time_s !== undefined) add('Line cycle', formatSeconds(s.line_cycle_time_s), `efficiency ${formatPct(s.balance_efficiency)}`)
  if (s.oee !== null && s.oee !== undefined) add('OEE', formatPct(s.oee), `A ${formatPct(s.availability)} · P ${formatPct(s.performance)} · Q ${formatPct(s.quality)}`)
  if (s.outlier_count && study.method !== 'oee') add('Outliers', String(s.outlier_count), 'kept unless excluded')
  return (
    <StatGrid className="mb-5">
      {tiles.slice(0, 8).map(([l, v, h]) => <Stat key={l} label={l} value={v} hint={h} />)}
    </StatGrid>
  )
}

const VIEWS: Record<string, (p: { study: Study; data: A; canEdit?: boolean }) => ReactElement> = {
  smed: SmedView, 'line-balance': LineBalanceView, oee: OeeView,
  time: TimeView, cycle: CycleView, value: ValueView, motion: MotionView, delays: DelaysView, sampling: SamplingView, process: ProcessView,
  bottleneck: BottleneckView, 'sample-size': SampleSizeView,
}

export function AnalysisTab({ study, analyses, canEdit = false }: { study: Study; analyses: string[]; canEdit?: boolean }) {
  const kinds = analyses.filter((k) => k !== 'summary')
  const [kind, setKind] = useState(kinds[0] ?? 'time')
  const [dimension, setDimension] = useState('operator')
  const query = kind === 'comparison' ? { dimension } : undefined
  const q = useApi<A>(`/studies/${study.id}/analysis/${kind}`, query, { key: [`/studies/${study.id}/analysis`, kind, dimension] })
  const recompute = useApiMutation('post', `/studies/${study.id}/analysis/recompute`, { invalidate: [`/studies/${study.id}`], success: 'Analysis recomputed from the current observations.' })

  if (!kinds.length) return <EmptyState title="No analyses for this methodology" />
  const View = VIEWS[kind]
  return (
    <div>
      <Summary study={study} />
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <Tabs label="Analyses" value={kind} onChange={setKind} className="flex-1" items={kinds.map((k) => ({ id: k, label: ANALYSIS_LABEL[k]?.label ?? k }))} />
        <Button size="sm" variant="ghost" loading={recompute.isPending} onClick={() => recompute.mutate(undefined)}><RefreshCw /> Recompute</Button>
      </div>
      <p className="mb-4 text-sm text-ink-secondary">{ANALYSIS_LABEL[kind]?.description}</p>
      {kind === 'comparison' ? (
        <Select aria-label="Compare by" value={dimension} onChange={(e) => setDimension(e.target.value)} className="mb-4 h-8 w-52 text-sm">
          {['operator', 'shift', 'batch', 'location', 'observer', 'equipment', 'team'].map((d) => <option key={d} value={d}>By {d}</option>)}
        </Select>
      ) : null}
      {q.isLoading ? <LoadingState /> : q.error ? <ErrorState error={q.error} onRetry={q.refetch} /> : q.data ? (
        kind === 'comparison' ? <ComparisonView study={study} data={q.data} /> : View ? <View study={study} data={q.data} canEdit={canEdit} /> : <pre className="overflow-auto rounded-md bg-surface-sunken p-3 text-xs">{JSON.stringify(q.data, null, 2)}</pre>
      ) : null}
      {q.data && typeof q.data.computed_at === 'string' ? <p className="mt-3 text-xs text-ink-muted">Computed {formatDateTime(q.data.computed_at as string)}</p> : null}
    </div>
  )
}
