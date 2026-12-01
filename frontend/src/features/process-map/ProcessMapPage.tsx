import { CheckCircle2, LayoutGrid, Plus, Save, Trash2, Upload } from 'lucide-react'
import { useEffect, useMemo, useRef, useState, type PointerEvent as RPointerEvent, type KeyboardEvent as RKeyboardEvent } from 'react'
import { useParams } from 'react-router-dom'
import { useApi, useApiMutation } from '@/lib/hooks'
import { PROCESS_STEP_TYPES, type ProcessMapGraph, type ProcessStepType, type Study } from '@/lib/domain'
import { humanize } from '@/lib/labels'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Field } from '@/components/ui/field'
import { Input, Select } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { Note } from '@/components/ui/stat'
import { ErrorState, LoadingState } from '@/components/ui/states'
import { autoLayout, fromServer, LABEL_W, LANE_H, newKey, STEP_H, STEP_W, toServer, validate, type EditGraph, type EditStep } from './graph'

const TYPE_STYLE: Record<ProcessStepType, { fill: string; stroke: string; dash?: string }> = {
  start: { fill: 'var(--success-soft)', stroke: 'var(--success)' },
  end: { fill: 'var(--surface-sunken)', stroke: 'var(--ink-secondary)' },
  activity: { fill: 'var(--surface)', stroke: 'var(--primary)' },
  decision: { fill: 'var(--warning-soft)', stroke: 'var(--warning)' },
  handoff: { fill: 'var(--info-soft)', stroke: 'var(--info)' },
  wait: { fill: 'var(--warning-soft)', stroke: 'var(--warning)', dash: '5 4' },
  approval: { fill: 'var(--intel-soft)', stroke: 'var(--intel)' },
  rework: { fill: 'var(--danger-soft)', stroke: 'var(--danger)' },
  loop: { fill: 'var(--surface)', stroke: 'var(--ink-muted)', dash: '2 3' },
}

export function ProcessMapPage() {
  const { id = '' } = useParams()
  const study = useApi<Study>(`/studies/${id}`)
  const map = useApi<ProcessMapGraph | null>(`/studies/${id}/process-map`)
  const create = useApiMutation<{ study_id: string; name: string }>('post', '/process-maps', { invalidate: [`/studies/${id}`] })

  if (study.isLoading || map.isLoading) return <LoadingState />
  if (study.error || !study.data) return <ErrorState error={study.error} onRetry={study.refetch} />
  const s = study.data
  return (
    <>
      <PageHeader crumbs={[{ label: 'Studies', to: '/studies' }, { label: s.code, to: `/studies/${s.id}` }, { label: 'Process map' }]} title="Process map"
        description="Draw the process as it runs today: swimlanes for who does the work, steps by type, and the flows between them. Observers time the steps of the published map." />
      {map.data ? <Editor key={map.data.id + map.data.version} map={map.data} /> : (
        <Card className="p-6">
          <p className="mb-4 text-ink-secondary">This study has no process map yet.</p>
          <Button loading={create.isPending} onClick={() => create.mutate({ study_id: s.id, name: `${s.name} — as-is` })}><Plus /> Start a map</Button>
        </Card>
      )}
    </>
  )
}

function starter(): EditGraph {
  const lane = { key: newKey('lane'), name: 'Team', kind: 'department' }
  const start = { key: newKey('step'), lane: lane.key, type: 'start' as const, code: '', name: 'Start', planned_duration_s: null, x: LABEL_W + 30, y: 0 }
  const act = { key: newKey('step'), lane: lane.key, type: 'activity' as const, code: 'S-01', name: 'First step', planned_duration_s: null, x: LABEL_W + 200, y: 0 }
  const end = { key: newKey('step'), lane: lane.key, type: 'end' as const, code: '', name: 'End', planned_duration_s: null, x: LABEL_W + 370, y: 0 }
  return { lanes: [lane], steps: [start, act, end], flows: [{ from: start.key, to: act.key, label: '', kind: 'normal' }, { from: act.key, to: end.key, label: '', kind: 'normal' }] }
}

