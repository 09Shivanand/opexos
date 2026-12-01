import { CloudUpload, Pause, RotateCcw, Square, Undo2, Wifi, WifiOff } from 'lucide-react'
import { useTerms } from '@/lib/terms'
import { useCallback, useEffect, useMemo, useState } from 'react'
import { useParams } from 'react-router-dom'
import { useApi, useApiMutation } from '@/lib/hooks'
import type { CaptureElement, MasterRecord, SamplingPlan, Study } from '@/lib/domain'
import { formatClock, formatSeconds } from '@/lib/labels'
import { WsLink } from '@/lib/ws'
import { schemeValues, useClassifications } from '@/components/pickers'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Input, Select } from '@/components/ui/input'
import { Note } from '@/components/ui/stat'
import { EmptyState, ErrorState, LoadingState } from '@/components/ui/states'
import { cn } from '@/lib/utils'
import { EquipmentCapture } from './EquipmentCapture'
import { newUuid, timedPayload, useCaptureQueue } from './queue'

type Ctx = { operator_id: string; shift_id: string; batch_id: string; location_id: string; distance_m: string; material: string }

function useMaster(path: string, organizationId: string | undefined) {
  return useApi<MasterRecord[]>(organizationId ? path : null, { per_page: 100, 'filter[organization_id]': organizationId, 'filter[active]': undefined })
}

function useOnline() {
  const [online, setOnline] = useState(typeof navigator === 'undefined' ? true : navigator.onLine)
  useEffect(() => {
    const on = () => setOnline(true)
    const off = () => setOnline(false)
    window.addEventListener('online', on)
    window.addEventListener('offline', off)
    return () => { window.removeEventListener('online', on); window.removeEventListener('offline', off) }
  }, [])
  return online
}

function useNow(active: boolean) {
  const [now, setNow] = useState(() => Date.now())
  useEffect(() => {
    if (!active) return
    const t = window.setInterval(() => setNow(Date.now()), 100)
    return () => window.clearInterval(t)
  }, [active])
  return now
}

export function CapturePage() {
  const { id = '' } = useParams()
  const study = useApi<Study>(`/studies/${id}`)
  const elements = useApi<CaptureElement[]>(`/studies/${id}/elements`)
  const online = useOnline()
  const { items, sync, syncing, lastError, synced } = useCaptureQueue()
  const pending = items.filter((i) => i.study_id === id)

  // Background sync: every few seconds while online and anything is waiting.
  useEffect(() => {
    if (!online || !pending.some((p) => p.state === 'pending')) return
    const t = window.setTimeout(() => void sync(id), 1500)
    return () => window.clearTimeout(t)
  }, [online, pending, sync, id])

  if (study.isLoading || elements.isLoading) return <LoadingState label="Preparing capture" />
  if (study.error || !study.data) return <ErrorState error={study.error} onRetry={study.refetch} />
  const s = study.data
  const open = ['planned', 'scheduled', 'in_progress'].includes(s.status)

  return (
    <div className="mx-auto max-w-6xl">
      <header className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <WsLink to={`/studies/${s.id}`} className="text-sm text-ink-muted hover:underline">← {s.code}</WsLink>
          <h1 className="text-xl font-semibold text-ink">{s.name}</h1>
        </div>
        <div className="flex items-center gap-2 text-sm">
          <Badge tone={online ? 'success' : 'warning'}>{online ? <Wifi className="size-3.5" /> : <WifiOff className="size-3.5" />}{online ? 'Online' : 'Offline — saving on this device'}</Badge>
          <Badge tone={pending.length ? 'warning' : 'neutral'}>{pending.length} waiting to upload</Badge>
          <Badge tone="success">{synced[id] ?? 0} uploaded this session</Badge>
          <Button size="sm" variant="secondary" loading={syncing} disabled={!pending.length || !online} onClick={() => void sync(id)}><CloudUpload /> Upload now</Button>
        </div>
      </header>
      {lastError && pending.length ? <Note tone="warning" className="mb-3">Upload paused: {lastError} Observations stay on this device and upload automatically.</Note> : null}
      {!open ? <Note tone="warning" className="mb-3">This study is not open for capture (status: {s.status.replace(/_/g, ' ')}). Ask the study lead to start data collection.</Note> : null}
      {s.method === 'work_sampling' ? <SamplingCapture study={s} elements={elements.data ?? []} />
        : s.method === 'oee' ? <EquipmentCapture study={s} elements={elements.data ?? []} />
          : <TimedCapture study={s} elements={elements.data ?? []} />}
      <QueueList studyId={id} />
    </div>
  )
}

