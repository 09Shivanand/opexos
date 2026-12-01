/* eslint-disable @typescript-eslint/no-explicit-any */
import { Plus, Save, Trash2, Wand2 } from 'lucide-react'
import { useState, type ReactNode } from 'react'
import { useApiMutation } from '@/lib/hooks'
import type { Study } from '@/lib/domain'
import { formatPct, formatSeconds } from '@/lib/labels'
import { RunChart, Yamazumi, type YamazumiStation } from '@/components/charts/charts'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Input, Select } from '@/components/ui/input'
import { Note, Stat, StatGrid } from '@/components/ui/stat'
import { SimpleTable } from '@/components/ui/table'
import { ACTION_LABEL, smedPreview, type SmedAction, type SmedPlan, type SmedType } from './smed'

type A = Record<string, any>
const s = (v: number | null | undefined) => formatSeconds(v)
const el = (e: A) => `${e.code ? `${e.code} · ` : ''}${e.name}`

function Section({ title, description, actions, children }: { title: string; description?: string; actions?: ReactNode; children: ReactNode }) {
  return (
    <Card className="mb-5">
      <CardHeader title={title} description={description} actions={actions} />
      <div className="p-4">{children}</div>
    </Card>
  )
}

/** Saves part of the study settings; the server validates and the analysis recomputes. */
function useSaveSettings(study: Study, success: string) {
  return useApiMutation<{ settings: Record<string, unknown> }>('patch', `/studies/${study.id}`, { success, invalidate: [`/studies/${study.id}`] })
}

// ---- SMED ---------------------------------------------------------------------------------

function SplitBars({ rows }: { rows: { label: string; internal: number; external: number }[] }) {
  const max = Math.max(1e-9, ...rows.map((r) => r.internal + r.external))
  return (
    <ul className="flex flex-col gap-3" aria-label="Internal and external time per changeover">
      {rows.map((r) => (
        <li key={r.label}>
          <div className="mb-1 flex items-baseline justify-between text-sm">
            <span className="text-ink">{r.label}</span>
            <span className="tabular text-ink-secondary">machine stopped <span className="font-semibold text-ink">{s(r.internal)}</span> · running {s(r.external)}</span>
          </div>
          <div role="img" aria-label={`${r.label}: internal ${s(r.internal)}, external ${s(r.external)}`} className="flex h-5 overflow-hidden rounded-md bg-surface-sunken">
            <div style={{ width: `${(r.internal / max) * 100}%`, background: 'var(--danger)' }} title={`Internal ${s(r.internal)}`} />
            <div style={{ width: `${(r.external / max) * 100}%`, background: 'var(--success)' }} title={`External ${s(r.external)}`} />
          </div>
        </li>
      ))}
      <li className="flex gap-4 text-xs text-ink-secondary">
        <span className="inline-flex items-center gap-1.5"><span aria-hidden className="size-2.5 rounded-sm" style={{ background: 'var(--danger)' }} />Internal — machine stopped</span>
        <span className="inline-flex items-center gap-1.5"><span aria-hidden className="size-2.5 rounded-sm" style={{ background: 'var(--success)' }} />External — machine running</span>
      </li>
    </ul>
  )
}

