import { ClipboardCheck, Square } from 'lucide-react'
import { useEffect, useState } from 'react'
import { useApi } from '@/lib/hooks'
import type { CaptureElement, MasterRecord, Study } from '@/lib/domain'
import { formatClock, formatSeconds } from '@/lib/labels'
import { schemeValues, useClassifications } from '@/components/pickers'
import { Button } from '@/components/ui/button'
import { Input, Select } from '@/components/ui/input'
import { Note } from '@/components/ui/stat'
import { EmptyState } from '@/components/ui/states'
import { cn } from '@/lib/utils'
import { newUuid, timedPayload, useCaptureQueue } from './queue'

/*
 * OEE capture: the observer follows one piece of equipment and taps what it is doing. Each tap
 * closes the running state segment (recorded with its stop reason) and opens the next. Counts of
 * good and rejected units are recorded separately whenever the counter is read.
 *
 * Segments can run for hours, so the open segment is kept on the device: a reload or a flat
 * battery does not lose when it started.
 */

const STOP_STATES = ['breakdown', 'minor_stop', 'setup']

const TONE: Record<string, string> = {
  running: 'border-success bg-success text-white',
  minor_stop: 'border-warning bg-warning text-white',
  setup: 'border-warning bg-warning text-white',
  breakdown: 'border-danger bg-danger text-white',
  planned_stop: 'border-ink-secondary bg-ink-secondary text-surface',
  no_demand: 'border-ink-muted bg-ink-muted text-surface',
}

interface Open {
  valueId: string
  label: string
  semantic: string | null
  startedAt: number
  reasonId: string
  note: string
  equipmentId: string
  elementKey: string
}

const storageKey = (studyId: string) => `opexos.oee-open.${studyId}`

function loadOpen(studyId: string): Open | null {
  try {
    const raw = window.localStorage.getItem(storageKey(studyId))
    return raw ? (JSON.parse(raw) as Open) : null
  } catch {
    return null
  }
}

function saveOpen(studyId: string, open: Open | null) {
  try {
    if (open) window.localStorage.setItem(storageKey(studyId), JSON.stringify(open))
    else window.localStorage.removeItem(storageKey(studyId))
  } catch {
    // Private mode or full storage: the segment still works for this page view.
  }
}

