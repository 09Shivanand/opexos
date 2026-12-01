import { Download, FileText, RefreshCw, Sparkles } from 'lucide-react'
import { useState } from 'react'
import { api } from '@/lib/api'
import { errorMessage, useApi, useApiMutation } from '@/lib/hooks'
import type { ReportRun, ReportTemplate } from '@/lib/domain'
import { formatDateTime } from '@/lib/format'
import { humanize } from '@/lib/labels'
import { usePermission } from '@/hooks/usePermission'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Field } from '@/components/ui/field'
import { Select, Textarea } from '@/components/ui/input'
import { Note } from '@/components/ui/stat'
import { SimpleTable } from '@/components/ui/table'
import { toast } from '@/components/ui/toast'
import { AiBadge } from '@/components/ui/status-badge'

interface Narrative {
  section: string
  id: string | null
  content: string | null
  status: 'draft' | 'approved' | null
  origin: 'human' | 'ai' | null
}

const RUN_TONE = { queued: 'neutral', running: 'primary', done: 'success', failed: 'danger' } as const

export async function downloadRun(run: ReportRun) {
  try {
    const { data } = await api.get<{ url: string }>(`/report-runs/${run.id}/download`)
    window.open(data.url, '_blank', 'noopener')
  } catch (e) {
    toast.error(errorMessage(e))
  }
}

/** Generate and download reports for one study or project, and write their narrative. */
export function ReportsPanel({ scope, scopeId, defaultTemplate }: { scope: 'studies' | 'projects'; scopeId: string; defaultTemplate?: string | null }) {
  const scopeType = scope === 'studies' ? 'study' : 'project'
  const templates = useApi<ReportTemplate[]>('/report-templates')
  const runs = useApi<ReportRun[]>(`/${scope}/${scopeId}/reports`, undefined, { refetchInterval: 4000 })
  const options = (templates.data ?? []).filter((t) => t.active && t.scope === scopeType)
  const [template, setTemplate] = useState('')
  const [format, setFormat] = useState<'pdf' | 'xlsx' | 'csv'>('pdf')
  const canGenerate = usePermission('reports.generate')
  const generate = useApiMutation<{ template: string; format: string }>('post', `/${scope}/${scopeId}/reports`, { invalidate: [`/${scope}/${scopeId}/reports`] })
  const retry = useApiMutation<string>('post', (id) => `/report-runs/${id}/retry`, { invalidate: [`/${scope}/${scopeId}/reports`] })
  // The methodology's own report template comes first (time study report, process study report …).
  const chosen = template || options.find((o) => o.code === defaultTemplate)?.code || options[0]?.code || ''

  return (
    <div className="flex flex-col gap-5">
      {canGenerate ? (
        <Card>
          <CardHeader title="Generate a report" description="Reports contain approved content only: draft findings and unapproved AI text are left out." />
          <div className="flex flex-wrap items-end gap-3 p-4">
            <Field label="Template" className="min-w-60">
              <Select value={chosen} onChange={(e) => setTemplate(e.target.value)}>
                {options.map((t) => <option key={t.id} value={t.code}>{t.name}</option>)}
              </Select>
            </Field>
            <Field label="Format">
              <Select value={format} onChange={(e) => setFormat(e.target.value as typeof format)}>
                <option value="pdf">PDF</option>
                <option value="xlsx">Excel (.xlsx)</option>
                <option value="csv">CSV data</option>
              </Select>
            </Field>
            <Button loading={generate.isPending} disabled={!chosen} onClick={() => generate.mutate({ template: chosen, format })}><FileText /> Generate</Button>
          </div>
        </Card>
      ) : null}

      <SimpleTable
        caption="Report runs"
        rows={runs.data ?? []}
        getKey={(r) => r.id}
        empty="No reports generated yet."
        columns={[
          { header: 'Report', cell: (r) => <div><p className="text-ink">{r.template.name}</p><p className="text-xs text-ink-muted">{r.file_name ?? '—'}</p></div> },
          { header: 'Format', cell: (r) => r.format.toUpperCase() },
          { header: 'Status', cell: (r) => <Badge tone={RUN_TONE[r.status]} title={r.error ?? undefined}>{humanize(r.status)}</Badge> },
          { header: 'Requested', cell: (r) => <span className="text-ink-secondary">{r.requested_by?.name} · {formatDateTime(r.created_at)}</span> },
          { header: 'AI sections', cell: (r) => (r.ai_sections?.length ? <AiBadge reviewed /> : <span className="text-ink-muted">None</span>) },
          {
            header: <span className="sr-only">Actions</span>,
            cell: (r) =>
              r.status === 'done' ? <Button size="sm" variant="secondary" onClick={() => downloadRun(r)}><Download /> Download</Button>
                : r.status === 'failed' ? <Button size="sm" variant="ghost" onClick={() => retry.mutate(r.id)}><RefreshCw /> Retry</Button> : null,
          },
        ]}
      />

      <Narratives scope={scope} scopeId={scopeId} />
    </div>
  )
}

