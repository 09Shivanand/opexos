// SMED plan types and the client-side preview of a plan (mirrors the server calculation).

export type SmedType = 'internal' | 'external' | ''
export type SmedAction = 'keep' | 'externalize' | 'eliminate' | 'reduce'
export interface SmedPlan { type: SmedType; action: SmedAction; reduction_pct: string; note: string }

export const ACTION_LABEL: Record<SmedAction, string> = { keep: 'Keep as is', externalize: 'Move to external', eliminate: 'Eliminate', reduce: 'Reduce' }

/** Same rules as the server (Smed::compute) so the plan can be judged before it is saved. */
export function smedPreview(elements: { key: string; per_changeover_s: number }[], plan: Record<string, SmedPlan>) {
  let curI = 0, curE = 0, propI = 0, propE = 0
  const rows = elements.map((e) => {
    const p = plan[e.key]
    const t = Number(e.per_changeover_s) || 0
    const side = p?.type || 'internal'
    let action: SmedAction = p?.action ?? 'keep'
    if (action === 'externalize' && side === 'external') action = 'keep'
    const pct = action === 'reduce' ? Math.max(0, Math.min(100, Number(p?.reduction_pct) || 0)) : 0
    const [pi, pe] = action === 'externalize' ? [0, t] : action === 'eliminate' ? [0, 0] : action === 'reduce'
      ? (side === 'internal' ? [t * (1 - pct / 100), 0] : [0, t * (1 - pct / 100)])
      : (side === 'internal' ? [t, 0] : [0, t])
    const ci = side === 'internal' ? t : 0
    curI += ci; curE += side === 'external' ? t : 0; propI += pi; propE += pe
    return { key: e.key, proposed_internal_s: pi, saving_s: ci - pi }
  })
  return { rows: Object.fromEntries(rows.map((r) => [r.key, r])), current: { internal: curI, external: curE }, proposed: { internal: propI, external: propE } }
}
