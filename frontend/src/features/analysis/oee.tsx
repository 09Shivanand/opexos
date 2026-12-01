/* eslint-disable @typescript-eslint/no-explicit-any */
import type { ReactNode } from 'react'
import type { Study } from '@/lib/domain'
import { formatPct, formatSeconds } from '@/lib/labels'
import { BarList } from '@/components/charts/charts'
import { Card, CardHeader } from '@/components/ui/card'
import { Note, Stat, StatGrid } from '@/components/ui/stat'
import { SimpleTable } from '@/components/ui/table'
import { cn } from '@/lib/utils'

type A = Record<string, any>
const s = (v: number | null | undefined) => formatSeconds(v)

const STATE_LABEL: Record<string, string> = {
  running: 'Running', minor_stop: 'Minor stop', breakdown: 'Breakdown', setup: 'Setup / changeover',
  planned_stop: 'Planned stop', no_demand: 'No demand', unclassified: 'No state',
}
const STATE_COLOR: Record<string, string> = {
  running: 'var(--success)', minor_stop: 'var(--warning)', setup: 'color-mix(in srgb, var(--warning) 60%, var(--ink))', breakdown: 'var(--danger)',
  planned_stop: 'var(--line-strong)', no_demand: 'color-mix(in srgb, var(--line-strong) 50%, var(--surface))', unclassified: 'var(--surface-sunken)',
}

function Section({ title, description, children }: { title: string; description?: string; children: ReactNode }) {
  return (
    <Card className="mb-5">
      <CardHeader title={title} description={description} />
      <div className="p-4">{children}</div>
    </Card>
  )
}

/** Loss waterfall as rows: levels are solid bars from zero, losses hatched where they are taken off. */
function Waterfall({ data }: { data: A }) {
  const l = data.losses
  const rows: { label: string; kind: 'total' | 'loss'; value: number; hint?: string }[] = [
    { label: 'Observed time', kind: 'total', value: data.observed_s },
    { label: 'Planned stops and no demand', kind: 'loss', value: l.planned_stops_s },
    { label: 'Planned production time', kind: 'total', value: data.planned_production_s },
    { label: 'Breakdowns', kind: 'loss', value: l.breakdowns_s, hint: 'availability' },
    { label: 'Setups and changeovers', kind: 'loss', value: l.setups_s, hint: 'availability' },
    { label: 'Run time', kind: 'total', value: data.run_s },
    { label: 'Minor stops', kind: 'loss', value: l.minor_stops_s, hint: 'performance' },
    { label: 'Reduced speed', kind: 'loss', value: l.reduced_speed_s, hint: 'performance' },
    { label: 'Defects', kind: 'loss', value: l.defects_s, hint: 'quality' },
    { label: 'Fully productive time', kind: 'total', value: l.fully_productive_s },
  ]
  const max = Math.max(1, data.observed_s)
  let level = 0
  return (
    <ul className="flex flex-col gap-1.5" aria-label="Loss waterfall">
      {rows.map((r) => {
        let left = 0
        let width: number
        if (r.kind === 'total') { level = r.value; width = r.value } else { const from = level - Math.max(0, r.value); left = Math.max(0, from); width = Math.max(0, r.value); level = from }
        return (
          <li key={r.label} className="grid grid-cols-[11rem_1fr_6.5rem] items-center gap-3 text-sm">
            <span className={cn(r.kind === 'total' ? 'font-medium text-ink' : 'pl-3 text-ink-secondary')}>{r.label}{r.hint ? <span className="ml-1 text-2xs text-ink-muted">{r.hint}</span> : null}</span>
            <div className="relative h-4 rounded-sm bg-surface-sunken">
              <div className="absolute inset-y-0 rounded-sm"
                style={{ left: `${(left / max) * 100}%`, width: `${Math.max(0.3, (width / max) * 100)}%`, background: r.kind === 'total' ? 'var(--primary)' : 'repeating-linear-gradient(45deg, var(--danger) 0 4px, color-mix(in srgb, var(--danger) 55%, var(--surface)) 4px 7px)' }} />
            </div>
            <span className="tabular text-right text-ink-secondary">{r.kind === 'loss' ? '− ' : ''}{s(r.value)}</span>
          </li>
        )
      })}
    </ul>
  )
}