export function SmedView({ study, data, canEdit }: { study: Study; data: A; canEdit?: boolean }) {
  const saved = (study.settings.smed_elements ?? {}) as Record<string, Partial<{ type: string | null; action: SmedAction; reduction_pct: number | null; note: string | null }>>
  const initial: Record<string, SmedPlan> = {}
  for (const e of data.elements ?? []) {
    const p = saved[e.key] ?? {}
    initial[e.key] = { type: (p.type ?? '') as SmedType, action: p.action ?? 'keep', reduction_pct: p.reduction_pct === null || p.reduction_pct === undefined ? '' : String(p.reduction_pct), note: p.note ?? '' }
  }
  const signature = JSON.stringify(initial)
  // The draft follows the saved plan whenever the server's version changes (save, recompute).
  const [draft, setDraft] = useState({ plan: initial, signature })
  if (draft.signature !== signature) setDraft({ plan: initial, signature })
  const plan = draft.plan
  const save = useSaveSettings(study, 'SMED plan saved; the analysis is recomputing.')

  if (data.applicable === false) return <Note>{data.reason}</Note>
  const elements: A[] = data.elements ?? []
  const preview = smedPreview(elements as { key: string; per_changeover_s: number }[], plan)
  const dirty = JSON.stringify(plan) !== signature
  const reductionShare = preview.current.internal > 0 ? (preview.current.internal - preview.proposed.internal) / preview.current.internal : null
  const blank: SmedPlan = { type: '', action: 'keep', reduction_pct: '', note: '' }
  const set = (key: string, patch: Partial<SmedPlan>) => setDraft((d) => ({ ...d, plan: { ...d.plan, [key]: { ...(d.plan[key] ?? blank), ...patch } } }))
  const missingPct = Object.values(plan).some((p) => p.action === 'reduce' && p.reduction_pct === '')

  const submit = () => {
    const map: Record<string, unknown> = {}
    for (const [k, p] of Object.entries(plan)) {
      if (!p.type && p.action === 'keep' && !p.note) continue
      map[k] = { type: p.type || null, action: p.action, ...(p.action === 'reduce' ? { reduction_pct: Number(p.reduction_pct) } : {}), ...(p.note ? { note: p.note } : {}) }
    }
    save.mutate({ settings: { smed_elements: map } })
  }

  return (
    <>
      <StatGrid className="mb-5">
        <Stat label="Changeovers timed" value={data.changeovers} hint={data.changeovers ? `${s(data.changeover_stats?.min_s)} – ${s(data.changeover_stats?.max_s)}` : undefined} />
        <Stat label="Mean changeover" value={s(data.changeover_stats?.mean_s)} hint="all setup work" />
        <Stat label="Machine stopped today" value={s(preview.current.internal)} hint={data.unclassified?.length ? `${data.unclassified.length} element(s) not classified, counted internal` : 'internal work'} tone={data.unclassified?.length ? 'warning' : undefined} />
        <Stat label="With the plan" value={s(preview.proposed.internal)} hint={reductionShare !== null ? `${formatPct(reductionShare)} less machine-stopped time` : undefined} tone={reductionShare !== null && reductionShare > 0 ? 'success' : undefined} />
      </StatGrid>
      {data.annual?.hours_freed_per_year !== null && data.annual?.hours_freed_per_year !== undefined && !dirty ? (
        <Note className="mb-4">At {data.annual.changeovers_per_year} changeovers a year the saved plan frees <strong>{data.annual.hours_freed_per_year} machine hours</strong>{data.annual.value_per_year ? ` (worth about ${Math.round(Number(data.annual.value_per_year)).toLocaleString()})` : ''} a year.</Note>
      ) : !data.annual?.changeovers_per_year ? <Note className="mb-4">Set the number of changeovers a year in the calculation settings to see the machine hours the plan frees.</Note> : null}
      {(data.notes ?? []).filter((n: string) => !n.includes('not yet classified')).map((n: string) => <Note key={n} tone="warning" className="mb-4">{n}</Note>)}

      <Section title="Machine-stopped time per changeover" description={dirty ? 'Preview of the plan below — not saved yet.' : 'Today versus the saved plan.'}>
        <SplitBars rows={[{ label: 'Today', ...preview.current }, { label: dirty ? 'With the plan (preview)' : 'With the plan', ...preview.proposed }]} />
      </Section>

      <Section
        title="SMED plan"
        description="For each element: is the machine stopped while it is done today, and what is the plan? Separate first, then convert internal work to external, then streamline what must stay internal."
        actions={canEdit ? <Button size="sm" disabled={!dirty || missingPct} loading={save.isPending} onClick={submit}><Save /> Save plan</Button> : null}
      >
        <SimpleTable caption="SMED plan per element" rows={elements} getKey={(e) => e.key} columns={[
          { header: 'Element', cell: (e) => <span className="font-medium">{el(e)}</span> },
          { header: 'Per changeover', numeric: true, cell: (e) => <span className="whitespace-nowrap">{s(e.per_changeover_s)}</span> },
          { header: 'Today', cell: (e) => canEdit ? (
            <Select aria-label={`Today: ${el(e)}`} className="h-8 w-36 text-sm" value={plan[e.key]?.type ?? ''} onChange={(ev) => set(e.key, { type: ev.target.value as SmedType })}>
              <option value="">Not classified</option>
              <option value="internal">Internal</option>
              <option value="external">External</option>
            </Select>
          ) : plan[e.key]?.type ? <Badge tone={plan[e.key]?.type === 'internal' ? 'danger' : 'success'}>{plan[e.key]?.type}</Badge> : <Badge tone="warning">Not classified</Badge> },
          { header: 'Plan', cell: (e) => canEdit ? (
            <div className="flex items-center gap-2">
              <Select aria-label={`Plan: ${el(e)}`} className="h-8 w-44 text-sm" value={plan[e.key]?.action ?? 'keep'} onChange={(ev) => set(e.key, { action: ev.target.value as SmedAction })}>
                {(Object.keys(ACTION_LABEL) as SmedAction[]).filter((a) => a !== 'externalize' || plan[e.key]?.type !== 'external').map((a) => <option key={a} value={a}>{ACTION_LABEL[a]}</option>)}
              </Select>
              {plan[e.key]?.action === 'reduce' ? (
                <Input aria-label={`Reduction % for ${el(e)}`} type="number" min={0} max={100} step={5} placeholder="%" className="h-8 w-20 text-sm" value={plan[e.key]?.reduction_pct ?? ''} onChange={(ev) => set(e.key, { reduction_pct: ev.target.value })} />
              ) : null}
            </div>
          ) : `${ACTION_LABEL[plan[e.key]?.action ?? 'keep']}${plan[e.key]?.action === 'reduce' ? ` by ${plan[e.key]?.reduction_pct} %` : ''}` },
          { header: 'Internal with plan', numeric: true, cell: (e) => <span className="whitespace-nowrap">{s(preview.rows[e.key]?.proposed_internal_s)}</span> },
          { header: 'Saving', numeric: true, cell: (e) => (preview.rows[e.key]?.saving_s ? <span className="whitespace-nowrap font-semibold text-success">{s(preview.rows[e.key]?.saving_s)}</span> : '—') },
          { header: 'Note', cell: (e) => canEdit ? (
            <Input aria-label={`Note for ${el(e)}`} maxLength={500} className="h-8 min-w-48 text-sm" placeholder="How?" value={plan[e.key]?.note ?? ''} onChange={(ev) => set(e.key, { note: ev.target.value })} />
          ) : <span className="text-ink-secondary">{plan[e.key]?.note || '—'}</span> },
        ]} />
        {missingPct ? <p className="mt-2 text-sm text-warning">Give the expected reduction (%) for every element marked “Reduce”.</p> : null}
      </Section>

      {(data.run ?? []).length >= 2 ? (
        <Section title="Changeovers in order" description="Total changeover time of each changeover timed.">
          <RunChart label="Changeover time run chart" points={data.run.map((r: A) => ({ x: r.index, y: r.total_s, title: `Changeover ${r.index}${r.equipment ? ` on ${r.equipment}` : ''}: ${s(r.total_s)} (machine stopped ${s(r.internal_s)})` }))} mean={data.changeover_stats?.mean_s} yFormat={(v) => s(v)} />
        </Section>
      ) : null}
    </>
  )
}

