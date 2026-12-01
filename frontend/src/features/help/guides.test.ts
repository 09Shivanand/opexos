import { describe, expect, it } from 'vitest'
import { GUIDES, guideFor } from './guides'

describe('guideFor', () => {
  it('picks the guide for the page first, then the role', () => {
    expect(guideFor('/demo-paper/studies/1/capture', ['tenant_admin'])).toBe('observer')
    expect(guideFor('/demo-paper/settings/users', ['consultant'])).toBe('admin')
    expect(guideFor('/demo-paper', ['customer_viewer'])).toBe('customer')
    expect(guideFor('/demo-paper/studies', ['observer'])).toBe('observer')
    expect(guideFor('/demo-paper', ['tenant_admin'])).toBe('admin')
    expect(guideFor('/demo-paper/findings', ['consultant', 'observer'])).toBe('consultant')
  })

  it('every guide has steps short enough to read on a tablet', () => {
    for (const g of GUIDES) {
      for (const s of g.sections) {
        expect(s.steps.length).toBeGreaterThan(0)
        for (const step of s.steps) expect(step.length).toBeLessThan(260)
      }
    }
  })
})