function Narratives({ scope, scopeId }: { scope: 'studies' | 'projects'; scopeId: string }) {
  const list = useApi<Narrative[]>(`/${scope}/${scopeId}/narratives`)
  const canAi = usePermission('ai.use')
  const draft = useApiMutation<{ sections: string[] }>('post', `/${scope}/${scopeId}/ai/narratives`, { invalidate: [`/${scope}/${scopeId}/narratives`] })
  if (list.error) return null
  return (
    <Card>
      <CardHeader
        title="Report narrative"
        description="Text sections for the report. AI drafts are only used after a reviewer approves them."
        actions={canAi ? <Button size="sm" variant="secondary" loading={draft.isPending} onClick={() => draft.mutate({ sections: (list.data ?? []).filter((n) => n.status !== 'approved').map((n) => n.section) })}><Sparkles /> Draft with AI</Button> : null}
      />
      <div className="flex flex-col gap-4 p-4">
        {(list.data ?? []).map((n) => <NarrativeEditor key={n.section} n={n} scope={scope} scopeId={scopeId} />)}
      </div>
    </Card>
  )
}

function NarrativeEditor({ n, scope, scopeId }: { n: Narrative; scope: string; scopeId: string }) {
  const [text, setText] = useState(n.content ?? '')
  const save = useApiMutation<{ content: string }>('put', `/${scope}/${scopeId}/narratives/${n.section}`, { invalidate: [`/${scope}/${scopeId}/narratives`] })
  const approve = useApiMutation('post', `/report-narratives/${n.id}/approve`, { invalidate: [`/${scope}/${scopeId}/narratives`] })
  const dirty = text !== (n.content ?? '')
  return (
    <div>
      <div className="mb-1.5 flex items-center gap-2">
        <h4 className="text-sm font-medium text-ink">{humanize(n.section)}</h4>
        {n.status === 'approved' ? <Badge tone="success">Approved</Badge> : n.status ? <Badge tone="warning">Draft</Badge> : <Badge>Empty</Badge>}
        {n.origin === 'ai' ? <AiBadge reviewed={n.status === 'approved'} /> : null}
      </div>
      <Textarea rows={4} value={text} onChange={(e) => setText(e.target.value)} aria-label={humanize(n.section)} />
      <div className="mt-2 flex gap-2">
        <Button size="sm" variant="secondary" disabled={!dirty || text.length < 10} loading={save.isPending} onClick={() => save.mutate({ content: text })}>Save</Button>
        {n.id && n.status !== 'approved' && !dirty ? <Button size="sm" loading={approve.isPending} onClick={() => approve.mutate(undefined)}>Approve for reports</Button> : null}
      </div>
      {n.origin === 'ai' && n.status !== 'approved' ? <Note tone="intel" className="mt-2">AI-drafted from the study figures. Check every statement before approving.</Note> : null}
    </div>
  )
}
