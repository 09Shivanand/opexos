/* eslint-disable @typescript-eslint/no-explicit-any */
import type { ReactNode } from 'react'
import { useTerms } from '@/lib/terms'
import type { Study } from '@/lib/domain'
import { formatPct, formatSeconds, humanize } from '@/lib/labels'
import { BarList, BoxRow, RunChart, StackedBar } from '@/components/charts/charts'
import { Badge } from '@/components/ui/badge'
import { Card, CardHeader } from '@/components/ui/card'
import { Note, Stat, StatGrid } from '@/components/ui/stat'
import { SimpleTable } from '@/components/ui/table'

/** Analysis payloads are methodology-specific JSON; the views read the documented fields. */
export type A = Record<string, any>

const el = (e: any) => (e ? `${e.code ? `${e.code} · ` : ''}${e.name}` : '—')
const s = (v: number | null | undefined) => formatSeconds(v)

function Section({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
  return (
    <Card className="mb-5">
      <CardHeader title={title} description={description} />
      <div className="p-4">{children}</div>
    </Card>
  )
}

// ---- Time ---------------------------------------------------------------------------------

export function TimeView({ data }: { study: Study; data: A }) {
  const t = useTerms()
  const els: A[] = data.elements ?? []
  const st = data.settings ?? {}
  const scaleMax = Math.max(1, ...els.map((e) => e.box?.max_s ?? e.stats?.max_s ?? 0))
  const rating = st.rating_method === 'study_level' ? `one study rating of ${st.study_rating} %` : st.rating_method === 'none' ? 'no rating' : 'the rating of each observation'
  const allowance = st.allowance_method === 'fixed_seconds' ? `${st.allowance_seconds} s fixed allowance` : st.allowance_method === 'none' ? 'no allowance' : `${st.allowance_percent} % allowance`
  return (
    <>
      <Note className="mb-4">Standard time = observed × rating ÷ 100 + allowance. This study uses {rating} and {allowance}.</Note>
      <SimpleTable
        caption="Element times"
        rows={els}
        getKey={(e) => e.element.key}
        columns={[
          { header: t('element'), cell: (e) => <span className="font-medium">{el(e.element)}</span> },
          { header: 'n', numeric: true, cell: (e) => e.stats.n },
          { header: 'Mean', numeric: true, cell: (e) => s(e.stats.mean_s) },
          { header: 'Median', numeric: true, cell: (e) => s(e.stats.median_s) },
          { header: 'Spread', cell: (e) => (e.box ? <div className="w-40"><BoxRow scaleMax={scaleMax} min={e.box.min_s} q1={e.box.q1_s} median={e.box.median_s} q3={e.box.q3_s} max={e.box.max_s} label={`${el(e.element)} from ${s(e.box.min_s)} to ${s(e.box.max_s)}`} /></div> : null) },
          { header: 'CV', numeric: true, cell: (e) => <span className={e.stats.cv > 0.25 ? 'text-warning' : undefined}>{formatPct(e.stats.cv)}</span> },
          { header: 'Normal', numeric: true, cell: (e) => s(e.standard_time?.normal_s) },
          { header: 'Allowance', numeric: true, cell: (e) => s(e.standard_time?.allowance_s) },
          { header: 'Standard', numeric: true, cell: (e) => <span className="font-semibold">{s(e.standard_time?.standard_s)}</span> },
          { header: 'Outliers', numeric: true, cell: (e) => (e.outliers?.length ? <Badge tone="warning" title={`Outside ${s(e.outlier_fences_s?.lower)}–${s(e.outlier_fences_s?.upper)}`}>{e.outliers.length}</Badge> : '—') },
          { header: 'Enough data?', cell: (e) => <span title={e.sample_size?.message}>{e.sample_size?.enough ? <Badge tone="success">Yes</Badge> : <Badge tone="warning">{e.sample_size?.more_needed} more</Badge>}</span> },
        ]}
      />
    </>
  )
}

// ---- Cycles -------------------------------------------------------------------------------

export function CycleView({ data }: { study: Study; data: A }) {
  const run: A[] = data.run ?? []
  return (
    <>
      <StatGrid className="mb-5">
        <Stat label="Complete cycles" value={data.cycles_complete} hint={`${data.cycles_total} started`} />
        <Stat label="Mean cycle" value={s(data.stats?.mean_s)} hint={`median ${s(data.stats?.median_s)}`} />
        <Stat label="Range" value={`${s(data.stats?.min_s)} – ${s(data.stats?.max_s)}`} />
        <Stat label="Variation (CV)" value={formatPct(data.stats?.cv)} tone={data.stats?.cv > 0.25 ? 'warning' : undefined} />
      </StatGrid>
      <Section title="Cycle times in order" description="Individuals chart. Points outside the control limits (red) point to special causes worth investigating.">
        {run.length ? (
          <RunChart label="Cycle time run chart" points={run.map((c) => ({ x: c.index, y: c.total_s, flag: c.out_of_control, title: `Cycle ${c.cycle_no}${c.batch ? ` (${c.batch})` : ''}: ${s(c.total_s)}` }))} mean={data.control?.mean_s} ucl={data.control?.ucl_s} lcl={data.control?.lcl_s} yFormat={(v) => s(v)} />
        ) : <p className="text-sm text-ink-muted">No complete cycles yet.</p>}
      </Section>
      <Section title="What the cycle is made of" description="Share of the mean cycle per element, largest first (Pareto).">
        <BarList label="Element contribution" items={(data.contribution ?? []).map((c: A) => ({ key: c.element.key, label: el(c.element), value: c.share, display: `${s(c.mean_s)} · ${formatPct(c.share)}`, sub: `Cumulative ${formatPct(c.cumulative_share)}` }))} />
      </Section>
    </>
  )
}

// ---- Value --------------------------------------------------------------------------------

export function ValueView({ data }: { study: Study; data: A }) {
  const t = useTerms()
  const sp = data.split ?? {}
  return (
    <>
      <Section title="Value split of observed time">
        <StackedBar label="Value split" format={(v, share) => `${s(v)} (${formatPct(share)})`} segments={[
          { key: 'va', label: 'Value-adding', value: sp.va?.time_s ?? 0, tone: 'success' },
          { key: 'bva', label: 'Business value-adding', value: sp.bva?.time_s ?? 0, tone: 'primary' },
          { key: 'nva', label: 'Non-value-adding', value: sp.nva?.time_s ?? 0, tone: 'danger' },
          { key: 'un', label: 'Not classified', value: sp.unclassified?.time_s ?? 0, tone: 'muted' },
        ]} />
      </Section>
      <SimpleTable caption="Value split by element" rows={data.by_element ?? []} getKey={(r: A) => r.element.key} columns={[
        { header: t('element'), cell: (r: A) => el(r.element) },
        { header: 'Value-adding', numeric: true, cell: (r: A) => formatPct(r.va.share, 0) },
        { header: 'Business VA', numeric: true, cell: (r: A) => formatPct(r.bva.share, 0) },
        { header: 'Non-VA', numeric: true, cell: (r: A) => <span className={r.nva.share > 0.5 ? 'text-danger' : undefined}>{formatPct(r.nva.share, 0)}</span> },
        { header: 'Not classified', numeric: true, cell: (r: A) => formatPct(r.unclassified.share, 0) },
      ]} />
    </>
  )
}

// ---- Motion -------------------------------------------------------------------------------

export function MotionView({ data }: { study: Study; data: A }) {
  const cats: A[] = (data.categories ?? []).filter((c: A) => c.value_id)
  return (
    <>
      <StatGrid className="mb-5">
        <Stat label="Classified time" value={formatPct(data.classified_share)} />
        <Stat label="Walking" value={formatPct(data.walking_share)} />
        <Stat label="Waiting" value={formatPct(data.waiting_share)} tone={data.waiting_share > 0.15 ? 'warning' : undefined} />
        <Stat label="Distance" value={data.distance_m ? `${data.distance_m} m` : '—'} hint={data.distance_per_cycle_m ? `${data.distance_per_cycle_m} m per cycle` : undefined} />
      </StatGrid>
      <Section title="Time by motion category" description="Waste categories (walking, searching, waiting…) are marked.">
        {cats.length ? (
          <BarList label="Motion categories" items={cats.map((c) => ({ key: c.value_id, label: <span>{c.label} {c.waste ? <Badge tone="danger">Waste</Badge> : null}</span>, value: c.time_s, display: `${s(c.time_s)} · ${formatPct(c.share)}`, tone: c.waste ? 'danger' : 'primary', sub: c.distance_m ? `${c.distance_m} m walked` : undefined }))} />
        ) : <p className="text-sm text-ink-muted">No observation has a motion classification yet.</p>}
      </Section>
    </>
  )
}

// ---- Delays -------------------------------------------------------------------------------

export function DelaysView({ data }: { study: Study; data: A }) {
  return (
    <>
      <StatGrid className="mb-5">
        <Stat label="Time lost to delays" value={s(data.delay_s)} hint={`${formatPct(data.delay_share)} of observed time`} tone={data.delay_share > 0.1 ? 'warning' : undefined} />
        <Stat label="Delay reasons" value={(data.reasons ?? []).length} />
      </StatGrid>
      <SimpleTable caption="Delay reasons" rows={data.reasons ?? []} getKey={(r: A) => r.value_id ?? r.code} empty="No delays recorded." columns={[
        { header: 'Reason', cell: (r: A) => <span className="font-medium">{r.label}</span> },
        { header: 'Occurrences', numeric: true, cell: (r: A) => r.count },
        { header: 'Time lost', numeric: true, cell: (r: A) => s(r.time_s) },
        { header: 'Mean', numeric: true, cell: (r: A) => s(r.mean_s) },
        { header: 'Cycles affected', numeric: true, cell: (r: A) => `${r.cycles_affected} (${formatPct(r.cycle_frequency, 0)})` },
        { header: 'Share of delay', numeric: true, cell: (r: A) => formatPct(r.share_of_delay) },
        { header: 'Where', cell: (r: A) => <span className="text-ink-secondary">{(r.elements ?? []).map(el).join(', ')}</span> },
      ]} />
    </>
  )
}

// ---- Work sampling ------------------------------------------------------------------------

const GROUP: Record<string, { label: string; tone: 'success' | 'primary' | 'warning' | 'danger' | 'muted' }> = {
  productive: { label: 'Productive', tone: 'success' },
  support: { label: 'Support', tone: 'primary' },
  waiting: { label: 'Waiting', tone: 'warning' },
  idle: { label: 'Idle', tone: 'danger' },
  other: { label: 'Other', tone: 'muted' },
}

export function SamplingView({ data }: { study: Study; data: A }) {
  const shares = data.shares ?? {}
  const ci = (x: A | null | undefined) => (x ? `${formatPct(x.ci_low)} – ${formatPct(x.ci_high)}` : '')
  return (
    <>
      <StatGrid className="mb-5">
        <Stat label="Snapshots" value={data.samples} hint={data.more_needed ? `${data.more_needed} more for ± ${data.absolute_error * 100} %` : 'Enough for the accuracy target'} tone={data.more_needed ? 'warning' : 'success'} />
        <Stat label="Utilisation" value={formatPct(data.utilisation?.p)} hint={`${Math.round(data.confidence * 100)} % CI ${ci(data.utilisation)}`} />
        <Stat label="Productive" value={formatPct(shares.productive?.p)} hint={ci(shares.productive)} />
        <Stat label="Waiting + idle" value={formatPct((shares.waiting?.p ?? 0) + (shares.idle?.p ?? 0))} />
      </StatGrid>
      <Section title="Activity shares" description="Whiskers show the confidence interval: with few snapshots the true share can be anywhere in that range.">
        <BarList label="Activity groups" max={1} items={Object.entries(GROUP).filter(([k]) => shares[k]).map(([k, g]) => ({ key: k, label: g.label, value: shares[k].p, low: shares[k].ci_low, high: shares[k].ci_high, display: `${formatPct(shares[k].p)} (${shares[k].count})`, tone: g.tone === 'muted' ? 'muted' : g.tone }))} />
      </Section>
      <SimpleTable caption="Categories" rows={data.categories ?? []} getKey={(c: A) => c.value_id} columns={[
        { header: 'Category', cell: (c: A) => c.label },
        { header: 'Snapshots', numeric: true, cell: (c: A) => c.count },
        { header: 'Share', numeric: true, cell: (c: A) => formatPct(c.proportion) },
        { header: 'Confidence interval', numeric: true, cell: (c: A) => `${formatPct(c.ci_low)} – ${formatPct(c.ci_high)}` },
        { header: 'Needed for target', numeric: true, cell: (c: A) => c.required_n },
      ]} />
      <p className="mt-3 text-xs text-ink-muted">Schedule: {data.slots?.captured} captured, {data.slots?.missed} missed, {data.slots?.due} still due.</p>
    </>
  )
}

// ---- Process ------------------------------------------------------------------------------

export function ProcessView({ data }: { study: Study; data: A }) {
  if (data.applicable === false) return <Note>{data.reason}</Note>
  const b = data.breakdown ?? {}
  return (
    <>
      <StatGrid className="mb-5">
        <Stat label="Cases followed" value={data.cases} />
        <Stat label="Mean lead time" value={s(data.lead_time_s?.mean)} hint={`${s(data.lead_time_s?.min)} – ${s(data.lead_time_s?.max)}`} />
        <Stat label="Process efficiency" value={formatPct(data.efficiency)} hint="processing ÷ lead time" tone={data.efficiency < 0.5 ? 'warning' : undefined} />
        <Stat label="Handoffs / rework per case" value={`${data.handoffs?.mean?.toFixed(1)} / ${data.rework?.mean?.toFixed(2)}`} />
      </StatGrid>
      <Section title="Where the lead time goes">
        <StackedBar label="Lead time breakdown" format={(v, share) => `${s(v)} (${formatPct(share)})`} segments={[
          { key: 'p', label: 'Processing', value: b.processing_s ?? 0, tone: 'success' },
          { key: 'w', label: 'Wait steps', value: b.wait_steps_s ?? 0, tone: 'warning' },
          { key: 'g', label: 'Untracked gaps', value: b.untracked_gaps_s ?? 0, tone: 'danger' },
        ]} />
      </Section>
      <div className="grid gap-5 lg:grid-cols-2">
        <Section title="Steps" description="Mean time per step and its share of the lead time.">
          <BarList label="Step times" items={(data.steps ?? []).map((st: A) => ({ key: st.element.key, label: <span>{el(st.element)} <span className="text-xs text-ink-muted">{humanize(st.element.step_type)}{st.element.lane ? ` · ${st.element.lane}` : ''}</span></span>, value: st.mean_s, display: `${s(st.mean_s)} · ${formatPct(st.share_of_lead_time)}`, tone: st.element.step_type === 'wait' ? 'warning' : st.element.step_type === 'rework' ? 'danger' : 'primary' }))} />
        </Section>
        <Section title="Swimlanes" description="Time spent in each lane.">
          <BarList label="Lane time" items={(data.lanes ?? []).map((l: A) => ({ key: l.lane, label: l.lane, value: l.time_s, display: `${s(l.time_s)} · ${formatPct(l.share)}` }))} />
        </Section>
      </div>
      <SimpleTable caption="Cases" dense rows={data.case_list ?? []} getKey={(c: A) => c.case} columns={[
        { header: 'Case', cell: (c: A) => <span className="font-medium">{c.case}</span> },
        { header: 'Steps', numeric: true, cell: (c: A) => c.steps },
        { header: 'Lead time', numeric: true, cell: (c: A) => s(c.lead_time_s) },
        { header: 'Processing', numeric: true, cell: (c: A) => s(c.processing_time_s) },
        { header: 'Waiting', numeric: true, cell: (c: A) => s(c.waiting_time_s) },
        { header: 'Handoffs', numeric: true, cell: (c: A) => c.handoffs },
        { header: 'Rework', numeric: true, cell: (c: A) => (c.rework ? <Badge tone="danger">{c.rework}</Badge> : 0) },
        { header: 'Efficiency', numeric: true, cell: (c: A) => formatPct(c.efficiency) },
      ]} />
    </>
  )
}

// ---- Bottlenecks --------------------------------------------------------------------------

const BASIS = {
  measured: { label: 'Measured', tone: 'danger', text: 'Shown by the data against demand or between separate stations.' },
  potential: { label: 'Potential', tone: 'warning', text: 'Signals in the data that deserve a closer look; not proven constraints.' },
  ai_suggested: { label: 'AI-suggested', tone: 'intel', text: 'Hypotheses written by AI from the figures; not confirmed.' },
} as const

export function BottleneckView({ data }: { study: Study; data: A }) {
  const group = (key: keyof typeof BASIS, items: A[]) => (
    <Section title={`${BASIS[key].label} bottlenecks`} description={BASIS[key].text}>
      {items.length ? (
        <ul className="flex flex-col gap-3">
          {items.map((b, i) => (
            <li key={i} className="rounded-md border border-line p-3">
              <div className="flex flex-wrap items-center gap-2">
                <Badge tone={BASIS[key].tone}>{BASIS[key].label}</Badge>
                <span className="font-medium text-ink">{b.element ? el(b.element) : b.title}</span>
              </div>
              <p className="mt-1 text-sm text-ink-secondary">{b.reason ?? b.explanation}</p>
              {b.element ? <p className="tabular mt-1 text-xs text-ink-muted">Mean {s(b.mean_s)} · capacity {b.capacity_per_hour ?? '—'}/h{b.utilisation !== null && b.utilisation !== undefined ? ` · utilisation ${formatPct(b.utilisation)}` : ''} · CV {formatPct(b.cv)}</p> : null}
            </li>
          ))}
        </ul>
      ) : <p className="text-sm text-ink-muted">None.</p>}
    </Section>
  )
  return (
    <>
      {data.note ? <Note tone="warning" className="mb-4">{data.note}</Note> : null}
      {data.demand_per_hour ? <Note className="mb-4">Demand: {data.demand_per_hour} per hour (takt {s(3600 / data.demand_per_hour)}).</Note> : null}
      {group('measured', data.measured ?? [])}
      {group('potential', data.potential ?? [])}
      {group('ai_suggested', data.ai_suggested ?? [])}
      <SimpleTable caption="All steps" dense rows={data.stations ?? []} getKey={(r: A) => r.element.key} columns={[
        { header: 'Step', cell: (r: A) => el(r.element) },
        { header: 'Mean', numeric: true, cell: (r: A) => s(r.mean_s) },
        { header: 'Capacity / h', numeric: true, cell: (r: A) => r.capacity_per_hour ?? '—' },
        { header: 'Utilisation', numeric: true, cell: (r: A) => formatPct(r.utilisation) },
        { header: 'Share of work', numeric: true, cell: (r: A) => formatPct(r.share) },
        { header: 'Waiting', numeric: true, cell: (r: A) => s(r.waiting_s) },
      ]} />
    </>
  )
}

// ---- Sample size --------------------------------------------------------------------------

export function SampleSizeView({ data }: { study: Study; data: A }) {
  const t = useTerms()
  return (
    <>
      <Note className="mb-4">Target: ± {data.accuracy_target * 100} % at {data.confidence * 100} % confidence. {data.enough_overall ? 'Every element has enough observations.' : 'Some elements need more observations.'}</Note>
      <SimpleTable caption="Sample size" rows={data.elements ?? []} getKey={(r: A) => r.element.key} columns={[
        { header: t('element'), cell: (r: A) => el(r.element) },
        { header: 'Have', numeric: true, cell: (r: A) => r.have },
        { header: 'Needed', numeric: true, cell: (r: A) => r.required ?? '—' },
        { header: 'Status', cell: (r: A) => (r.enough ? <Badge tone="success">Enough</Badge> : <Badge tone="warning">{r.more_needed} more</Badge>) },
        { header: 'Note', cell: (r: A) => <span className="text-ink-secondary">{r.message}</span> },
      ]} />
    </>
  )
}

// ---- Comparison ---------------------------------------------------------------------------

export function ComparisonView({ data }: { study: Study; data: A }) {
  const els: A[] = data.elements ?? []
  if (!els.length) return <Note>Nothing to compare: record the {data.dimension} on observations to compare groups.</Note>
  return (
    <div className="flex flex-col gap-4">
      <Note>Groups need at least {data.minimum_per_group} observations to be compared. Differences are tested with Welch’s t-test; a large p-value means the difference could be chance.</Note>
      {els.map((e) => (
        <Card key={e.element.key} className="p-4">
          <p className="mb-2 font-medium text-ink">{el(e.element)}</p>
          <BarList label={`${el(e.element)} by ${data.dimension}`} items={(e.groups ?? []).map((g: A) => ({ key: g.id ?? g.label, label: g.label, value: g.stats.mean_s, display: `${s(g.stats.mean_s)} (n ${g.n})`, tone: g.comparable ? 'primary' : 'muted' }))} />
          {(e.pairs ?? []).filter((p: A) => p.comparable).map((p: A, i: number) => (
            <p key={i} className="mt-2 text-sm text-ink-secondary">{p.a.label} vs {p.b.label}: {s(p.difference_s)} ({formatPct(p.difference_pct)}), p = {p.p_value?.toFixed(3)} — {p.verdict}</p>
          ))}
        </Card>
      ))}
    </div>
  )
}
