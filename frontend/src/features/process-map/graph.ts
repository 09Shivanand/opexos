import type { ProcessMapGraph, ProcessStepType } from '@/lib/domain'

export interface EditLane { key: string; name: string; kind: string }
export interface EditStep { key: string; lane: string | null; type: ProcessStepType; code: string; name: string; planned_duration_s: number | null; x: number; y: number }
export interface EditFlow { from: string; to: string; label: string; kind: 'normal' | 'rework' | 'loop' | 'exception' }
export interface EditGraph { lanes: EditLane[]; steps: EditStep[]; flows: EditFlow[] }

export const LANE_H = 120
export const LABEL_W = 150
export const STEP_W = 132
export const STEP_H = 56

export function fromServer(m: ProcessMapGraph): EditGraph {
  return {
    lanes: [...m.lanes].sort((a, b) => a.sort_order - b.sort_order).map((l) => ({ key: l.id, name: l.name, kind: l.kind })),
    steps: [...m.steps].sort((a, b) => a.sort_order - b.sort_order).map((s) => ({ key: s.id, lane: s.lane_id, type: s.type, code: s.code ?? '', name: s.name, planned_duration_s: s.planned_duration_s, x: Number(s.x) || 0, y: Number(s.y) || 0 })),
    flows: m.flows.map((f) => ({ from: f.from, to: f.to, label: f.label ?? '', kind: f.kind })),
  }
}

export function toServer(g: EditGraph) {
  return {
    lanes: g.lanes.map((l) => ({ key: l.key, name: l.name, kind: l.kind })),
    steps: [...g.steps].sort((a, b) => a.x - b.x).map((s) => ({ key: s.key, lane: s.lane, type: s.type, code: s.code || null, name: s.name, planned_duration_s: s.planned_duration_s, x: Math.round(s.x), y: Math.round(s.y) })),
    flows: g.flows.map((f) => ({ from: f.from, to: f.to, label: f.label || null, kind: f.kind })),
  }
}

/** The same checks the server makes, so problems show while drawing. */
export function validate(g: EditGraph): string[] {
  const issues: string[] = []
  const starts = g.steps.filter((s) => s.type === 'start')
  if (starts.length !== 1) issues.push('A map has exactly one start.')
  if (!g.steps.some((s) => s.type === 'end')) issues.push('Add at least one end.')
  const out = new Map<string, Set<string>>()
  for (const f of g.flows) out.set(f.from, new Set([...(out.get(f.from) ?? []), f.to]))
  for (const s of g.steps) {
    if (s.type === 'decision' && (out.get(s.key)?.size ?? 0) < 2) issues.push(`Decision “${s.name}” needs two outgoing flows.`)
    if (s.type === 'end' && out.get(s.key)?.size) issues.push(`End “${s.name}” cannot flow onwards.`)
    if (!s.name.trim()) issues.push('Every step needs a name.')
  }
  const first = starts[0]
  if (starts.length === 1 && first) {
    const seen = new Set([first.key])
    const queue = [first.key]
    while (queue.length) for (const n of out.get(queue.shift()!) ?? []) if (!seen.has(n)) { seen.add(n); queue.push(n) }
    const orphans = g.steps.filter((s) => !seen.has(s.key))
    if (orphans.length) issues.push(`Not reachable from the start: ${orphans.map((o) => o.name).join(', ')}.`)
  }
  return [...new Set(issues)]
}

/** Left-to-right layout following the flow (longest path from the start). */
export function autoLayout(g: EditGraph): EditGraph {
  const start = g.steps.find((s) => s.type === 'start')
  const rank = new Map<string, number>()
  if (start) {
    rank.set(start.key, 0)
    const forward = g.flows.filter((f) => f.kind === 'normal' || f.kind === 'exception')
    for (let i = 0; i < g.steps.length; i++) {
      for (const f of forward) {
        const r = rank.get(f.from)
        if (r !== undefined && (rank.get(f.to) ?? -1) < r + 1 && r + 1 < g.steps.length) rank.set(f.to, r + 1)
      }
    }
  }
  let extra = Math.max(0, ...rank.values()) + 1
  return { ...g, steps: g.steps.map((s) => ({ ...s, x: LABEL_W + 30 + (rank.get(s.key) ?? extra++) * (STEP_W + 40) })) }
}

let counter = 0
export function newKey(prefix: string): string {
  counter += 1
  return `${prefix}-${Date.now().toString(36)}-${counter}`
}
