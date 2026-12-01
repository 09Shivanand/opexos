import { useQuery } from '@tanstack/react-query'
import { AlertTriangle, CalendarClock, Paperclip, Send } from 'lucide-react'
import { useRef, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { api } from '@/lib/api'
import { errorMessage, useApi, useApiMutation } from '@/lib/hooks'
import type { Action, ActionComment, ActionStatus } from '@/lib/domain'
import { formatDateTime } from '@/lib/format'
import { ACTION_STATUS, ACTION_TRANSITIONS, formatMoney, PRIORITY_LABEL } from '@/lib/labels'
import { WsLink } from '@/lib/ws'
import { useSessionStore } from '@/stores/session'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Field } from '@/components/ui/field'
import { Input, Select, Textarea } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { DescriptionList, Note } from '@/components/ui/stat'
import { ErrorState, LoadingState } from '@/components/ui/states'
import { ActionStatusBadge } from '@/components/ui/status-badge'
import { toast } from '@/components/ui/toast'
import { cn } from '@/lib/utils'

const COLUMNS: ActionStatus[] = ['open', 'assigned', 'in_progress', 'blocked', 'completed', 'validated', 'closed']

export function ActionsBoardPage() {
  const [params, setParams] = useSearchParams()
  const [mine, setMine] = useState(false)
  const [overdue, setOverdue] = useState(false)
  const [priority, setPriority] = useState('')
  const openId = params.get('open')
  const list = useQuery({
    queryKey: ['/actions', 'board', mine, overdue, priority],
    queryFn: async () => {
      const all: Action[] = []
      for (let page = 1; page <= 5; page++) {
        const r = await api.get<Action[]>('/actions', { page, per_page: 100, mine: mine || undefined, overdue: overdue || undefined, 'filter[priority]': priority })
        all.push(...r.data)
        if (page >= Number((r.meta as { last_page?: number }).last_page ?? 1)) break
      }
      return all
    },
  })

  return (
    <>
      <PageHeader title="Actions" description="Every approved recommendation broken into owned, dated actions — from open to validated." />
      <div className="mb-4 flex flex-wrap items-center gap-3">
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={mine} onChange={(e) => setMine(e.target.checked)} className="size-4" /> Only mine</label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={overdue} onChange={(e) => setOverdue(e.target.checked)} className="size-4" /> Only overdue</label>
        <Select aria-label="Priority" value={priority} onChange={(e) => setPriority(e.target.value)} className="h-8 w-40 text-sm">
          <option value="">All priorities</option>
          {[1, 2, 3, 4].map((p) => <option key={p} value={p}>{PRIORITY_LABEL[p]}</option>)}
        </Select>
      </div>
      {list.isLoading ? <LoadingState /> : list.error ? <ErrorState error={list.error} onRetry={list.refetch} /> : (
        <div className="flex gap-3 overflow-x-auto pb-3" role="list" aria-label="Actions by status">
          {COLUMNS.map((status) => {
            const items = (list.data ?? []).filter((a) => a.status === status).sort((a, b) => a.priority - b.priority || (a.due_on ?? '9').localeCompare(b.due_on ?? '9'))
            return (
              <section key={status} role="listitem" aria-label={ACTION_STATUS[status].label} className="flex w-72 shrink-0 flex-col rounded-lg bg-surface-sunken p-2">
                <h2 className="mb-2 flex items-center justify-between px-1 text-sm font-medium text-ink">{ACTION_STATUS[status].label}<span className="tabular text-xs text-ink-muted">{items.length}</span></h2>
                <ul className="flex flex-col gap-2">
                  {items.map((a) => (
                    <li key={a.id}>
                      <button type="button" onClick={() => setParams({ open: a.id })} className={cn('w-full rounded-md border bg-surface p-2.5 text-left hover:border-line-strong', a.overdue ? 'border-danger/50' : 'border-line')}>
                        <p className="text-sm font-medium text-ink">{a.title}</p>
                        <p className="mt-0.5 line-clamp-1 text-xs text-ink-muted">{a.recommendation?.title}</p>
                        <div className="mt-2 flex flex-wrap items-center gap-1.5 text-xs text-ink-secondary">
                          <Badge tone={a.priority <= 1 ? 'danger' : a.priority === 2 ? 'warning' : 'neutral'}>{PRIORITY_LABEL[a.priority]}</Badge>
                          <span>{a.owner?.name ?? 'No owner'}</span>
                          {a.due_on ? <span className={cn('inline-flex items-center gap-1', a.overdue && 'font-medium text-danger')}><CalendarClock className="size-3" />{a.due_on}</span> : null}
                          {a.overdue ? <span className="sr-only">Overdue by {a.days_overdue} days</span> : null}
                        </div>
                        {a.status === 'blocked' && a.blocked_reason ? <p className="mt-1.5 flex gap-1 text-xs text-danger"><AlertTriangle className="size-3.5 shrink-0" />{a.blocked_reason}</p> : null}
                      </button>
                    </li>
                  ))}
                </ul>
              </section>
            )
          })}
        </div>
      )}
      {openId ? <ActionDrawer id={openId} onClose={() => setParams({})} /> : null}
    </>
  )
}