export function EquipmentCapture({ study, elements }: { study: Study; elements: CaptureElement[] }) {
  const schemes = useClassifications()
  const add = useCaptureQueue((s) => s.add)
  const equipment = useApi<MasterRecord[]>(`/equipment`, { per_page: 100, 'filter[organization_id]': study.organization_id })
  const [open, setOpenState] = useState<Open | null>(() => loadOpen(study.id))
  const [elementKey, setElementKey] = useState(open?.elementKey ?? elements[0]?.key ?? '')
  const [equipmentId, setEquipmentId] = useState(open?.equipmentId ?? '')
  const [now, setNow] = useState(() => Date.now())
  const [good, setGood] = useState('')
  const [reject, setReject] = useState('')
  const [unit, setUnit] = useState('units')
  const [counted, setCounted] = useState<string | null>(null)

  const setOpen = (o: Open | null) => { setOpenState(o); saveOpen(study.id, o) }
  useEffect(() => {
    if (!open) return
    const t = window.setInterval(() => setNow(Date.now()), 500)
    return () => window.clearInterval(t)
  }, [open])

  const states = schemeValues(schemes.data, 'equipment_state')
  const reasons = schemeValues(schemes.data, 'delay_reason')
  const schemeOf = (code: string, valueId: string) => schemes.data?.find((s) => s.code === code && s.values.some((v) => v.id === valueId))?.id
  const element = elements.find((e) => e.key === elementKey) ?? elements[0]

  const close = (o: Open, endedAt: number) => {
    const el = elements.find((e) => e.key === o.elementKey) ?? element
    if (!el) return
    const classifications = [
      { scheme_id: schemeOf('equipment_state', o.valueId) ?? '', value_id: o.valueId },
      ...(o.reasonId ? [{ scheme_id: schemeOf('delay_reason', o.reasonId) ?? '', value_id: o.reasonId }] : []),
    ].filter((c) => c.scheme_id)
    add({
      client_uuid: newUuid(), study_id: study.id, recorded_at: new Date().toISOString(),
      label: `${o.label} — ${formatSeconds((endedAt - o.startedAt) / 1000)}`,
      payload: timedPayload({ element: el, startedAt: o.startedAt, endedAt, context: { equipment_id: o.equipmentId }, classifications, notes: o.note || undefined }),
    })
  }

  const tap = (v: { id: string; label: string; semantic: string | null }) => {
    const t = Date.now()
    if (open && open.valueId === v.id) return
    if (open) close(open, t)
    setOpen({ valueId: v.id, label: v.label, semantic: v.semantic, startedAt: t, reasonId: '', note: '', equipmentId, elementKey: element?.key ?? '' })
    setNow(t)
  }
  const end = () => {
    if (open) close(open, Date.now())
    setOpen(null)
  }

  const recordCount = () => {
    if (!element || good === '') return
    const p: Record<string, unknown> = {
      started_at: new Date().toISOString(), duration_ms: 0, submit: true, quantity: Number(good), unit: unit || 'units',
      ...(reject !== '' ? { reject_quantity: Number(reject) } : {}), ...(equipmentId ? { equipment_id: equipmentId } : {}),
    }
    if (element.process_node_id) p.process_node_id = element.process_node_id
    else p.study_element_id = element.study_element_id
    add({ client_uuid: newUuid(), study_id: study.id, recorded_at: new Date().toISOString(), label: `Count — ${good} good, ${reject || 0} rejected ${unit}`, payload: p })
    setCounted(`${good} good and ${reject || 0} rejected ${unit} recorded at ${new Date().toLocaleTimeString()}.`)
    setGood('')
    setReject('')
  }

  // Keyboard: 1–6 states, space ends the running state.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      const target = e.target as HTMLElement | null
      if (target?.closest('input,textarea,select')) return
      const otherControl = target?.closest('button,a,[role="button"]') && !target.closest('[data-capture-key]')
      if (e.key === ' ' && !otherControl) { e.preventDefault(); end() }
      const n = Number(e.key)
      const v = n >= 1 && n <= 9 ? states[n - 1] : undefined
      if (v) tap(v)
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  })

  if (!elements.length) return <EmptyState title="Nothing to capture" description="Scope the study on the operation the equipment performs (for example a stamping or compression run)." />
  if (!schemes.isLoading && !states.length) return <Note tone="warning">No equipment states are configured. Upgrade the workspace to the latest generic template (Settings › Templates).</Note>

  const isStop = open?.semantic ? STOP_STATES.includes(open.semantic) : false
  return (
    <>
      <div className="mb-4 grid gap-2 rounded-lg border border-line bg-surface p-3 sm:grid-cols-2 lg:grid-cols-3">
        <Select aria-label="Equipment" value={equipmentId} onChange={(e) => setEquipmentId(e.target.value)} className="h-11" disabled={!!open}>
          <option value="">Equipment…</option>
          {(equipment.data ?? []).map((q) => <option key={q.id} value={q.id}>{String(q.code)} · {String(q.name)}</option>)}
        </Select>
        {elements.length > 1 ? (
          <Select aria-label="Operation" value={elementKey} onChange={(e) => setElementKey(e.target.value)} className="h-11" disabled={!!open}>
            {elements.map((e) => <option key={e.key} value={e.key}>{e.code ? `${e.code} · ` : ''}{e.name}</option>)}
          </Select>
        ) : <p className="self-center px-1 text-sm text-ink-secondary">{element?.code ? `${element.code} · ` : ''}{element?.name}</p>}
      </div>

      <div className="grid gap-4 lg:grid-cols-[1fr_22rem]">
        <section aria-label="Equipment state">
          <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
            {states.map((v, i) => {
              const active = open?.valueId === v.id
              return (
                <button key={v.id} type="button" data-capture-key aria-pressed={active} onClick={() => tap(v)}
                  className={cn('touch-target flex min-h-24 flex-col items-start justify-center rounded-lg border-2 px-4 text-left transition-colors',
                    active ? TONE[v.semantic ?? ''] ?? 'border-primary bg-primary text-white' : 'border-line bg-surface text-ink hover:border-primary/60')}>
                  <span className={cn('text-xs', active ? 'opacity-85' : 'text-ink-muted')}>{i < 9 ? `${i + 1} · ` : ''}{active ? 'now' : 'tap when it starts'}</span>
                  <span className="text-lg font-semibold leading-snug">{v.label}</span>
                </button>
              )
            })}
          </div>
          {open && isStop && reasons.length ? (
            <fieldset className="mt-4 rounded-lg border border-line bg-surface p-3">
              <legend className="px-1 text-xs text-ink-muted">Why is it stopped? (applies to this {open.label.toLowerCase()})</legend>
              <div className="flex flex-wrap gap-1.5">
                {reasons.map((r) => (
                  <button key={r.id} type="button" aria-pressed={open.reasonId === r.id} onClick={() => setOpen({ ...open, reasonId: open.reasonId === r.id ? '' : r.id })}
                    className={cn('min-h-10 rounded-md border px-2.5 text-sm', open.reasonId === r.id ? 'border-primary bg-primary-soft text-primary-ink' : 'border-line text-ink-secondary')}>{r.label}</button>
                ))}
              </div>
            </fieldset>
          ) : null}
        </section>

        <aside className="flex flex-col gap-3">
          <div className="rounded-lg border border-line bg-surface p-4 text-center" aria-live="polite">
            <p className="text-xs text-ink-muted">{open ? `${open.label} since ${new Date(open.startedAt).toLocaleTimeString()}` : 'Tap the state the equipment is in'}</p>
            <p className="tabular my-2 text-5xl font-semibold tracking-tight text-ink">{formatClock(open ? now - open.startedAt : 0)}</p>
            <Button size="lg" variant="secondary" disabled={!open} onClick={end} className="touch-target" data-capture-key><Square /> End observation</Button>
            <p className="mt-2 text-2xs text-ink-muted">Tapping another state records this one. Keys: 1–{Math.min(9, states.length)} states, space ends. The running state survives a reload.</p>
          </div>
          {open ? <Input aria-label="Note for the running state" placeholder="Note (optional)" value={open.note} onChange={(e) => setOpen({ ...open, note: e.target.value })} className="h-11" /> : null}
          <form className="rounded-lg border border-line bg-surface p-3" onSubmit={(e) => { e.preventDefault(); recordCount() }}>
            <h2 className="mb-2 text-sm font-medium text-ink">Production count</h2>
            <div className="grid grid-cols-3 gap-2">
              <label className="text-xs text-ink-secondary">Good<Input type="number" min={0} step="1" value={good} onChange={(e) => setGood(e.target.value)} className="mt-1 h-11" /></label>
              <label className="text-xs text-ink-secondary">Rejected<Input type="number" min={0} step="1" value={reject} onChange={(e) => setReject(e.target.value)} className="mt-1 h-11" /></label>
              <label className="text-xs text-ink-secondary">Unit<Input value={unit} maxLength={30} onChange={(e) => setUnit(e.target.value)} className="mt-1 h-11" /></label>
            </div>
            <Button type="submit" className="mt-2 w-full touch-target" variant="secondary" disabled={good === ''}><ClipboardCheck /> Record count</Button>
            <p className="mt-1.5 text-2xs text-ink-muted">Enter the units made since the last count. Rejected = scrap and rework.</p>
            {counted ? <p className="mt-1 text-xs text-success" role="status">{counted}</p> : null}
          </form>
        </aside>
      </div>
    </>
  )
}
