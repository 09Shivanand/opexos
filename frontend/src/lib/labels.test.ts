import { describe, expect, it } from 'vitest'
import { formatClock, formatPct, formatSeconds, formatValue, STUDY_TRANSITIONS, transitionLabel } from './labels'

describe('formatting', () => {
  it('formats durations for the shop floor', () => {
    expect(formatSeconds(48.25)).toBe('48.3 s')
    expect(formatSeconds(125)).toBe('2 min 05 s')
    expect(formatSeconds(4320)).toBe('1 h 12 min')
    expect(formatSeconds(null)).toBe('—')
  })

  it('formats the stopwatch and shares', () => {
    expect(formatClock(42_300)).toBe('0:42.3')
    expect(formatClock(3_723_000)).toBe('1:02:03')
    expect(formatPct(0.1259)).toBe('12.6 %')
    expect(formatValue(645, 'duration', 's')).toBe('10 min 45 s')
  })
})

describe('study lifecycle', () => {
  it('mirrors the server transitions and names the moves', () => {
    expect(STUDY_TRANSITIONS.in_progress).toEqual(['data_collection_complete', 'cancelled'])
    expect(STUDY_TRANSITIONS.archived).toEqual(['completed'])
    expect(transitionLabel('analysis', 'in_progress')).toBe('Reopen capture')
    expect(transitionLabel('review', 'report_generation')).toBe('Approve results')
  })
})
