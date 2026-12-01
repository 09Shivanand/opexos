import { afterEach, describe, expect, it, vi } from 'vitest'
import { timedPayload, useCaptureQueue } from './queue'

const item = (uuid: string) => ({ client_uuid: uuid, study_id: 's1', label: uuid, recorded_at: new Date().toISOString(), payload: { process_node_id: 'n', started_at: 'x', duration_ms: 1 } })

describe('capture queue', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    useCaptureQueue.setState({ items: [], syncing: false, lastError: null, synced: {} })
  })

  it('keeps observations on the device until the server confirms them', async () => {
    useCaptureQueue.getState().add(item('a'))
    useCaptureQueue.getState().add(item('b'))
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(JSON.stringify({ data: [
      { index: 0, client_uuid: 'a', status: 'created' },
      { index: 1, client_uuid: 'b', status: 'invalid', error: { code: 'validation_failed', details: { duration_ms: ['Too long.'] } } },
    ] }), { status: 200 })))
    await useCaptureQueue.getState().sync('s1')
    const { items, synced } = useCaptureQueue.getState()
    expect(items.map((i) => i.client_uuid)).toEqual(['b'])
    expect(items[0]?.state).toBe('error')
    expect(items[0]?.error).toBe('Too long.')
    expect(synced.s1).toBe(1)
  })

  it('keeps everything when offline', async () => {
    useCaptureQueue.getState().add(item('a'))
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('Failed to fetch')))
    await useCaptureQueue.getState().sync('s1')
    expect(useCaptureQueue.getState().items).toHaveLength(1)
    expect(useCaptureQueue.getState().lastError).toMatch(/reach the server/)
  })

  it('builds payloads for map steps, nodes and context', () => {
    const p = timedPayload({ element: { process_node_id: null, study_element_id: null, process_map_step_id: 'step-1' }, startedAt: 0, endedAt: 61_500, context: { case_ref: 'C-001', operator_id: '' }, rating: 105 })
    expect(p).toMatchObject({ process_map_step_id: 'step-1', duration_ms: 61_500, case_ref: 'C-001', performance_rating: 105 })
    expect(p).not.toHaveProperty('operator_id')
    expect(p).not.toHaveProperty('process_node_id')
  })
})
