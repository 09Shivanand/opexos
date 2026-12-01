import { Check, Sparkles, X } from 'lucide-react'
import { useState } from 'react'
import { useApi, useApiMutation } from '@/lib/hooks'
import type { Study, StudyPattern } from '@/lib/domain'
import { humanize } from '@/lib/labels'
import { usePermission } from '@/hooks/usePermission'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Select } from '@/components/ui/input'
import { Note } from '@/components/ui/stat'
import { EmptyState, LoadingState } from '@/components/ui/states'
import { AiBadge } from '@/components/ui/status-badge'

export interface AiSuggestion {
  id: string
  observation: { id: string; element: string | null; duration_s: number; notes: string | null; cycle_no: number | null; started_at: string }
  scheme: { id: string; code: string; name: string }
  value: { id: string; code: string; label: string }
  options: { id: string; code: string; label: string }[]
  confidence: string | null
  reason: string | null
  label: string
}

interface AiStatus {
  enabled: boolean
  capabilities: string[]
  provider: string
  data_residency_note: string
}

/** Deterministic patterns from the data, with optional AI explanations kept clearly separate. */
export function PatternsPanel({ study }: { study: Study }) {
  const patterns = useApi<StudyPattern[]>(`/studies/${study.id}/patterns`)
  const status = useApi<AiStatus>('/ai/status')
  const canUseAi = usePermission('ai.use') && !!status.data?.enabled
  const canReview = usePermission('ai.review')
  const inv = [`/studies/${study.id}`]
  const explain = useApiMutation('post', `/studies/${study.id}/ai/patterns`, { invalidate: inv })
  const draft = useApiMutation<{ pattern_ids: string[] }>('post', `/studies/${study.id}/ai/findings`, { invalidate: [...inv, '/findings'] })
  const dismiss = useApiMutation<string>('post', (id) => `/study-patterns/${id}/dismiss`, { invalidate: inv })
  const reopen = useApiMutation<string>('post', (id) => `/study-patterns/${id}/reopen`, { invalidate: inv })

  return (
    <div className="flex flex-col gap-5">
      {status.data && !status.data.enabled ? <Note>AI assistance is switched off for this workspace. Patterns below are computed directly from the data.</Note> : null}
      {status.data?.enabled ? <Note tone="intel">{status.data.data_residency_note} Everything the AI writes is labelled and needs a person’s review before it is used.</Note> : null}

      <Card>
        <CardHeader
          title="Patterns in the data"
          description="Found by fixed rules (variation, waiting, outliers, drift, differences between groups). Every figure links to the analysis."
          actions={canUseAi ? <Button size="sm" variant="secondary" loading={explain.isPending} onClick={() => explain.mutate(undefined)}><Sparkles /> Explain with AI</Button> : null}
        />
        <div className="flex flex-col gap-3 p-4">
          {patterns.isLoading ? <LoadingState rows={2} /> : !patterns.data?.length ? <p className="text-sm text-ink-muted">No notable patterns. That usually means stable, consistent work — or too little data.</p> : null}
          {(patterns.data ?? []).map((p) => (
            <article key={p.id} className={`rounded-md border border-line p-3 ${p.status === 'dismissed' ? 'opacity-60' : ''}`}>
              <div className="flex flex-wrap items-center gap-2">
                <Badge>{humanize(p.detector)}</Badge>
                <h4 className="font-medium text-ink">{p.title}</h4>
                {p.status !== 'open' ? <Badge tone={p.status === 'used' ? 'success' : 'neutral'}>{p.status === 'used' ? 'Used in a finding' : 'Dismissed'}</Badge> : null}
              </div>
              <p className="mt-1 text-sm text-ink">{p.statement}</p>
              {p.ai?.explanation ? (
                <div className="mt-2 rounded-md bg-intel-soft p-2.5 text-sm">
                  <p className="mb-1 flex items-center gap-2 text-xs font-medium text-intel"><Sparkles className="size-3.5" /> {p.ai.label}</p>
                  <p className="text-ink-secondary">{p.ai.explanation}</p>
                  {p.ai.hypotheses.length ? <ul className="mt-1 list-disc pl-5 text-ink-secondary">{p.ai.hypotheses.map((h, i) => <li key={i}>{h}</li>)}</ul> : null}
                </div>
              ) : null}
              <div className="mt-2 flex flex-wrap gap-2">
                {p.status === 'open' && canUseAi ? <Button size="sm" variant="secondary" loading={draft.isPending} onClick={() => draft.mutate({ pattern_ids: [p.id] })}><Sparkles /> Draft a finding</Button> : null}
                {p.status === 'open' ? <Button size="sm" variant="ghost" onClick={() => dismiss.mutate(p.id)}>Dismiss</Button> : p.status === 'dismissed' ? <Button size="sm" variant="ghost" onClick={() => reopen.mutate(p.id)}>Reopen</Button> : null}
              </div>
            </article>
          ))}
        </div>
      </Card>

      {canReview || canUseAi ? <ClassificationSuggestions study={study} canRun={canUseAi} canReview={canReview} /> : null}
    </div>
  )
}

