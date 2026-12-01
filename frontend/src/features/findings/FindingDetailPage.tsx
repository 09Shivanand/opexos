import { Check, Pencil, Plus, Send, Sparkles, X } from 'lucide-react'
import { useState } from 'react'
import { useParams } from 'react-router-dom'
import { useApi, useApiMutation } from '@/lib/hooks'
import type { Action, Finding, Opportunity, Recommendation, Study } from '@/lib/domain'
import { formatDateTime } from '@/lib/format'
import { formatMoney, PRIORITY_LABEL, ROOT_CAUSE_STATUS, severityTone } from '@/lib/labels'
import { WsLink } from '@/lib/ws'
import { usePermission } from '@/hooks/usePermission'
import { ClassificationSelect, UserSelect } from '@/components/pickers'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Field } from '@/components/ui/field'
import { Input, Select, Textarea } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { DescriptionList, Note } from '@/components/ui/stat'
import { ErrorState, LoadingState } from '@/components/ui/states'
import { ActionStatusBadge, AiBadge, FindingStatusBadge, RecommendationStatusBadge } from '@/components/ui/status-badge'
import { FindingDialog, useMetricOptions } from './FindingDialog'

export function FindingDetailPage() {
  const { id = '' } = useParams()
  const finding = useApi<Finding>(`/findings/${id}`)
  const study = useApi<Study>(finding.data ? `/studies/${finding.data.study_id}` : null)
  const [edit, setEdit] = useState(false)
  const [reject, setReject] = useState(false)
  const inv = ['/findings', '/recommendations', '/actions', '/dashboards']
  const submit = useApiMutation('post', `/findings/${id}/submit`, { invalidate: inv })
  const review = useApiMutation<{ decision: 'approve' | 'reject'; note?: string }>('post', `/findings/${id}/review`, { invalidate: inv, onSuccess: () => setReject(false) })
  const close = useApiMutation('post', `/findings/${id}/close`, { invalidate: inv })

  if (finding.isLoading) return <LoadingState />
  if (finding.error || !finding.data) return <ErrorState error={finding.error} onRetry={finding.refetch} />
  const f = finding.data
  const can = f.can ?? {}

  return (
    <>
      <PageHeader
        crumbs={[{ label: 'Findings', to: '/findings' }, { label: f.study?.code ?? 'Study', to: `/studies/${f.study_id}?tab=findings` }]}
        title={f.title}
        description={<span className="flex flex-wrap items-center gap-2"><FindingStatusBadge status={f.status} />{f.origin === 'ai' ? <AiBadge reviewed={f.status === 'approved'} /> : null}{f.severity ? <Badge tone={severityTone(f.severity.semantic)}>{f.severity.label}</Badge> : null}{f.category ? <Badge>{f.category.label}</Badge> : null}</span>}
        actions={
          <>
            {can.update && study.data ? <Button variant="secondary" onClick={() => setEdit(true)}><Pencil /> Edit</Button> : null}
            {can.submit ? <Button loading={submit.isPending} onClick={() => submit.mutate(undefined)}><Send /> Submit for review</Button> : null}
            {can.review ? (
              <>
                <Button variant="secondary" onClick={() => setReject(true)}><X /> Reject</Button>
                <Button loading={review.isPending} onClick={() => review.mutate({ decision: 'approve' })}><Check /> Approve</Button>
              </>
            ) : null}
            {can.close && f.status === 'approved' ? <Button variant="ghost" onClick={() => close.mutate(undefined)}>Close finding</Button> : null}
          </>
        }
      />
      {f.origin === 'ai' && f.status !== 'approved' ? <Note tone="intel" className="mb-5">Drafted by AI from the study figures. Check the wording and evidence; the reviewer approves it like any other finding.</Note> : null}
      {f.status === 'rejected' && f.review_note ? <Note tone="warning" className="mb-5">Returned by the reviewer: {f.review_note}</Note> : null}

      <div className="grid gap-5 lg:grid-cols-3">
        <div className="flex flex-col gap-5 lg:col-span-2">
          <Card>
            <CardHeader title="Finding" />
            <div className="flex flex-col gap-4 p-4">
              <p className="whitespace-pre-line text-ink">{f.description}</p>
              <DescriptionList items={[
                { term: 'Root cause', detail: `${ROOT_CAUSE_STATUS[f.root_cause_status]}${f.root_cause ? ` — ${f.root_cause}` : ''}` },
                { term: 'Confidence', detail: f.confidence ? f.confidence.charAt(0).toUpperCase() + f.confidence.slice(1) : '—' },
                { term: 'Written by', detail: f.author?.name },
                { term: 'Reviewed', detail: f.reviewed_by ? `${f.reviewed_by.name}, ${formatDateTime(f.reviewed_at)}` : 'Not yet' },
              ]} />
            </div>
          </Card>
          <Evidence finding={f} study={study.data} />
          <Recommendations finding={f} />
        </div>
        <Opportunities finding={f} />
      </div>

      {edit && study.data ? <FindingDialog study={study.data} finding={f} onClose={() => setEdit(false)} /> : null}
      {reject ? <RejectDialog onClose={() => setReject(false)} busy={review.isPending} onReject={(note) => review.mutate({ decision: 'reject', note })} /> : null}
    </>
  )
}