function Editor({ map }: { map: ProcessMapGraph }) {
  const initial = useMemo(() => (map.steps.length ? fromServer(map) : starter()), [map])
  const [g, setG] = useState<EditGraph>(initial)
  const [sel, setSel] = useState<string | null>(null)
  const [dirty, setDirty] = useState(!map.steps.length)
  const inv = ['/studies', '/process-maps']
  const save = useApiMutation<ReturnType<typeof toServer>>('put', `/process-maps/${map.id}`, { invalidate: inv, onSuccess: () => setDirty(false) })
  const publish = useApiMutation('post', `/process-maps/${map.id}/publish`, { invalidate: inv })
  const issues = validate(g)
  const update = (fn: (g: EditGraph) => EditGraph) => { setG(fn); setDirty(true) }
  const step = g.steps.find((s) => s.key === sel)

  const addStep = (type: ProcessStepType) => {
    const key = newKey('step')
    const maxX = Math.max(LABEL_W, ...g.steps.map((s) => s.x))
    update((x) => ({ ...x, steps: [...x.steps, { key, lane: g.lanes[0]?.key ?? null, type, code: '', name: humanize(type), planned_duration_s: null, x: maxX + STEP_W + 40, y: 0 }] }))
    setSel(key)
  }
  const patchStep = (p: Partial<EditStep>) => update((x) => ({ ...x, steps: x.steps.map((s) => (s.key === sel ? { ...s, ...p } : s)) }))
  const removeStep = () => { update((x) => ({ ...x, steps: x.steps.filter((s) => s.key !== sel), flows: x.flows.filter((f) => f.from !== sel && f.to !== sel) })); setSel(null) }

  return (
    <div className="grid gap-4 xl:grid-cols-[1fr_22rem]">
      <div className="min-w-0">
        <div className="mb-3 flex flex-wrap items-center gap-2">
          <Badge tone={map.status === 'published' ? 'success' : 'neutral'}>{map.status === 'published' ? `Published · v${map.version}` : 'Draft'}</Badge>
          <Button size="sm" variant="secondary" onClick={() => update((x) => ({ ...x, lanes: [...x.lanes, { key: newKey('lane'), name: `Lane ${x.lanes.length + 1}`, kind: 'department' }] }))}><Plus /> Lane</Button>
          <Select aria-label="Add step" value="" onChange={(e) => e.target.value && addStep(e.target.value as ProcessStepType)} className="h-7 w-36 text-sm">
            <option value="">+ Add step…</option>
            {PROCESS_STEP_TYPES.map((t) => <option key={t} value={t}>{humanize(t)}</option>)}
          </Select>
          <Button size="sm" variant="ghost" onClick={() => update(autoLayout)}><LayoutGrid /> Tidy layout</Button>
          <div className="ml-auto flex gap-2">
            <Button size="sm" variant="secondary" disabled={!dirty || issues.length > 0} loading={save.isPending} onClick={() => save.mutate(toServer(g))}><Save /> Save</Button>
            <Button size="sm" disabled={dirty || issues.length > 0} loading={publish.isPending} onClick={() => publish.mutate(undefined)}><Upload /> {map.status === 'published' ? 'Republish' : 'Publish'}</Button>
          </div>
        </div>
        {issues.length ? <Note tone="warning" className="mb-3">{issues.join(' ')}</Note> : dirty ? <Note className="mb-3">Unsaved changes.</Note> : <Note className="mb-3"><CheckCircle2 className="mr-1 inline size-4 text-success" />Saved. {map.status === 'published' ? 'Observers capture against this version.' : 'Publish to open it for capture.'}</Note>}
        <Canvas g={g} sel={sel} onSelect={setSel} onMove={(key, x, lane) => update((gg) => ({ ...gg, steps: gg.steps.map((s) => (s.key === key ? { ...s, x, lane } : s)) }))} />
      </div>

      <aside className="flex flex-col gap-4">
        {step ? (
          <Card>
            <CardHeader title="Step" actions={<Button size="icon" variant="ghost" aria-label="Delete step" onClick={removeStep}><Trash2 /></Button>} />
            <div className="flex flex-col gap-3 p-4">
              <Field label="Name"><Input value={step.name} onChange={(e) => patchStep({ name: e.target.value })} /></Field>
              <Field label="Code" optional><Input value={step.code} onChange={(e) => patchStep({ code: e.target.value })} /></Field>
              <Field label="Type">
                <Select value={step.type} onChange={(e) => patchStep({ type: e.target.value as ProcessStepType })}>
                  {PROCESS_STEP_TYPES.map((t) => <option key={t} value={t}>{humanize(t)}</option>)}
                </Select>
              </Field>
              <Field label="Lane">
                <Select value={step.lane ?? ''} onChange={(e) => patchStep({ lane: e.target.value || null })}>
                  {g.lanes.map((l) => <option key={l.key} value={l.key}>{l.name}</option>)}
                </Select>
              </Field>
              <Field label="Planned duration (s)" optional><Input type="number" min={0} value={step.planned_duration_s ?? ''} onChange={(e) => patchStep({ planned_duration_s: e.target.value === '' ? null : Number(e.target.value) })} /></Field>
              <Flows g={g} step={step} update={update} />
            </div>
          </Card>
        ) : <Note>Select a step to edit it and connect it. Drag steps to move them between lanes.</Note>}
        <Card>
          <CardHeader title="Lanes" description="Who or what performs the steps." />
          <ul className="flex flex-col gap-2 p-4">
            {g.lanes.map((l, i) => (
              <li key={l.key} className="flex items-center gap-2">
                <Input aria-label="Lane name" className="min-w-0 flex-1" value={l.name} onChange={(e) => update((x) => ({ ...x, lanes: x.lanes.map((y) => (y.key === l.key ? { ...y, name: e.target.value } : y)) }))} />
                <Select aria-label="Lane kind" value={l.kind} onChange={(e) => update((x) => ({ ...x, lanes: x.lanes.map((y) => (y.key === l.key ? { ...y, kind: e.target.value } : y)) }))} className="w-36 shrink-0">
                  {['department', 'role', 'system', 'external', 'customer'].map((k) => <option key={k} value={k}>{humanize(k)}</option>)}
                </Select>
                <Button size="icon" variant="ghost" aria-label="Remove lane" disabled={g.lanes.length <= 1 || g.steps.some((s) => s.lane === l.key)} onClick={() => update((x) => ({ ...x, lanes: x.lanes.filter((y) => y.key !== l.key) }))}><Trash2 /></Button>
                {i === 0 ? null : null}
              </li>
            ))}
          </ul>
        </Card>
      </aside>
    </div>
  )
}