function ActionDrawer({ id, onClose }: { id: string; onClose: () => void }) {
  const action = useApi<Action>(`/actions/${id}`)
  const comments = useApi<ActionComment[]>(`/actions/${id}/comments`)
  const [note, setNote] = useState('')
  const [validation, setValidation] = useState('')
  const inv = ['/actions', '/findings', '/dashboards']
  const transition = useApiMutation<{ status: ActionStatus; note?: string }>('post', `/actions/${id}/transition`, { invalidate: inv, onSuccess: () => setNote('') })
  const verify = useApiMutation<{ validation_note: string }>('post', `/actions/${id}/verify`, { invalidate: inv })
  const close = useApiMutation('post', `/actions/${id}/close`, { invalidate: inv })
  const a = action.data
  const can = a?.can ?? {}

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent variant="drawer" title={a?.title ?? 'Action'} description={a?.recommendation?.title}>
        {!a ? <LoadingState rows={3} /> : (
          <div className="flex flex-col gap-5">
            <div className="flex flex-wrap items-center gap-2">
              <ActionStatusBadge status={a.status} />
              <Badge>{PRIORITY_LABEL[a.priority]}</Badge>
              {a.overdue ? <Badge tone="danger">Overdue {a.days_overdue} d</Badge> : null}
            </div>
            {a.description ? <p className="text-sm text-ink">{a.description}</p> : null}
            <DescriptionList items={[
              { term: 'Owner', detail: a.owner?.name },
              { term: 'Due', detail: a.due_on },
              { term: 'Completed', detail: a.completed_at ? formatDateTime(a.completed_at) : null },
              { term: 'Validated', detail: a.verified_at ? `${formatDateTime(a.verified_at)}${a.validation_note ? ` — ${a.validation_note}` : ''}` : null },
            ]} />
            {a.recommendation ? <WsLink to={`/findings/${a.recommendation.finding_id}`} className="text-sm text-primary hover:underline">Open the finding</WsLink> : null}
            {a.status === 'blocked' && a.blocked_reason ? <Note tone="warning">Blocked: {a.blocked_reason}</Note> : null}

            {can.transition && ACTION_TRANSITIONS[a.status].length ? (
              <section>
                <h3 className="mb-2 text-sm font-medium text-ink">Move to</h3>
                <Textarea rows={2} placeholder="Note (required when blocking)" value={note} onChange={(e) => setNote(e.target.value)} aria-label="Status note" />
                <div className="mt-2 flex flex-wrap gap-2">
                  {ACTION_TRANSITIONS[a.status].map((s) => (
                    <Button key={s} size="sm" variant={s === 'completed' ? 'primary' : 'secondary'} disabled={s === 'blocked' && note.trim().length < 3} loading={transition.isPending && transition.variables?.status === s}
                      onClick={() => transition.mutate({ status: s, note: note || undefined })}>{ACTION_STATUS[s].label}</Button>
                  ))}
                </div>
              </section>
            ) : null}
            {can.verify ? (
              <section>
                <h3 className="mb-2 text-sm font-medium text-ink">Validate on the floor</h3>
                <Textarea rows={2} placeholder="How was it checked?" value={validation} onChange={(e) => setValidation(e.target.value)} aria-label="Validation note" />
                <Button size="sm" className="mt-2" disabled={validation.trim().length < 3} loading={verify.isPending} onClick={() => verify.mutate({ validation_note: validation })}>Mark validated</Button>
              </section>
            ) : null}
            {can.close && a.status === 'validated' ? <Button size="sm" variant="secondary" loading={close.isPending} onClick={() => close.mutate(undefined)}>Close action</Button> : null}

            <Benefits action={a} />

            <section>
              <h3 className="mb-2 text-sm font-medium text-ink">Activity</h3>
              <ul className="flex flex-col gap-2">
                {(comments.data ?? []).map((c) => (
                  <li key={c.id} className="rounded-md bg-surface-sunken px-3 py-2 text-sm">
                    <p className="text-xs text-ink-muted">{c.user?.name ?? 'System'} · {formatDateTime(c.created_at)}{c.kind !== 'comment' ? ` · ${c.kind}` : ''}</p>
                    {c.body ? <p className="text-ink">{c.body}</p> : null}
                    {c.file ? <FileLink commentId={c.id} name={c.file.name} /> : null}
                  </li>
                ))}
                {!comments.data?.length ? <li className="text-sm text-ink-muted">No comments yet.</li> : null}
              </ul>
              {can.comment ? <CommentBox actionId={a.id} /> : null}
            </section>
          </div>
        )}
      </DialogContent>
    </Dialog>
  )
}

