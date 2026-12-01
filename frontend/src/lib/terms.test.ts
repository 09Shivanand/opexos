import { describe, expect, it } from 'vitest'
import { term } from './terms'

describe('term', () => {
  const healthcare = { batch: { singular: 'Clinic session', plural: 'Clinic sessions' }, operator: { singular: 'Staff member', plural: 'Staff members' } }
  it('uses the workspace vocabulary', () => {
    expect(term(healthcare, 'batch')).toBe('Clinic session')
    expect(term(healthcare, 'operator', { plural: true })).toBe('Staff members')
    expect(term(healthcare, 'operator', { lower: true })).toBe('staff member')
  })
  it('falls back to the defaults', () => {
    expect(term(undefined, 'cycle')).toBe('Cycle')
    expect(term(healthcare, 'equipment', { plural: true })).toBe('Equipment')
  })
})