function Flows({ g, step, update }: { g: EditGraph; step: EditStep; update: (fn: (g: EditGraph) => EditGraph) => void }) {
  const out = g.flows.filter((f) => f.from === step.key)
  const [to, setTo] = useState('')
  const [kind, setKind] = useState<'normal' | 'rework'>('normal')
  const name = (k: string) => g.steps.find((s) => s.key === k)?.name ?? '?'
  return (
    <div>
      <p className="mb-1.5 text-sm font-medium text-ink">Goes to</p>
      <ul className="mb-2 flex flex-col gap-1">
        {out.map((f) => (
          <li key={f.to} className="flex items-center gap-2 text-sm">
            <span className="flex-1 text-ink">→ {name(f.to)}{f.kind !== 'normal' ? <Badge tone="danger" className="ml-1">{f.kind}</Badge> : null}</span>
            {step.type === 'decision' ? <Input aria-label="Branch label" value={f.label} placeholder="Yes / No" onChange={(e) => update((x) => ({ ...x, flows: x.flows.map((y) => (y.from === f.from && y.to === f.to ? { ...y, label: e.target.value } : y)) }))} className="h-7 w-20 text-xs" /> : null}
            <Button size="icon" variant="ghost" aria-label="Remove flow" onClick={() => update((x) => ({ ...x, flows: x.flows.filter((y) => !(y.from === f.from && y.to === f.to)) }))}><Trash2 /></Button>
          </li>
        ))}
      </ul>
      {step.type !== 'end' ? (
        <div className="flex gap-1">
          <Select aria-label="Next step" value={to} onChange={(e) => setTo(e.target.value)} className="h-8 flex-1 text-sm">
            <option value="">Add a flow to…</option>
            {g.steps.filter((s) => s.key !== step.key && s.type !== 'start' && !out.some((f) => f.to === s.key)).map((s) => <option key={s.key} value={s.key}>{s.name}</option>)}
          </Select>
          <Select aria-label="Flow kind" value={kind} onChange={(e) => setKind(e.target.value as typeof kind)} className="h-8 w-24 text-sm"><option value="normal">Normal</option><option value="rework">Rework</option></Select>
          <Button size="sm" disabled={!to} onClick={() => { update((x) => ({ ...x, flows: [...x.flows, { from: step.key, to, label: '', kind }] })); setTo('') }}>Add</Button>
        </div>
      ) : null}
    </div>
  )
}