function RejectDialog({ onClose, onReject, busy }: { onClose: () => void; onReject: (note: string) => void; busy: boolean }) {
  const [note, setNote] = useState('')
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title="Return to the author" description="Say what needs to change. The author sees your note.">
        <Textarea rows={3} value={note} onChange={(e) => setNote(e.target.value)} aria-label="Note" />
        <div className="mt-4 flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button variant="danger" loading={busy} disabled={note.trim().length < 3} onClick={() => onReject(note)}>Reject</Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}

function Evidence({ finding, study }: { finding: Finding; study: Study | undefined }) {
  const editable = !!finding.can?.update
  return (
    <Card>
      <CardHeader title="Evidence" description="Figures are frozen when added: the approved finding always shows what the reviewer saw." />
      <ul className="divide-y divide-line">
        {(finding.evidence ?? []).map((e) => {
          const snap = (e.snapshot ?? {}) as Record<string, unknown>
          return (
            <li key={e.id} className="flex flex-wrap items-baseline justify-between gap-2 px-4 py-2.5 text-sm">
              <span className="text-ink">{e.type === 'metric' ? String(snap.context ?? e.metric_key) : e.type === 'observation' ? `Observation ${String(snap.element ?? '')}` : e.note}</span>
              <span className="tabular text-ink-secondary">
                {e.type === 'metric' ? `${formatEvidenceValue(e.metric_key, snap.value)} · ${e.metric_key}` : e.type === 'observation' ? `${snap.duration_s ?? ''} s` : ''}
              </span>
              {e.note && e.type !== 'note' ? <p className="w-full text-xs text-ink-muted">{e.note}</p> : null}
            </li>
          )
        })}
        {!finding.evidence?.length ? <li className="px-4 py-3 text-sm text-ink-muted">No evidence yet. A finding needs at least one piece before it can be submitted.</li> : null}
      </ul>
      {editable && study ? <AddEvidence finding={finding} study={study} /> : null}
    </Card>
  )
}

function formatEvidenceValue(key: string | null, v: unknown): string {
  if (typeof v !== 'number') return String(v ?? '—')
  if (key?.endsWith('_s') || key?.endsWith('.mean')) return `${v.toFixed(1)} s`
  if (key?.match(/share|\.p$|cv|efficiency/)) return `${(v * 100).toFixed(1)} %`
  return String(v)
}

function AddEvidence({ finding, study }: { finding: Finding; study: Study }) {
  const options = useMetricOptions(study)
  const [metric, setMetric] = useState('')
  const [note, setNote] = useState('')
  const add = useApiMutation<Record<string, unknown>>('post', `/findings/${finding.id}/evidence`, { invalidate: ['/findings'], onSuccess: () => { setMetric(''); setNote('') } })
  return (
    <div className="flex flex-wrap items-end gap-2 border-t border-line p-4">
      <Field label="Add a figure" className="min-w-72 flex-1">
        <Select value={metric} onChange={(e) => setMetric(e.target.value)}>
          <option value="">Choose a metric from the analysis</option>
          {options.map((o) => <option key={o.key} value={o.key}>{o.label}</option>)}
        </Select>
      </Field>
      <Field label="Note" optional className="min-w-48 flex-1"><Input value={note} onChange={(e) => setNote(e.target.value)} /></Field>
      <Button disabled={!metric} loading={add.isPending} onClick={() => add.mutate({ type: 'metric', metric_key: metric, note: note || null })}><Plus /> Add</Button>
    </div>
  )
}

// ---- Opportunities -------------------------------------------------------------------------

const METHOD_INPUTS: Record<Opportunity['method'], { key: string; label: string }[]> = {
  labour: [{ key: 'time_saved_s', label: 'Time saved per occurrence (s)' }, { key: 'occurrences_per_year', label: 'Occurrences per year' }, { key: 'labour_cost_per_hour', label: 'Labour cost per hour' }],
  capacity: [{ key: 'extra_units_per_year', label: 'Extra units per year' }, { key: 'margin_per_unit', label: 'Contribution margin per unit' }],
  time: [{ key: 'time_saved_s', label: 'Time saved per occurrence (s)' }, { key: 'occurrences_per_year', label: 'Occurrences per year' }],
  custom: [{ key: 'value', label: 'Estimated value' }],
}
const METHOD_LABEL = { labour: 'Labour cost', capacity: 'Extra capacity', time: 'Hours released', custom: 'Custom estimate' }

function Opportunities({ finding }: { finding: Finding }) {
  const canEdit = usePermission('findings.manage')
  const [open, setOpen] = useState(false)
  const items = (finding.opportunities ?? []).filter((o) => o.status !== 'withdrawn')
  return (
    <Card className="self-start">
      <CardHeader title="Opportunity" description="Estimated opportunity — not a realised saving. Realised benefits are recorded on actions once verified." actions={canEdit ? <Button size="sm" variant="secondary" onClick={() => setOpen(true)}><Plus /> Estimate</Button> : null} />
      <ul className="divide-y divide-line">
        {items.map((o) => (
          <li key={o.id} className="px-4 py-3">
            <div className="flex items-baseline justify-between gap-2">
              <span className="text-sm font-medium text-ink">{o.title}</span>
              <span className="tabular text-lg font-semibold text-ink">{o.currency ? formatMoney(o.estimated_value, o.currency) : `${o.estimated_value ?? '—'} ${o.value_unit ?? ''}`}</span>
            </div>
            <p className="text-xs text-ink-muted">{METHOD_LABEL[o.method]}{o.currency ? ' per year' : ''} · {o.basis}</p>
          </li>
        ))}
        {!items.length ? <li className="px-4 py-3 text-sm text-ink-muted">No estimate yet.</li> : null}
      </ul>
      {open ? <OpportunityDialog finding={finding} onClose={() => setOpen(false)} /> : null}
    </Card>
  )
}

function OpportunityDialog({ finding, onClose }: { finding: Finding; onClose: () => void }) {
  const [method, setMethod] = useState<Opportunity['method']>('labour')
  const [title, setTitle] = useState('')
  const [currency, setCurrency] = useState('')
  const [basis, setBasis] = useState('')
  const [inputs, setInputs] = useState<Record<string, string>>({})
  const save = useApiMutation<Record<string, unknown>>('post', `/findings/${finding.id}/opportunities`, { invalidate: ['/findings'], onSuccess: onClose })
  const numbers: Record<string, number> = Object.fromEntries(METHOD_INPUTS[method].map((i) => [i.key, Number(inputs[i.key] ?? 0)]))
  const n = (k: string) => numbers[k] ?? 0
  const preview =
    method === 'labour' ? (n('time_saved_s') * n('occurrences_per_year') * n('labour_cost_per_hour')) / 3600
      : method === 'capacity' ? n('extra_units_per_year') * n('margin_per_unit')
        : method === 'time' ? (n('time_saved_s') * n('occurrences_per_year')) / 3600 : n('value')
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title="Estimate the opportunity" description="The server recalculates the value from these inputs and stores the formula with it." size="lg">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Title" className="sm:col-span-2"><Input value={title} onChange={(e) => setTitle(e.target.value)} /></Field>
          <Field label="Method">
            <Select value={method} onChange={(e) => setMethod(e.target.value as Opportunity['method'])}>
              {Object.entries(METHOD_LABEL).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
            </Select>
          </Field>
          {method !== 'time' ? <Field label="Currency" optional hint="ISO code, e.g. USD, EUR, INR"><Input value={currency} maxLength={3} onChange={(e) => setCurrency(e.target.value.toUpperCase())} /></Field> : <div />}
          {METHOD_INPUTS[method].map((i) => (
            <Field key={i.key} label={i.label}><Input type="number" min={0} step="any" value={inputs[i.key] ?? ''} onChange={(e) => setInputs((s) => ({ ...s, [i.key]: e.target.value }))} /></Field>
          ))}
          {method === 'custom' ? <Field label="How was it estimated?" className="sm:col-span-2"><Textarea rows={2} value={basis} onChange={(e) => setBasis(e.target.value)} /></Field> : null}
        </div>
        <Note className="mt-4">Preview: <strong className="tabular">{Number.isFinite(preview) ? (method === 'time' ? `${preview.toFixed(1)} hours/year` : currency ? formatMoney(preview, currency) : preview.toFixed(2)) : '—'}</strong></Note>
        <div className="mt-4 flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button disabled={!title} loading={save.isPending} onClick={() => save.mutate({ title, method, inputs: numbers, currency: currency || null, basis: basis || null })}>Save estimate</Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}

// ---- Recommendations and actions ------------------------------------------------------------

function Recommendations({ finding }: { finding: Finding }) {
  const [adding, setAdding] = useState(false)
  const canAi = usePermission('ai.use')
  const suggest = useApiMutation('post', `/findings/${finding.id}/ai/recommendations`, { invalidate: ['/findings'] })
  const recs = finding.recommendations ?? []
  return (
    <Card>
      <CardHeader
        title="Recommendations"
        description="Approved recommendations become actions with owners and due dates."
        actions={finding.can?.recommend ? (
          <div className="flex gap-2">
            {canAi && finding.status === 'approved' ? <Button size="sm" variant="secondary" loading={suggest.isPending} onClick={() => suggest.mutate(undefined)}><Sparkles /> Suggest with AI</Button> : null}
            <Button size="sm" onClick={() => setAdding(true)}><Plus /> Add</Button>
          </div>
        ) : null}
      />
      <div className="flex flex-col gap-3 p-4">
        {recs.map((r) => <RecommendationCard key={r.id} rec={r} />)}
        {!recs.length ? <p className="text-sm text-ink-muted">{finding.status === 'approved' ? 'No recommendations yet.' : 'Recommendations can be added once the finding is approved.'}</p> : null}
      </div>
      {adding ? <RecommendationDialog finding={finding} onClose={() => setAdding(false)} /> : null}
    </Card>
  )
}

function RecommendationCard({ rec }: { rec: Recommendation }) {
  const can = rec.can ?? {}
  const inv = ['/findings', '/actions', '/recommendations']
  const review = useApiMutation<{ decision: 'accept' | 'reject'; note?: string }>('post', `/recommendations/${rec.id}/review`, { invalidate: inv })
  const approve = useApiMutation<{ decision: 'approve' | 'reject'; note?: string }>('post', `/recommendations/${rec.id}/approve`, { invalidate: inv })
  const actions = useApi<Action[]>(rec.status === 'approved' || rec.status === 'implemented' ? '/actions' : null, { 'filter[recommendation_id]': rec.id, per_page: 50 })
  const [adding, setAdding] = useState(false)
  return (
    <article className="rounded-md border border-line p-3">
      <div className="flex flex-wrap items-center gap-2">
        <h4 className="font-medium text-ink">{rec.title}</h4>
        <RecommendationStatusBadge status={rec.status} />
        {rec.ai_generated ? <AiBadge reviewed={rec.human_approved} /> : null}
        {rec.risk ? <Badge tone={rec.risk === 'high' ? 'danger' : rec.risk === 'medium' ? 'warning' : 'neutral'}>{rec.risk} risk</Badge> : null}
        <Badge>{PRIORITY_LABEL[rec.priority] ?? `P${rec.priority}`}</Badge>
        {rec.category ? <Badge>{rec.category.label}</Badge> : null}
      </div>
      <p className="mt-1 text-sm text-ink-secondary">{rec.rationale}</p>
      {rec.assumptions?.length ? <p className="mt-1 text-xs text-ink-muted">Assumptions: {rec.assumptions.join('; ')}</p> : null}
      <div className="mt-2 flex flex-wrap gap-2">
        {can.review ? (
          <>
            <Button size="sm" onClick={() => review.mutate({ decision: 'accept' })}><Check /> Accept proposal</Button>
            <Button size="sm" variant="ghost" onClick={() => review.mutate({ decision: 'reject', note: 'Not suitable for this process.' })}><X /> Reject</Button>
          </>
        ) : null}
        {can.approve ? (
          <>
            <Button size="sm" onClick={() => approve.mutate({ decision: 'approve' })}><Check /> Approve</Button>
            <Button size="sm" variant="ghost" onClick={() => approve.mutate({ decision: 'reject', note: 'Not approved.' })}>Decline</Button>
          </>
        ) : null}
        {can.add_action ? <Button size="sm" variant="secondary" onClick={() => setAdding(true)}><Plus /> Action</Button> : null}
      </div>
      {actions.data?.length ? (
        <ul className="mt-3 divide-y divide-line rounded-md border border-line">
          {actions.data.map((a) => (
            <li key={a.id} className="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm">
              <WsLink to={`/actions?open=${a.id}`} className="text-ink hover:underline">{a.title}</WsLink>
              <span className="flex items-center gap-2 text-xs text-ink-secondary">{a.owner?.name} · {a.due_on ?? 'no date'} <ActionStatusBadge status={a.status} />{a.overdue ? <Badge tone="danger">Overdue</Badge> : null}</span>
            </li>
          ))}
        </ul>
      ) : null}
      {adding ? <ActionDialog rec={rec} onClose={() => setAdding(false)} /> : null}
    </article>
  )
}

function RecommendationDialog({ finding, onClose }: { finding: Finding; onClose: () => void }) {
  const [f, setF] = useState({ title: '', rationale: '', expected_impact: '', priority: '2', effort: 'M', risk: 'low', category_value_id: '' })
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((s) => ({ ...s, [k]: e.target.value }))
  const save = useApiMutation<Record<string, unknown>>('post', `/findings/${finding.id}/recommendations`, { invalidate: ['/findings'], onSuccess: onClose })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title="New recommendation" size="lg">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Recommendation" className="sm:col-span-2"><Input value={f.title} onChange={set('title')} /></Field>
          <Field label="Why it addresses the finding" className="sm:col-span-2"><Textarea rows={3} value={f.rationale} onChange={set('rationale')} /></Field>
          <Field label="Expected impact" optional className="sm:col-span-2"><Input value={f.expected_impact} onChange={set('expected_impact')} /></Field>
          <Field label="Type" optional><ClassificationSelect scheme="recommendation_category" value={f.category_value_id} onChange={set('category_value_id')} /></Field>
          <Field label="Priority"><Select value={f.priority} onChange={set('priority')}>{[1, 2, 3, 4].map((p) => <option key={p} value={p}>{PRIORITY_LABEL[p]}</option>)}</Select></Field>
          <Field label="Effort"><Select value={f.effort} onChange={set('effort')}><option value="S">Small</option><option value="M">Medium</option><option value="L">Large</option></Select></Field>
          <Field label="Risk"><Select value={f.risk} onChange={set('risk')}><option value="low">Low</option><option value="medium">Medium</option><option value="high">High</option></Select></Field>
        </div>
        <div className="mt-5 flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button disabled={!f.title || !f.rationale} loading={save.isPending} onClick={() => save.mutate({ ...f, priority: Number(f.priority), expected_impact: f.expected_impact || null, category_value_id: f.category_value_id || null })}>Add recommendation</Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export function ActionDialog({ rec, onClose }: { rec: Recommendation; onClose: () => void }) {
  const [f, setF] = useState({ title: '', description: '', owner_id: '', owner_name: '', due_on: '', priority: '2' })
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((s) => ({ ...s, [k]: e.target.value }))
  const save = useApiMutation<Record<string, unknown>>('post', `/recommendations/${rec.id}/actions`, { invalidate: ['/actions', '/findings'], onSuccess: onClose })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title="New action" description={`Implements: ${rec.title}`} size="lg">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Action" className="sm:col-span-2"><Input value={f.title} onChange={set('title')} /></Field>
          <Field label="Details" optional className="sm:col-span-2"><Textarea rows={2} value={f.description} onChange={set('description')} /></Field>
          <Field label="Owner"><UserSelect value={f.owner_id} onChange={set('owner_id')} placeholder="Someone with an account" /></Field>
          <Field label="…or owner name" optional hint="For owners without an account"><Input value={f.owner_name} onChange={set('owner_name')} disabled={!!f.owner_id} /></Field>
          <Field label="Due"><Input type="date" value={f.due_on} onChange={set('due_on')} /></Field>
          <Field label="Priority"><Select value={f.priority} onChange={set('priority')}>{[1, 2, 3, 4].map((p) => <option key={p} value={p}>{PRIORITY_LABEL[p]}</option>)}</Select></Field>
        </div>
        <div className="mt-5 flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button disabled={!f.title || (!f.owner_id && !f.owner_name)} loading={save.isPending} onClick={() => save.mutate({ title: f.title, description: f.description || null, owner_id: f.owner_id || null, owner_name: f.owner_id ? null : f.owner_name || null, due_on: f.due_on || null, priority: Number(f.priority) })}>Create action</Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}