function FileLink({ commentId, name }: { commentId: string; name: string }) {
  const open = async () => {
    try {
      const { data } = await api.get<{ url: string }>(`/action-comments/${commentId}/file`)
      window.open(data.url, '_blank', 'noopener')
    } catch (e) {
      toast.error(errorMessage(e))
    }
  }
  return <button type="button" onClick={open} className="mt-1 inline-flex items-center gap-1 text-xs text-primary hover:underline"><Paperclip className="size-3" />{name}</button>
}

function CommentBox({ actionId }: { actionId: string }) {
  const [body, setBody] = useState('')
  const [file, setFile] = useState<File | null>(null)
  const [busy, setBusy] = useState(false)
  const input = useRef<HTMLInputElement>(null)
  const me = useSessionStore((s) => s.session?.user.name)
  const comments = useApi<ActionComment[]>(`/actions/${actionId}/comments`)
  const send = async () => {
    setBusy(true)
    try {
      const form = new FormData()
      form.append('body', body)
      if (file) form.append('file', file)
      await api.upload(`/actions/${actionId}/comments`, form)
      setBody('')
      setFile(null)
      if (input.current) input.current.value = ''
      await comments.refetch()
    } catch (e) {
      toast.error(errorMessage(e))
    } finally {
      setBusy(false)
    }
  }
  return (
    <div className="mt-3 flex flex-col gap-2">
      <Textarea rows={2} placeholder={`Comment as ${me ?? 'you'}`} value={body} onChange={(e) => setBody(e.target.value)} aria-label="Comment" />
      <div className="flex items-center gap-2">
        <input ref={input} type="file" onChange={(e) => setFile(e.target.files?.[0] ?? null)} className="text-xs" aria-label="Attach evidence" />
        <Button size="sm" className="ml-auto" disabled={!body.trim()} loading={busy} onClick={send}><Send /> Post</Button>
      </div>
    </div>
  )
}

function Benefits({ action }: { action: Action }) {
  const full = useApi<Action & { benefits?: NonNullable<Action['benefits']> }>(`/actions/${action.id}`)
  const benefits = full.data?.benefits ?? action.benefits ?? []
  const [adding, setAdding] = useState(false)
  const [f, setF] = useState({ description: '', baseline: '', target: '', unit: '', annual_value: '', currency: '' })
  const add = useApiMutation<Record<string, unknown>>('post', `/actions/${action.id}/benefits`, { invalidate: ['/actions'], onSuccess: () => setAdding(false) })
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((s) => ({ ...s, [k]: e.target.value }))
  const num = (v: string) => (v === '' ? null : Number(v))
  return (
    <section>
      <h3 className="mb-2 flex items-center justify-between text-sm font-medium text-ink">
        Benefits
        {action.can?.update ? <Button size="sm" variant="ghost" onClick={() => setAdding((x) => !x)}>{adding ? 'Cancel' : 'Add target'}</Button> : null}
      </h3>
      <ul className="flex flex-col gap-2">
        {benefits.map((b) => (
          <li key={b.id} className="rounded-md border border-line px-3 py-2 text-sm">
            <p className="text-ink">{b.description}</p>
            <p className="tabular text-xs text-ink-secondary">Baseline {b.baseline ?? '—'} → target {b.target ?? '—'}{b.realised !== null ? ` · realised ${b.realised}` : ''} {b.unit ?? ''} · {b.annual_value !== null ? `${formatMoney(b.annual_value, b.currency)} a year` : ''}</p>
            <Badge tone={b.verified ? 'success' : 'neutral'}>{b.verified ? 'Realised and verified' : 'Target — not yet verified'}</Badge>
          </li>
        ))}
        {!benefits.length && !adding ? <li className="text-sm text-ink-muted">No benefit recorded.</li> : null}
      </ul>
      {adding ? (
        <div className="mt-2 grid grid-cols-2 gap-2">
          <Field label="What improves" className="col-span-2"><Input value={f.description} onChange={set('description')} /></Field>
          <Field label="Baseline"><Input type="number" value={f.baseline} onChange={set('baseline')} /></Field>
          <Field label="Target"><Input type="number" value={f.target} onChange={set('target')} /></Field>
          <Field label="Unit"><Input value={f.unit} onChange={set('unit')} /></Field>
          <Field label="Annual value" optional><Input type="number" value={f.annual_value} onChange={set('annual_value')} /></Field>
          <Field label="Currency" optional><Input maxLength={3} value={f.currency} onChange={(e) => setF((s) => ({ ...s, currency: e.target.value.toUpperCase() }))} /></Field>
          <div className="col-span-2 flex justify-end">
            <Button size="sm" disabled={!f.description} loading={add.isPending} onClick={() => add.mutate({ description: f.description, baseline: num(f.baseline), target: num(f.target), unit: f.unit || null, annual_value: num(f.annual_value), currency: f.currency || null })}>Save</Button>
          </div>
        </div>
      ) : null}
    </section>
  )
}