// ---- Context bar -----------------------------------------------------------------------------

function ContextBar({ study, ctx, setCtx, showRating, rating, setRating }: { study: Study; ctx: Ctx; setCtx: (c: Ctx) => void; showRating: boolean; rating: number; setRating: (r: number) => void }) {
  const org = study.organization_id
  const operators = useMaster('/operators', org)
  const shifts = useMaster('/shifts', org)
  const batches = useMaster('/batches', org)
  const locations = useMaster('/locations', org)
  const set = (k: keyof Ctx) => (e: { target: { value: string } }) => setCtx({ ...ctx, [k]: e.target.value })
  const t = useTerms()
  return (
    <div className="mb-4 grid gap-2 rounded-lg border border-line bg-surface p-3 sm:grid-cols-3 lg:grid-cols-6">
      <Select aria-label={t('operator')} value={ctx.operator_id} onChange={set('operator_id')} className="h-11">
        <option value="">{t('operator')}…</option>
        {(operators.data ?? []).map((o) => <option key={o.id} value={o.id}>{String(o.code)}{o.display_name ? ` · ${String(o.display_name)}` : ''}</option>)}
      </Select>
      <Select aria-label={t('shift')} value={ctx.shift_id} onChange={set('shift_id')} className="h-11">
        <option value="">{t('shift')} (automatic)</option>
        {(shifts.data ?? []).map((o) => <option key={o.id} value={o.id}>{String(o.name)}</option>)}
      </Select>
      <Select aria-label={t('batch')} value={ctx.batch_id} onChange={set('batch_id')} className="h-11">
        <option value="">{t('batch')}…</option>
        {(batches.data ?? []).map((o) => <option key={o.id} value={o.id}>{String(o.batch_no)}</option>)}
      </Select>
      <Select aria-label="Location" value={ctx.location_id} onChange={set('location_id')} className="h-11">
        <option value="">Location…</option>
        {(locations.data ?? []).map((o) => <option key={o.id} value={o.id}>{String(o.code)} · {String(o.name)}</option>)}
      </Select>
      {study.method !== 'work_sampling' && study.method !== 'process' ? (
        <Input aria-label="Distance walked (m)" placeholder="Distance (m)" type="number" min={0} step="0.5" value={ctx.distance_m} onChange={set('distance_m')} className="h-11" />
      ) : <div />}
      {showRating ? (
        <div className="flex items-center gap-1" role="group" aria-label="Performance rating">
          <Button variant="secondary" className="h-11 w-11" onClick={() => setRating(Math.max(50, rating - 5))} aria-label="Lower rating">−</Button>
          <span className="tabular w-16 text-center text-lg font-semibold" aria-live="polite">{rating}%</span>
          <Button variant="secondary" className="h-11 w-11" onClick={() => setRating(Math.min(150, rating + 5))} aria-label="Higher rating">+</Button>
        </div>
      ) : null}
    </div>
  )
}

// ---- Timed capture (time, motion, time & motion, process) ---------------------------------------

interface Running {
  element: CaptureElement
  startedAt: number
}

