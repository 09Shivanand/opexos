import { describe, expect, it } from 'vitest'
import { autoLayout, toServer, validate, type EditGraph } from './graph'

const base: EditGraph = {
  lanes: [{ key: 'l1', name: 'Desk', kind: 'department' }],
  steps: [
    { key: 's', lane: 'l1', type: 'start', code: '', name: 'Arrive', planned_duration_s: null, x: 0, y: 0 },
    { key: 'a', lane: 'l1', type: 'activity', code: 'A', name: 'Register', planned_duration_s: null, x: 0, y: 0 },
    { key: 'd', lane: 'l1', type: 'decision', code: '', name: 'OK?', planned_duration_s: null, x: 0, y: 0 },
    { key: 'r', lane: 'l1', type: 'rework', code: '', name: 'Fix', planned_duration_s: null, x: 0, y: 0 },
    { key: 'e', lane: 'l1', type: 'end', code: '', name: 'Done', planned_duration_s: null, x: 0, y: 0 },
  ],
  flows: [
    { from: 's', to: 'a', label: '', kind: 'normal' }, { from: 'a', to: 'd', label: '', kind: 'normal' },
    { from: 'd', to: 'e', label: 'Yes', kind: 'normal' }, { from: 'd', to: 'r', label: 'No', kind: 'rework' }, { from: 'r', to: 'a', label: '', kind: 'rework' },
  ],
}

describe('process map graph', () => {
  it('accepts a valid map', () => {
    expect(validate(base)).toEqual([])
  })

  it('flags a decision with one branch and unreachable steps', () => {
    const g = { ...base, flows: base.flows.filter((f) => f.to !== 'r') }
    const issues = validate(g)
    expect(issues.some((i) => i.includes('Decision'))).toBe(true)
    expect(issues.some((i) => i.includes('Not reachable') && i.includes('Fix'))).toBe(true)
  })

  it('lays out left to right along normal flows and orders steps by position', () => {
    const laid = autoLayout(base)
    const x: Record<string, number> = Object.fromEntries(laid.steps.map((s) => [s.key, s.x]))
    expect(x.s!).toBeLessThan(x.a!)
    expect(x.a!).toBeLessThan(x.d!)
    expect(x.d!).toBeLessThan(x.e!)
    expect(toServer(laid).steps[0]?.key).toBe('s')
  })
})
