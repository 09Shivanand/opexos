import { create } from 'zustand'
import { createJSONStorage, persist } from 'zustand/middleware'
import { api, ApiError } from '@/lib/api'

/**
 * Offline-first capture queue. Every observation gets a client UUID the moment it is
 * recorded and is kept on the device until the server confirms it. Re-sending is safe:
 * the API is idempotent on client_uuid, so a flaky connection never creates duplicates.
 */

export interface QueuedObservation {
  client_uuid: string
  study_id: string
  label: string
  recorded_at: string
  payload: Record<string, unknown>
  state: 'pending' | 'error'
  error?: string
}

interface BatchResult {
  index: number
  client_uuid: string
  status: 'created' | 'existing' | 'invalid' | 'rejected' | 'error'
  error?: { code: string; message?: string; details?: Record<string, string[]> }
}

interface QueueState {
  items: QueuedObservation[]
  syncing: boolean
  lastSyncAt: string | null
  lastError: string | null
  synced: Record<string, number>
  add: (item: Omit<QueuedObservation, 'state'>) => void
  remove: (uuid: string) => void
  retry: (uuid: string) => void
  sync: (studyId: string) => Promise<void>
}

export const useCaptureQueue = create<QueueState>()(
  persist(
    (set, get) => ({
      items: [],
      syncing: false,
      lastSyncAt: null,
      lastError: null,
      synced: {},
      add: (item) => set((s) => ({ items: [...s.items, { ...item, state: 'pending' }] })),
      remove: (uuid) => set((s) => ({ items: s.items.filter((i) => i.client_uuid !== uuid) })),
      retry: (uuid) => set((s) => ({ items: s.items.map((i) => (i.client_uuid === uuid ? { ...i, state: 'pending', error: undefined } : i)) })),
      sync: async (studyId) => {
        if (get().syncing) return
        const batch = get().items.filter((i) => i.study_id === studyId && i.state === 'pending').slice(0, 200)
        if (!batch.length) return
        set({ syncing: true })
        try {
          const { data } = await api.post<BatchResult[]>(`/studies/${studyId}/observations/batch`, { items: batch.map((b) => ({ ...b.payload, client_uuid: b.client_uuid })) })
          const done = new Set<string>()
          const failed = new Map<string, string>()
          for (const r of data) {
            if (r.status === 'created' || r.status === 'existing') done.add(r.client_uuid)
            else if (r.status === 'invalid' || r.status === 'rejected') failed.set(r.client_uuid, r.error?.message ?? Object.values(r.error?.details ?? {}).flat()[0] ?? 'Not accepted by the server.')
          }
          set((s) => ({
            items: s.items.filter((i) => !done.has(i.client_uuid)).map((i) => (failed.has(i.client_uuid) ? { ...i, state: 'error', error: failed.get(i.client_uuid) } : i)),
            lastSyncAt: new Date().toISOString(),
            lastError: null,
            synced: { ...s.synced, [studyId]: (s.synced[studyId] ?? 0) + done.size },
          }))
        } catch (e) {
          // Offline or server unavailable: keep everything and try again later.
          set({ lastError: e instanceof ApiError ? e.message : 'Could not reach the server.' })
        } finally {
          set({ syncing: false })
        }
      },
    }),
    {
      name: 'opexos.capture-queue',
      storage: createJSONStorage(() => localStorage),
      partialize: ({ items, synced, lastSyncAt }) => ({ items, synced, lastSyncAt }),
    },
  ),
)

export function newUuid(): string {
  if (typeof crypto !== 'undefined' && 'randomUUID' in crypto) return crypto.randomUUID()
  return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
    const r = (Math.random() * 16) | 0
    return (c === 'x' ? r : (r & 0x3) | 0x8).toString(16)
  })
}

/** Builds the API payload for one timed observation. */
export function timedPayload(opts: {
  element: { process_node_id: string | null; study_element_id: string | null; process_map_step_id?: string | null }
  startedAt: number
  endedAt: number
  context: Record<string, unknown>
  classifications?: { scheme_id: string; value_id: string }[]
  rating?: number | null
  notes?: string
}): Record<string, unknown> {
  const p: Record<string, unknown> = {
    started_at: new Date(opts.startedAt).toISOString(),
    ended_at: new Date(opts.endedAt).toISOString(),
    duration_ms: Math.max(0, Math.round(opts.endedAt - opts.startedAt)),
    submit: true,
    ...Object.fromEntries(Object.entries(opts.context).filter(([, v]) => v !== '' && v !== null && v !== undefined)),
  }
  if (opts.element.process_map_step_id) p.process_map_step_id = opts.element.process_map_step_id
  else if (opts.element.process_node_id) p.process_node_id = opts.element.process_node_id
  else p.study_element_id = opts.element.study_element_id
  if (opts.rating) p.performance_rating = opts.rating
  if (opts.classifications?.length) p.classifications = opts.classifications
  if (opts.notes) p.notes = opts.notes
  return p
}
