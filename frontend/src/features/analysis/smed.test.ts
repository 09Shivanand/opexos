import { describe, expect, it } from 'vitest'
import { smedPreview, type SmedPlan } from './smed'

const plan = (type: SmedPlan['type'], action: SmedPlan['action'] = 'keep', pct = ''): SmedPlan => ({ type, action, reduction_pct: pct, note: '' })

describe('SMED plan preview', () => {
  // Same tablet-press figures as the backend SmedStudyTest.
  const elements = [
    { key: 'a', per_changeover_s: 300 }, { key: 'b', per_changeover_s: 600 }, { key: 'c', per_changeover_s: 960 },
    { key: 'd', per_changeover_s: 480 }, { key: 'e', per_changeover_s: 240 }, { key: 'f', per_changeover_s: 180 },
  ]

  it('counts unclassified work as internal and applies each action', () => {
    const r = smedPreview(elements, { a: plan('internal'), b: plan('internal', 'externalize'), c: plan('internal', 'reduce', '50'), d: plan('internal', 'reduce', '25'), e: plan('internal') })
    expect(r.current).toEqual({ internal: 2760, external: 0 })
    expect(r.proposed).toEqual({ internal: 1560, external: 600 })
    expect(r.rows.c?.saving_s).toBe(480)
  })

  it('ignores moving external work to external and clamps reductions', () => {
    const r = smedPreview([{ key: 'x', per_changeover_s: 100 }, { key: 'y', per_changeover_s: 50 }], { x: plan('external', 'externalize'), y: plan('internal', 'reduce', '150') })
    expect(r.current).toEqual({ internal: 50, external: 100 })
    expect(r.proposed).toEqual({ internal: 0, external: 100 })
  })
})