// ---- Line balancing -----------------------------------------------------------------------

interface Station { code: string; name: string }

function toYamazumi(stations: { code: string; name?: string; load_s: number; tasks: A[] }[]): YamazumiStation[] {
  return stations.map((st) => ({
    key: st.code, label: st.code, total: st.load_s,
    segments: st.tasks.map((t: A) => ({ key: t.key, label: t.code ?? t.name, value: t.time_s, title: `${el(t)}: ${s(t.time_s)}` })),
  }))
}

export function LineBalanceView({ study, data, canEdit }: { study: Study; data: A; canEdit?: boolean }) {
  const savedStations = (study.settings.stations ?? []) as Station[]
  const savedAssign = (study.settings.element_stations ?? {}) as Record<string, string>
  const savedPrecedence = (study.settings.precedence ?? {}) as Record<string, string[]>
  const signature = JSON.stringify([savedStations, savedAssign, savedPrecedence])
  const [draft, setDraft] = useState({ stations: savedStations, assign: savedAssign, precedence: savedPrecedence, signature })
  if (draft.signature !== signature) setDraft({ stations: savedStations, assign: savedAssign, precedence: savedPrecedence, signature })
  const save = useSaveSettings(study, 'Line layout saved; the balance is recomputing.')

  if (data.applicable === false) return <Note>{data.reason}</Note>
  const tasks: A[] = data.tasks ?? []
  const takt: number | null = data.takt_s
  const m = data.current ?? {}
  const p = data.proposal
  const dirty = JSON.stringify([draft.stations, draft.assign, draft.precedence]) !== JSON.stringify([savedStations, savedAssign, savedPrecedence])
  const codes = draft.stations.map((st) => st.code.trim())
  const invalid = codes.some((c) => !/^[A-Za-z0-9._-]{1,20}$/.test(c)) || new Set(codes).size !== codes.length || draft.stations.some((st) => !st.name.trim())

  // Today's loads from the draft so the effect of a reassignment shows before saving.
  const draftStations = draft.stations.map((st) => {
    const ts = tasks.filter((t) => draft.assign[t.key] === st.code)
    return { code: st.code, name: st.name, tasks: ts, load_s: ts.reduce((a, t) => a + t.time_s, 0) }
  })
  const draftMax = Math.max(0, ...draftStations.map((st) => st.load_s))
  const draftUsed = draftStations.filter((st) => st.load_s > 0)
  const draftEff = draftMax > 0 && draftUsed.length ? draftUsed.reduce((a, st) => a + st.load_s, 0) / (draftUsed.length * draftMax) : null

  const setStations = (stations: Station[]) => setDraft((d) => ({ ...d, stations }))
  const assign = (key: string, code: string) => setDraft((d) => {
    const next = { ...d.assign }
    if (code) next[key] = code; else delete next[key]
    return { ...d, assign: next }
  })
  const removeStation = (i: number) => setDraft((d) => {
    const code = d.stations[i]?.code
    return { ...d, stations: d.stations.filter((_, j) => j !== i), assign: Object.fromEntries(Object.entries(d.assign).filter(([, c]) => c !== code)) }
  })
  const useProposal = () => {
    if (!p) return
    const stations: Station[] = p.stations.map((_: A, i: number) => ({ code: `S${String(i + 1).padStart(2, '0')}`, name: `Station ${i + 1}` }))
    const next: Record<string, string> = {}
    p.stations.forEach((st: A, i: number) => st.tasks.forEach((t: A) => { next[t.key] = stations[i]?.code ?? '' }))
    setDraft((d) => ({ ...d, stations, assign: next }))
  }
  const submit = () => save.mutate({ settings: {
    stations: draft.stations.map((st) => ({ code: st.code.trim(), name: st.name.trim() })),
    element_stations: draft.assign,
    ...(study.settings.precedence_mode === 'custom' ? { precedence: draft.precedence } : {}),
  } })

  return (
    <>
      <StatGrid className="mb-5">
        <Stat label="Takt" value={takt !== null ? s(takt) : 'Not set'} hint={data.demand?.demand_per_period ? `${data.demand.available_minutes_per_period} min ÷ ${data.demand.demand_per_period} units` : data.demand?.demand_per_hour ? `${data.demand.demand_per_hour} per hour` : 'set available time and demand'} tone={takt === null ? 'warning' : undefined} />
        <Stat label="Work content" value={s(data.work_content_s)} hint={`${tasks.length} tasks · min. ${data.min_stations ?? '—'} stations`} />
        <Stat label="Line cycle today" value={m.cycle_time_s !== null && m.cycle_time_s !== undefined ? s(m.cycle_time_s) : '—'} hint={m.bottleneck ? `bottleneck ${m.bottleneck} · ${m.capacity_per_hour}/h` : 'assign tasks to stations'} tone={m.meets_takt === false ? 'danger' : m.meets_takt ? 'success' : undefined} />
        <Stat label="Balance efficiency" value={formatPct(m.efficiency)} hint={m.stations ? `${m.stations} stations · smoothness ${m.smoothness_index}` : undefined} tone={m.efficiency !== null && m.efficiency < 0.8 ? 'warning' : undefined} />
      </StatGrid>
      {(data.notes ?? []).map((n: string) => <Note key={n} tone="warning" className="mb-4">{n}</Note>)}

      <div className="grid gap-5 xl:grid-cols-2">
        <Section title={dirty ? 'Station loads (preview)' : 'Station loads today'} description={dirty ? `Unsaved layout: line cycle ${s(draftMax)}, efficiency ${formatPct(draftEff)}.` : 'Each column is a station; blocks are its tasks. Above the takt line the line cannot keep pace.'}>
          {draftStations.length ? <Yamazumi label="Station loads" stations={toYamazumi(draftStations)} takt={takt} format={(v) => s(v)} /> : <p className="text-sm text-ink-muted">No stations yet{canEdit ? ' — add them below or start from the proposed balance.' : '.'}</p>}
        </Section>
        <Section
          title="Proposed balance"
          description={p ? `Longest task that fits under takt first${data.precedence_mode === 'sequence' ? ', keeping the task order' : data.precedence_mode === 'custom' ? ', respecting the predecessors' : ''}: ${p.metrics.stations} stations, line cycle ${s(p.metrics.cycle_time_s)}, efficiency ${formatPct(p.metrics.efficiency)}.` : 'Needs takt.'}
          actions={canEdit && p ? <Button size="sm" variant="secondary" onClick={useProposal}><Wand2 /> Use as layout</Button> : null}
        >
          {p ? <Yamazumi label="Proposed station loads" stations={toYamazumi(p.stations)} takt={takt} format={(v) => s(v)} /> : <p className="text-sm text-ink-muted">Set the available time and demand in the calculation settings to get takt and a proposal.</p>}
        </Section>
      </div>

      <Section
        title="Stations and task assignment"
        description="Today's layout of the line. Task time = standard time (or observed mean) × occurrences per cycle."
        actions={canEdit ? <Button size="sm" disabled={!dirty || invalid} loading={save.isPending} onClick={submit}><Save /> Save layout</Button> : null}
      >
        {canEdit ? (
          <div className="mb-4 flex flex-col gap-2">
            {draft.stations.map((st, i) => (
              <div key={i} className="flex flex-wrap items-center gap-2">
                <Input aria-label={`Station ${i + 1} code`} className="h-8 w-28 text-sm" maxLength={20} value={st.code} onChange={(e) => setStations(draft.stations.map((x, j) => (j === i ? { ...x, code: e.target.value } : x)))} />
                <Input aria-label={`Station ${i + 1} name`} className="h-8 w-64 text-sm" maxLength={100} value={st.name} onChange={(e) => setStations(draft.stations.map((x, j) => (j === i ? { ...x, name: e.target.value } : x)))} />
                <span className="tabular text-sm text-ink-secondary">{s(draftStations[i]?.load_s)}{takt && (draftStations[i]?.load_s ?? 0) > takt ? <Badge tone="danger" className="ml-2">over takt</Badge> : null}</span>
                <Button size="icon" variant="ghost" aria-label={`Remove station ${st.code || i + 1}`} onClick={() => removeStation(i)}><Trash2 /></Button>
              </div>
            ))}
            <div>
              <Button size="sm" variant="secondary" onClick={() => setStations([...draft.stations, { code: `S${String(draft.stations.length + 1).padStart(2, '0')}`, name: `Station ${draft.stations.length + 1}` }])}><Plus /> Add station</Button>
            </div>
            {invalid ? <p className="text-sm text-warning">Each station needs a unique code (letters, digits, . _ -) and a name.</p> : null}
          </div>
        ) : null}
        <SimpleTable caption="Tasks and their station" rows={tasks} getKey={(t) => t.key} columns={[
          { header: 'Task', cell: (t) => <span className="font-medium">{el(t)}</span> },
          { header: 'Time per unit', numeric: true, cell: (t) => <span className={takt && t.time_s > takt ? 'font-semibold text-danger' : undefined}>{s(t.time_s)}</span> },
          { header: 'Per cycle', numeric: true, cell: (t) => t.frequency },
          { header: 'n', numeric: true, cell: (t) => t.n },
          { header: 'Station', cell: (t) => canEdit ? (
            <Select aria-label={`Station for ${el(t)}`} className="h-8 w-60 text-sm" value={draft.assign[t.key] ?? ''} onChange={(e) => assign(t.key, e.target.value)}>
              <option value="">Not assigned</option>
              {draft.stations.map((st) => <option key={st.code} value={st.code}>{st.code} · {st.name}</option>)}
            </Select>
          ) : (draft.assign[t.key] ?? '—') },
          ...(study.settings.precedence_mode === 'custom' ? [{ header: 'Must follow', cell: (t: A) => canEdit ? (
            <select multiple aria-label={`Predecessors of ${el(t)}`} className="h-16 w-48 rounded-md border border-line-strong bg-surface text-xs text-ink" value={draft.precedence[t.key] ?? []}
              onChange={(e) => { const v = Array.from(e.target.selectedOptions).map((o) => o.value); setDraft((d) => ({ ...d, precedence: { ...d.precedence, [t.key]: v } })) }}>
              {tasks.filter((o) => o.key !== t.key).map((o) => <option key={o.key} value={o.key}>{o.code ?? o.name}</option>)}
            </select>
          ) : (draft.precedence[t.key] ?? []).map((k) => tasks.find((o) => o.key === k)?.code ?? '?').join(', ') || '—' }] : []),
        ]} />
      </Section>
    </>
  )
}