export function ClassificationSuggestions({ study, canRun, canReview }: { study: Study; canRun: boolean; canReview: boolean }) {
  const list = useApi<AiSuggestion[]>(`/studies/${study.id}/ai-suggestions`)
  const inv = [`/studies/${study.id}`]
  const run = useApiMutation('post', `/studies/${study.id}/ai/classifications`, { invalidate: inv })
  const review = useApiMutation<{ id: string; decision: 'accept' | 'reject'; value_id?: string }>('post', (b) => `/ai-suggestions/${b.id}/review`, { invalidate: inv })
  const batch = useApiMutation<{ ids: string[]; decision: 'accept'; confirm: boolean }>('post', `/studies/${study.id}/ai-suggestions/review`, { invalidate: inv })
  const [choice, setChoice] = useState<Record<string, string>>({})
  const items = list.data ?? []

  return (
    <Card>
      <CardHeader
        title="Classification suggestions"
        description="The AI reads observation notes and suggests a motion, delay or value category. Nothing changes until a reviewer accepts."
        actions={
          <div className="flex gap-2">
            {canRun ? <Button size="sm" variant="secondary" loading={run.isPending} onClick={() => run.mutate(undefined)}><Sparkles /> Suggest</Button> : null}
            {canReview && items.length > 1 ? <Button size="sm" variant="ghost" onClick={() => batch.mutate({ ids: items.map((i) => i.id), decision: 'accept', confirm: true })}>Accept all {items.length}</Button> : null}
          </div>
        }
      />
      <div className="p-4">
        {!items.length ? <EmptyState title="No suggestions waiting" description="Suggestions appear here after the AI has read unclassified observations." /> : (
          <ul className="flex flex-col divide-y divide-line">
            {items.map((s) => (
              <li key={s.id} className="flex flex-wrap items-center gap-3 py-2.5">
                <div className="min-w-60 flex-1">
                  <p className="text-sm text-ink">{s.observation.element} · cycle {s.observation.cycle_no ?? '—'} · {s.observation.duration_s} s</p>
                  {s.observation.notes ? <p className="text-xs text-ink-muted">“{s.observation.notes}”</p> : null}
                  <p className="mt-1 text-xs text-ink-secondary"><AiBadge /> {s.scheme.name}: <strong>{s.value.label}</strong>{s.reason ? ` — ${s.reason}` : ''}</p>
                </div>
                {canReview ? (
                  <div className="flex items-center gap-2">
                    <Select aria-label="Value" value={choice[s.id] ?? s.value.id} onChange={(e) => setChoice((c) => ({ ...c, [s.id]: e.target.value }))} className="h-8 w-40 text-sm">
                      {s.options.map((o) => <option key={o.id} value={o.id}>{o.label}</option>)}
                    </Select>
                    <Button size="sm" onClick={() => review.mutate({ id: s.id, decision: 'accept', value_id: choice[s.id] })}><Check /> Accept</Button>
                    <Button size="sm" variant="ghost" onClick={() => review.mutate({ id: s.id, decision: 'reject' })}><X /> Reject</Button>
                  </div>
                ) : null}
              </li>
            ))}
          </ul>
        )}
      </div>
    </Card>
  )
}