function TimedCapture({ study, elements }: { study: Study; elements: CaptureElement[] }) {
  const isProcess = study.method === 'process'
  const showRating = study.settings.rating_method === 'per_observation'
  const add = useCaptureQueue((s) => s.add)
  const schemes = useClassifications()
  const [ctx, setCtx] = useState<Ctx>({ operator_id: '', shift_id: '', batch_id: '', location_id: '', distance_m: '', material: '' })
  const [rating, setRating] = useState(100)
  const [running, setRunning] = useState<Running | null>(null)
  const [tags, setTags] = useState<Record<string, string>>({})
  const [note, setNote] = useState('')
  const [caseNo, setCaseNo] = useState(1)
  const [caseRef, setCaseRef] = useState('')
  const [showAll, setShowAll] = useState(false)
  const now = useNow(!!running)

  // Most detailed level first: hide parents when their children are capturable too.
  const visible = useMemo(() => {
    if (isProcess || showAll) return elements
    const levels = [...new Set(elements.map((e) => e.level))]
    const deepest = levels.at(-1)
    const leaves = elements.filter((e) => e.level === deepest || e.study_element_id)
    return leaves.length ? leaves : elements
  }, [elements, isProcess, showAll])

  const motion = schemeValues(schemes.data, 'motion').slice(0, 10)
  const delays = schemeValues(schemes.data, 'delay_reason').slice(0, 8)
  const schemeId = (code: string, valueId: string) => schemes.data?.find((s) => s.code === code && s.values.some((v) => v.id === valueId))?.id
  const currentCase = caseRef || `C-${String(caseNo).padStart(3, '0')}`

  const record = useCallback((r: Running, endedAt: number) => {
    const classifications = Object.entries(tags).flatMap(([code, valueId]) => {
      const sid = schemeId(code, valueId)
      return sid && valueId ? [{ scheme_id: sid, value_id: valueId }] : []
    })
    const context: Record<string, unknown> = { ...ctx, distance_m: ctx.distance_m ? Number(ctx.distance_m) : undefined }
    if (isProcess) context.case_ref = currentCase
    const uuid = newUuid()
    add({
      client_uuid: uuid,
      study_id: study.id,
      label: `${isProcess ? `${currentCase} · ` : ''}${r.element.code ? `${r.element.code} ` : ''}${r.element.name} — ${formatSeconds((endedAt - r.startedAt) / 1000)}`,
      recorded_at: new Date().toISOString(),
      payload: timedPayload({ element: r.element, startedAt: r.startedAt, endedAt, context, classifications, rating: showRating ? rating : null, notes: note || undefined }),
    })
    setTags({})
    setNote('')
    setCtx((c) => ({ ...c, distance_m: '' }))
  // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [tags, ctx, isProcess, currentCase, add, study.id, showRating, rating, note, schemes.data])

  const tap = (el: CaptureElement) => {
    const t = Date.now()
    if (running) record(running, t)
    setRunning({ element: el, startedAt: t })
  }
  const stop = () => {
    if (running) record(running, Date.now())
    setRunning(null)
  }
  const discard = () => setRunning(null)
  const nextCase = () => {
    stop()
    setCaseRef('')
    setCaseNo((n) => n + 1)
  }

  // Keyboard: 1–9 tap elements, space stops, Esc discards.
  useEffect(() => {
    const onKey = (e: KeyboardEvent) => {
      const target = e.target as HTMLElement | null
      if (target?.closest('input,textarea,select')) return
      // Space on any other control (tags, rating, next case …) keeps its normal meaning.
      const otherControl = target?.closest('button,a,[role="button"],[role="radio"],[role="checkbox"]') && !target.closest('[data-capture-key]')
      if (e.key === ' ' && !otherControl) { e.preventDefault(); stop() }
      if (e.key === 'Escape') discard()
      const n = Number(e.key)
      const el = n >= 1 && n <= 9 ? visible[n - 1] : undefined
      if (el) tap(el)
    }
    window.addEventListener('keydown', onKey)
    return () => window.removeEventListener('keydown', onKey)
  })

  if (!elements.length) {
    return <EmptyState title={isProcess ? 'No published process map' : 'Nothing to capture'} description={isProcess ? 'Draw and publish the process map first; its steps become the capture buttons.' : 'The study scope has no capturable elements. Check the process library.'} action={isProcess ? <WsLink to={`/studies/${study.id}/map`} className="text-primary hover:underline">Open the process map</WsLink> : undefined} />
  }

  const lanes = isProcess ? [...new Set(visible.map((e) => e.lane ?? 'Steps'))] : ['']
  return (
    <>
      <ContextBar study={study} ctx={ctx} setCtx={setCtx} showRating={showRating} rating={rating} setRating={setRating} />
      <div className="grid gap-4 lg:grid-cols-[1fr_20rem]">
        <section aria-label="Elements">
          {isProcess ? (
            <div className="mb-3 flex flex-wrap items-center gap-2">
              <span className="text-sm text-ink-secondary">Case</span>
              <Input aria-label="Case reference" value={caseRef} placeholder={currentCase} onChange={(e) => setCaseRef(e.target.value)} className="h-11 w-40" />
              <Button variant="secondary" className="h-11" onClick={nextCase}>Next case</Button>
            </div>
          ) : null}
          {lanes.map((lane) => (
            <div key={lane} className="mb-3">
              {lane ? <h3 className="mb-1.5 text-xs font-semibold uppercase tracking-wide text-ink-muted">{lane}</h3> : null}
              <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                {visible.filter((e) => !isProcess || (e.lane ?? 'Steps') === lane).map((e) => {
                  const active = running?.element.key === e.key
                  const i = visible.indexOf(e)
                  return (
                    <button key={e.key} type="button" data-capture-key onClick={() => tap(e)} aria-pressed={active}
                      className={cn('touch-target flex flex-col items-start justify-center rounded-lg border-2 px-3 py-2 text-left transition-colors',
                        active ? 'border-primary bg-primary text-white' : 'border-line bg-surface hover:border-primary/60',
                        e.step_type === 'wait' && !active && 'border-dashed')}>
                      <span className={cn('text-xs', active ? 'text-white/80' : 'text-ink-muted')}>{i < 9 ? `${i + 1} · ` : ''}{e.code ?? e.level}{e.step_type && e.step_type !== 'activity' ? ` · ${e.step_type}` : ''}</span>
                      <span className="font-medium leading-snug">{e.name}</span>
                    </button>
                  )
                })}
              </div>
            </div>
          ))}
          {!isProcess && elements.length !== visible.length ? <button type="button" className="text-sm text-primary hover:underline" onClick={() => setShowAll((x) => !x)}>{showAll ? 'Show elements only' : 'Show operations too'}</button> : null}
        </section>

        <aside className="flex flex-col gap-3">
          <div className="rounded-lg border border-line bg-surface p-4 text-center" aria-live="polite">
            <p className="text-xs text-ink-muted">{running ? `Timing ${running.element.code ?? ''} ${running.element.name}` : 'Tap an element to start timing'}</p>
            <p className="tabular my-2 text-5xl font-semibold tracking-tight text-ink">{formatClock(running ? now - running.startedAt : 0)}</p>
            <div className="flex justify-center gap-2">
              <Button size="lg" variant="secondary" disabled={!running} onClick={stop} className="touch-target" data-capture-key><Square /> Stop</Button>
              <Button size="lg" variant="ghost" disabled={!running} onClick={discard} className="touch-target" title="Discard the running element"><RotateCcw /> Discard</Button>
            </div>
            <p className="mt-2 text-2xs text-ink-muted">Tapping the next element records this one. Keys: 1–9 elements, space stops, Esc discards.</p>
          </div>
          {motion.length ? (
            <TagGroup label="Motion" values={motion} value={tags.motion} onChange={(v) => setTags((t) => ({ ...t, motion: v }))} />
          ) : null}
          {delays.length ? (
            <TagGroup label="Delay reason" values={delays} value={tags.delay_reason} onChange={(v) => setTags((t) => ({ ...t, delay_reason: v }))} />
          ) : null}
          <Input aria-label="Note for the running element" placeholder="Note (optional)" value={note} onChange={(e) => setNote(e.target.value)} className="h-11" />
        </aside>
      </div>
    </>
  )
}

function TagGroup({ label, values, value, onChange }: { label: string; values: { id: string; label: string }[]; value?: string; onChange: (v: string) => void }) {
  return (
    <fieldset className="rounded-lg border border-line bg-surface p-3">
      <legend className="px-1 text-xs text-ink-muted">{label} (applies to the running element)</legend>
      <div className="flex flex-wrap gap-1.5">
        {values.map((v) => (
          <button key={v.id} type="button" aria-pressed={value === v.id} onClick={() => onChange(value === v.id ? '' : v.id)}
            className={cn('min-h-10 rounded-md border px-2.5 text-sm', value === v.id ? 'border-primary bg-primary-soft text-primary-ink' : 'border-line text-ink-secondary')}>{v.label}</button>
        ))}
      </div>
    </fieldset>
  )
}

// ---- Work sampling ---------------------------------------------------------------------------

function SamplingCapture({ study, elements }: { study: Study; elements: CaptureElement[] }) {
  const plan = useApi<SamplingPlan | null>(`/studies/${study.id}/sampling-plan`, undefined, { refetchInterval: 30000 })
  const schemes = useClassifications()
  const add = useCaptureQueue((s) => s.add)
  const queued = useCaptureQueue((s) => s.items)
  const [ctx, setCtx] = useState<Ctx>({ operator_id: '', shift_id: '', batch_id: '', location_id: '', distance_m: '', material: '' })
  const [hours, setHours] = useState('8')
  const create = useApiMutation<Record<string, unknown>>('post', `/studies/${study.id}/sampling-plan`, { invalidate: [`/studies/${study.id}`] })
  const now = useNow(true)
  const categories = schemeValues(schemes.data, 'sampling_category')
  const schemeId = schemes.data?.find((s) => s.code === 'sampling_category' && s.active)?.id
  const element = elements[0]
  const used = new Set(queued.map((q) => q.payload.sampling_slot_id as string))
  const due = (plan.data?.slots ?? []).filter((s) => s.status === 'due' && !used.has(s.id))
  const current = due.find((s) => new Date(s.planned_at).getTime() <= now + 60_000) ?? null
  const next = due.find((s) => new Date(s.planned_at).getTime() > now + 60_000) ?? null

  if (plan.isLoading) return <LoadingState rows={2} />
  if (!plan.data) {
    return (
      <div className="rounded-lg border border-line bg-surface p-6">
        <h2 className="text-lg font-semibold text-ink">Plan the snapshots</h2>
        <p className="mt-1 text-sm text-ink-secondary">Snapshot times are spread over the window ({study.settings.randomised === false ? 'fixed interval' : 'random times'}, about every {formatSeconds(Number(study.settings.sampling_interval_seconds ?? 300))}) so routines do not bias the result.</p>
        <div className="mt-4 flex items-end gap-2">
          <label className="text-sm">Window from now (hours)<Input type="number" min={1} max={24} value={hours} onChange={(e) => setHours(e.target.value)} className="mt-1 h-11 w-28" /></label>
          <Button size="lg" loading={create.isPending} onClick={() => create.mutate({ window_start: new Date().toISOString(), window_end: new Date(Date.now() + Number(hours) * 3600_000).toISOString() })}>Create schedule</Button>
        </div>
      </div>
    )
  }

  const snap = (valueId: string, label: string) => {
    if (!current || !element || !schemeId) return
    add({
      client_uuid: newUuid(), study_id: study.id, label: `${new Date(current.planned_at).toLocaleTimeString()} — ${label}`, recorded_at: new Date().toISOString(),
      payload: {
        process_node_id: element.process_node_id ?? undefined, study_element_id: element.process_node_id ? undefined : element.study_element_id, sampling_slot_id: current.id,
        started_at: new Date().toISOString(), duration_ms: 0, submit: true, classifications: [{ scheme_id: schemeId, value_id: valueId }],
        ...Object.fromEntries(Object.entries(ctx).filter(([, v]) => v)),
      },
    })
  }

  return (
    <>
      <ContextBar study={study} ctx={ctx} setCtx={setCtx} showRating={false} rating={100} setRating={() => undefined} />
      <div className="mb-4 rounded-lg border border-line bg-surface p-4 text-center" aria-live="polite">
        {current ? (
          <>
            <p className="text-sm text-ink-secondary">Snapshot due now ({new Date(current.planned_at).toLocaleTimeString()})</p>
            <p className="text-lg font-semibold text-ink">Look at the operator and tap what they are doing at this moment</p>
          </>
        ) : next ? (
          <>
            <p className="text-sm text-ink-secondary">Next snapshot</p>
            <p className="tabular text-4xl font-semibold text-ink">{formatClock(new Date(next.planned_at).getTime() - now)}</p>
          </>
        ) : <p className="text-ink-secondary">All snapshots of this schedule are done.</p>}
        <p className="mt-1 text-xs text-ink-muted">{plan.data.counts.captured} captured · {plan.data.counts.missed} missed · {plan.data.counts.due} due</p>
      </div>
      <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
        {categories.map((c) => (
          <button key={c.id} type="button" disabled={!current} onClick={() => snap(c.id, c.label)}
            className="touch-target min-h-20 rounded-lg border-2 border-line bg-surface px-3 text-lg font-medium text-ink hover:border-primary disabled:opacity-40">{c.label}</button>
        ))}
      </div>
      {!categories.length ? <Note tone="warning">No sampling categories are configured. Add them under Industry templates or classifications.</Note> : null}
    </>
  )
}

// ---- Queue -----------------------------------------------------------------------------------

function QueueList({ studyId }: { studyId: string }) {
  const { items, remove, retry } = useCaptureQueue()
  const mine = items.filter((i) => i.study_id === studyId).slice(-12).reverse()
  if (!mine.length) return null
  return (
    <section className="mt-6" aria-label="Waiting to upload">
      <h2 className="mb-2 text-sm font-medium text-ink">On this device</h2>
      <ul className="divide-y divide-line rounded-lg border border-line bg-surface">
        {mine.map((i) => (
          <li key={i.client_uuid} className="flex items-center justify-between gap-2 px-3 py-2 text-sm">
            <span className="text-ink">{i.label}</span>
            <span className="flex items-center gap-2">
              {i.state === 'error' ? <><span className="text-xs text-danger">{i.error}</span><Button size="sm" variant="ghost" onClick={() => retry(i.client_uuid)}><Pause /> Retry</Button></> : <Badge tone="warning">Waiting</Badge>}
              <Button size="sm" variant="ghost" onClick={() => remove(i.client_uuid)} aria-label="Remove from device"><Undo2 /></Button>
            </span>
          </li>
        ))}
      </ul>
    </section>
  )
}