/** State timeline per equipment: one strip each, coloured by state, with the state named on hover and in the legend. */
function Timeline({ data }: { data: A }) {
  const segs: A[] = data.timeline ?? []
  if (!segs.length) return <p className="text-sm text-ink-muted">No state recorded yet.</p>
  const byEq = new Map<string, A[]>()
  for (const g of segs) byEq.set(g.equipment_id ?? '', [...(byEq.get(g.equipment_id ?? '') ?? []), g])
  const label = (id: string) => (data.by_equipment ?? []).find((e: A) => (e.id ?? '') === id)?.label ?? 'Equipment not recorded'
  const states = [...new Set(segs.map((g) => g.state))]
  return (
    <div className="flex flex-col gap-3">
      {[...byEq.entries()].map(([id, list]) => {
        const first = list[0] as A
        const last = list[list.length - 1] as A
        const t0 = new Date(first.started_at).getTime()
        const t1 = new Date(last.started_at).getTime() + last.duration_s * 1000
        // Recorded time only: separate observation periods (other days, gaps over 15 min) sit side by side.
        const total = Math.max(1, list.reduce((a, g) => a + g.duration_s, 0))
        let acc = 0
        let prevEnd: number | null = null
        const placed = list.map((g) => {
          const start = new Date(g.started_at).getTime()
          const gap = prevEnd !== null && start - prevEnd > 15 * 60_000
          prevEnd = start + g.duration_s * 1000
          const left = acc
          acc += g.duration_s
          return { g, left, gap }
        })
        return (
          <div key={id}>
            <div className="mb-1 flex justify-between text-xs text-ink-secondary">
              <span className="font-medium text-ink">{label(id)}</span>
              <span className="tabular">{s(total)} recorded · {new Date(t0).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' })} – {new Date(t1).toLocaleString([], { dateStyle: 'short', timeStyle: 'short' })}</span>
            </div>
            <div role="img" aria-label={`State timeline of ${label(id)}: ${list.length} segments`} className="relative h-7 overflow-hidden rounded-md bg-surface-sunken">
              {placed.map(({ g, left, gap }) => (
                <div key={g.observation_id} className={cn('absolute inset-y-0', gap && 'border-l-2 border-surface')} title={`${STATE_LABEL[g.state] ?? g.state}${g.reason ? ` — ${g.reason}` : ''}: ${s(g.duration_s)} from ${new Date(g.started_at).toLocaleString()}`}
                  style={{ left: `${(left / total) * 100}%`, width: `${Math.max(0.15, (g.duration_s / total) * 100)}%`, background: STATE_COLOR[g.state] ?? 'var(--line)' }} />
              ))}
            </div>
          </div>
        )
      })}
      <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-ink-secondary">
        {states.map((k) => (
          <span key={k} className="inline-flex items-center gap-1.5"><span aria-hidden className="size-2.5 rounded-sm border border-line" style={{ background: STATE_COLOR[k] }} />{STATE_LABEL[k] ?? k} {s(data.state_seconds?.[k])}</span>
        ))}
      </div>
    </div>
  )
}

export function OeeView({ data }: { study: Study; data: A; canEdit?: boolean }) {
  if (data.applicable === false) return <Note>{data.reason}</Note>
  const below = (v: number | null, t: number) => v !== null && v !== undefined && v < t
  const rel = data.reliability ?? {}
  const unit = data.unit || 'units'
  const groups = (rows: A[], caption: string, header: string) => rows.length > 1 ? (
    <SimpleTable caption={caption} dense rows={rows} getKey={(r: A) => r.id ?? 'none'} columns={[
      { header, cell: (r: A) => <span className="font-medium">{r.label}</span> },
      { header: 'Observed', numeric: true, cell: (r: A) => s(r.observed_s) },
      { header: 'Availability', numeric: true, cell: (r: A) => formatPct(r.availability) },
      { header: 'Performance', numeric: true, cell: (r: A) => formatPct(r.performance) },
      { header: 'Quality', numeric: true, cell: (r: A) => formatPct(r.quality) },
      { header: 'OEE', numeric: true, cell: (r: A) => <span className={cn('font-semibold', below(r.oee, data.target) && 'text-danger')}>{formatPct(r.oee)}</span> },
      { header: 'Breakdowns', numeric: true, cell: (r: A) => r.reliability?.breakdowns ?? 0 },
    ]} />
  ) : null

  return (
    <>
      <StatGrid className="mb-5">
        <Stat label="OEE" value={formatPct(data.oee)} hint={`target ${formatPct(data.target, 0)}${data.teep !== null ? ` · TEEP ${formatPct(data.teep)}` : ''}`} tone={data.oee === null ? undefined : data.meets_target ? 'success' : 'danger'} />
        <Stat label="Availability" value={formatPct(data.availability)} hint={`run ${s(data.run_s)} of ${s(data.planned_production_s)} planned`} tone={below(data.availability, 0.9) ? 'warning' : undefined} />
        <Stat label="Performance" value={formatPct(data.performance)} hint={data.ideal_cycle_s ? `rated ${Math.round(3600 / data.ideal_cycle_s).toLocaleString()} ${unit} per hour` : 'needs the rated speed'} tone={below(data.performance, 0.95) ? 'warning' : undefined} />
        <Stat label="Quality" value={formatPct(data.quality)} hint={`${Number(data.units?.good ?? 0).toLocaleString()} good · ${Number(data.units?.reject ?? 0).toLocaleString()} rejected ${unit}`} tone={below(data.quality, 0.99) ? 'warning' : undefined} />
      </StatGrid>
      {(data.notes ?? []).map((n: string) => <Note key={n} tone="warning" className="mb-4">{n}</Note>)}

      {data.losses ? (
        <Section title="Where the time goes — the six big losses" description="From observed time down to fully productive time (good units at the ideal speed). Hatched rows are losses.">
          <Waterfall data={data} />
        </Section>
      ) : null}

      <Section title="State timeline" description="What the equipment was doing, in recorded time; a white line marks a break between observation periods. Hover a segment for its state, reason and time.">
        <Timeline data={data} />
      </Section>

      <div className="grid gap-5 lg:grid-cols-[3fr_2fr]">
        <Section title="Stop reasons" description="Breakdowns, setups and minor stops by recorded reason, longest first.">
          {(data.stop_reasons ?? []).length ? (
            <BarList label="Stop time by reason" items={data.stop_reasons.slice(0, 10).map((r: A) => ({
              key: `${r.state}-${r.value_id ?? 'none'}`, label: <span>{r.label} <span className="text-xs text-ink-muted">{STATE_LABEL[r.state]?.toLowerCase()}</span></span>,
              value: r.time_s, display: `${s(r.time_s)} · ${r.count}×`, tone: r.state === 'breakdown' ? 'danger' : 'warning', sub: `Cumulative ${formatPct(r.cumulative_share)}`,
            }))} />
          ) : <p className="text-sm text-ink-muted">No stops recorded.</p>}
        </Section>
        <Section title="Reliability" description="From the breakdowns recorded in this study.">
          <dl className="divide-y divide-line">
            {([['Breakdowns', String(rel.breakdowns ?? 0), 'unplanned stops for repair'], ['MTTR', s(rel.mttr_s), 'mean time to repair'], ['MTBF', s(rel.mtbf_s), 'run time between failures']] as const).map(([k, v, h]) => (
              <div key={k} className="flex items-baseline justify-between gap-3 py-2.5">
                <dt className="text-sm text-ink">{k}<span className="block text-xs text-ink-muted">{h}</span></dt>
                <dd className="tabular text-xl font-semibold text-ink">{v}</dd>
              </div>
            ))}
          </dl>
        </Section>
      </div>
      {groups(data.by_equipment ?? [], 'OEE per equipment', 'Equipment')}
      {(data.by_equipment ?? []).length > 1 && (data.by_shift ?? []).length > 1 ? <div className="h-4" /> : null}
      {groups(data.by_shift ?? [], 'OEE per shift', 'Shift')}
    </>
  )
}
