import { Check, X } from 'lucide-react'
import { useState } from 'react'
import { useApi, useApiMutation } from '@/lib/hooks'
import type { Recommendation, Study } from '@/lib/domain'
import { formatDateTime } from '@/lib/format'
import { humanize } from '@/lib/labels'
import { WsLink } from '@/lib/ws'
import { usePermission } from '@/hooks/usePermission'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Select } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { Note } from '@/components/ui/stat'
import { SimpleTable } from '@/components/ui/table'
import { Tabs } from '@/components/ui/tabs'
import { ClassificationSuggestions } from './PatternsPanel'

interface Interaction {
  id: string
  capability: string
  status: string
  failure: string | null
  user: { name: string } | null
  provider: string
  model: string
  prompt_version: string
  tokens_in: number
  tokens_out: number
  latency_ms: number | null
  review_decision: string | null
  created_at: string
}

const STATUS_TONE: Record<string, 'success' | 'danger' | 'warning' | 'neutral'> = { succeeded: 'success', failed: 'danger', rejected_grounding: 'warning', rejected_schema: 'warning', rejected_policy: 'warning', queued: 'neutral' }

export function AiReviewPage() {
  const [tab, setTab] = useState('classifications')
  const canLog = usePermission('ai.manage')
  return (
    <>
      <PageHeader title="AI review" description="Nothing the AI suggests is used until a person accepts it. Review classification suggestions and AI-proposed recommendations here." />
      <Tabs label="AI review" value={tab} onChange={setTab} className="mb-5" items={[
        { id: 'classifications', label: 'Classifications' }, { id: 'recommendations', label: 'Recommendations' }, ...(canLog ? [{ id: 'log', label: 'Activity log' }] : []),
      ]} />
      {tab === 'classifications' ? <ByStudy /> : null}
      {tab === 'recommendations' ? <ProposedRecommendations /> : null}
      {tab === 'log' ? <Log /> : null}
    </>
  )
}

function ByStudy() {
  const studies = useApi<Study[]>('/studies', { per_page: 100, sort: '-created_at' })
  const [id, setId] = useState('')
  const study = (studies.data ?? []).find((s) => s.id === id)
  return (
    <>
      <Select aria-label="Study" value={id} onChange={(e) => setId(e.target.value)} className="mb-4 h-9 max-w-xl">
        <option value="">Choose a study</option>
        {(studies.data ?? []).filter((s) => s.results_visible).map((s) => <option key={s.id} value={s.id}>{s.code} · {s.name}</option>)}
      </Select>
      {study ? <ClassificationSuggestions study={study} canRun={false} canReview /> : <Note>Pick a study to see the suggestions waiting for review.</Note>}
    </>
  )
}

function ProposedRecommendations() {
  const list = useApi<Recommendation[]>('/recommendations', { 'filter[status]': 'proposed', 'filter[origin]': 'ai', per_page: 100 })
  const review = useApiMutation<{ id: string; decision: 'accept' | 'reject'; note?: string }>('post', (b) => `/recommendations/${b.id}/review`, { invalidate: ['/recommendations', '/findings'] })
  return (
    <Card>
      <CardHeader title="AI-proposed recommendations" description="Accepting makes it a normal recommendation that still needs approval by someone else." />
      <ul className="divide-y divide-line">
        {(list.data ?? []).map((r) => (
          <li key={r.id} className="flex flex-wrap items-start gap-3 px-4 py-3">
            <div className="min-w-60 flex-1">
              <p className="font-medium text-ink">{r.title}</p>
              <p className="text-sm text-ink-secondary">{r.rationale}</p>
              {r.finding ? <WsLink to={`/findings/${r.finding.id}`} className="text-xs text-primary hover:underline">For: {r.finding.title}</WsLink> : null}
            </div>
            {r.can?.review ? (
              <div className="flex gap-2">
                <Button size="sm" onClick={() => review.mutate({ id: r.id, decision: 'accept' })}><Check /> Accept</Button>
                <Button size="sm" variant="ghost" onClick={() => review.mutate({ id: r.id, decision: 'reject', note: 'Rejected in AI review.' })}><X /> Reject</Button>
              </div>
            ) : <Badge>Someone else reviews this</Badge>}
          </li>
        ))}
        {!list.data?.length ? <li className="px-4 py-6 text-sm text-ink-muted">No AI proposals waiting.</li> : null}
      </ul>
    </Card>
  )
}

function Log() {
  const list = useApi<Interaction[]>('/ai/interactions', { per_page: 50 })
  return (
    <SimpleTable caption="AI activity" dense rows={list.data ?? []} getKey={(i) => i.id} empty="No AI requests yet." columns={[
      { header: 'When', cell: (i) => formatDateTime(i.created_at) },
      { header: 'Capability', cell: (i) => humanize(i.capability) },
      { header: 'By', cell: (i) => i.user?.name ?? '—' },
      { header: 'Result', cell: (i) => <Badge tone={STATUS_TONE[i.status] ?? 'neutral'} title={i.failure ?? undefined}>{humanize(i.status)}</Badge> },
      { header: 'Model', cell: (i) => <span className="text-xs text-ink-secondary">{i.provider}/{i.model} · prompt {i.prompt_version}</span> },
      { header: 'Tokens', numeric: true, cell: (i) => i.tokens_in + i.tokens_out },
      { header: 'Review', cell: (i) => humanize(i.review_decision) },
    ]} />
  )
}