function Canvas({ g, sel, onSelect, onMove }: { g: EditGraph; sel: string | null; onSelect: (k: string | null) => void; onMove: (key: string, x: number, lane: string | null) => void }) {
  const svg = useRef<SVGSVGElement>(null)
  const [drag, setDrag] = useState<{ key: string; dx: number } | null>(null)
  const laneIndex = (lane: string | null) => Math.max(0, g.lanes.findIndex((l) => l.key === lane))
  const pos = (s: EditStep) => ({ x: s.x, y: laneIndex(s.lane) * LANE_H + (LANE_H - STEP_H) / 2 })
  const width = Math.max(900, ...g.steps.map((s) => s.x + STEP_W + 60))
  const height = Math.max(1, g.lanes.length) * LANE_H

  const point = (e: { clientX: number; clientY: number }) => {
    const r = svg.current!.getBoundingClientRect()
    return { x: ((e.clientX - r.left) / r.width) * width, y: ((e.clientY - r.top) / r.height) * height }
  }
  useEffect(() => {
    if (!drag) return
    const move = (e: PointerEvent) => {
      const p = point(e)
      const lane = g.lanes[Math.min(g.lanes.length - 1, Math.max(0, Math.floor(p.y / LANE_H)))]?.key ?? null
      onMove(drag.key, Math.max(LABEL_W + 10, p.x - drag.dx), lane)
    }
    const up = () => setDrag(null)
    window.addEventListener('pointermove', move)
    window.addEventListener('pointerup', up)
    return () => { window.removeEventListener('pointermove', move); window.removeEventListener('pointerup', up) }
  })

  // Keyboard equivalent of dragging: ←/→ move along the lane, ↑/↓ change lane (Shift = larger steps).
  const keys = (e: RKeyboardEvent, s: EditStep) => {
    if (e.key === 'Enter' || e.key === ' ') {
      e.preventDefault()
      onSelect(s.key)
      return
    }
    const step = e.shiftKey ? 80 : 20
    const lane = laneIndex(s.lane)
    const moves: Record<string, [number, number]> = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }
    const m = moves[e.key]
    if (!m) return
    e.preventDefault()
    onSelect(s.key)
    const nextLane = g.lanes[Math.min(g.lanes.length - 1, Math.max(0, lane + m[1]))]?.key ?? s.lane
    onMove(s.key, Math.max(LABEL_W + 10, s.x + m[0]), nextLane)
  }

  const down = (e: RPointerEvent, s: EditStep) => {
    e.stopPropagation()
    onSelect(s.key)
    setDrag({ key: s.key, dx: point(e).x - s.x })
  }

  return (
    <div className="overflow-x-auto rounded-lg border border-line bg-surface">
      <svg ref={svg} viewBox={`0 0 ${width} ${height}`} style={{ width, maxWidth: 'none' }} className="block touch-none select-none" role="group" aria-label="Process map. Tab to a step, Enter to select it, arrow keys to move it." onPointerDown={() => onSelect(null)}>
        <defs>
          <marker id="arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" fill="var(--ink-secondary)" /></marker>
          <marker id="arrow-r" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse"><path d="M0,0 L10,5 L0,10 z" fill="var(--danger)" /></marker>
        </defs>
        {g.lanes.map((l, i) => (
          <g key={l.key}>
            <rect x={0} y={i * LANE_H} width={width} height={LANE_H} fill={i % 2 ? 'var(--surface-sunken)' : 'var(--surface)'} />
            <line x1={0} x2={width} y1={(i + 1) * LANE_H} y2={(i + 1) * LANE_H} stroke="var(--line)" />
            <rect x={0} y={i * LANE_H} width={LABEL_W - 20} height={LANE_H} fill="var(--primary-soft)" />
            <text x={12} y={i * LANE_H + LANE_H / 2} fontSize={13} fontWeight={600} fill="var(--primary-ink)" dominantBaseline="middle">{l.name}</text>
            <text x={12} y={i * LANE_H + LANE_H / 2 + 16} fontSize={10} fill="var(--ink-muted)">{humanize(l.kind)}</text>
          </g>
        ))}
        {g.flows.map((f, i) => {
          const a = g.steps.find((s) => s.key === f.from)
          const b = g.steps.find((s) => s.key === f.to)
          if (!a || !b) return null
          const pa = pos(a)
          const pb = pos(b)
          const back = pb.x < pa.x
          const x1 = back ? pa.x + STEP_W / 2 : pa.x + STEP_W
          const y1 = back ? pa.y + STEP_H : pa.y + STEP_H / 2
          const x2 = back ? pb.x + STEP_W / 2 : pb.x
          const y2 = back ? pb.y + STEP_H : pb.y + STEP_H / 2
          const mid = (x1 + x2) / 2
          const d = back ? `M${x1},${y1} C${x1},${y1 + 40} ${x2},${y2 + 40} ${x2},${y2 + 2}` : `M${x1},${y1} C${mid},${y1} ${mid},${y2} ${x2 - 2},${y2}`
          const rework = f.kind !== 'normal'
          return (
            <g key={i}>
              <path d={d} fill="none" stroke={rework ? 'var(--danger)' : 'var(--ink-secondary)'} strokeWidth={1.5} strokeDasharray={rework ? '5 4' : undefined} markerEnd={`url(#${rework ? 'arrow-r' : 'arrow'})`} />
              {f.label ? <text x={back ? mid : mid} y={back ? Math.max(y1, y2) + 34 : (y1 + y2) / 2 - 6} fontSize={11} textAnchor="middle" fill="var(--ink-secondary)">{f.label}</text> : null}
            </g>
          )
        })}
        {g.steps.map((s) => {
          const p = pos(s)
          const st = TYPE_STYLE[s.type]
          const selected = s.key === sel
          const common = { fill: st.fill, stroke: selected ? 'var(--focus)' : st.stroke, strokeWidth: selected ? 3 : 1.5, strokeDasharray: st.dash }
          return (
            <g key={s.key} transform={`translate(${p.x},${p.y})`} onPointerDown={(e) => down(e, s)} style={{ cursor: 'grab' }} role="button" aria-label={`${humanize(s.type)} step ${s.name}`} tabIndex={0} onKeyDown={(e) => keys(e, s)}>
              {s.type === 'decision' ? (
                <polygon points={`${STEP_W / 2},0 ${STEP_W},${STEP_H / 2} ${STEP_W / 2},${STEP_H} 0,${STEP_H / 2}`} {...common} />
              ) : s.type === 'start' || s.type === 'end' ? (
                <rect width={STEP_W} height={STEP_H} rx={STEP_H / 2} {...common} />
              ) : (
                <rect width={STEP_W} height={STEP_H} rx={6} {...common} />
              )}
              <text x={STEP_W / 2} y={s.code ? STEP_H / 2 - 7 : STEP_H / 2} fontSize={12} textAnchor="middle" dominantBaseline="middle" fill="var(--ink)" fontWeight={500}>{s.name.length > 20 ? `${s.name.slice(0, 19)}…` : s.name}</text>
              {s.code ? <text x={STEP_W / 2} y={STEP_H / 2 + 10} fontSize={10} textAnchor="middle" fill="var(--ink-muted)">{s.code} · {s.type}</text> : null}
            </g>
          )
        })}
      </svg>
    </div>
  )
}
