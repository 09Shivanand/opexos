import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useTerms } from '@/lib/terms'
import { ChevronLeft, ChevronRight, Download, MoreHorizontal } from 'lucide-react'
import { useState } from 'react'
import { api } from '@/lib/api'
import { errorMessage, useApiMutation } from '@/lib/hooks'
import type { Observation, Study } from '@/lib/domain'
import type { PageMeta } from '@/lib/types'
import { formatSeconds, humanize } from '@/lib/labels'
import { formatDateTime } from '@/lib/format'
import { usePermission } from '@/hooks/usePermission'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { Field } from '@/components/ui/field'
import { Input, Select, Textarea } from '@/components/ui/input'
import { ErrorState } from '@/components/ui/states'
import { SimpleTable } from '@/components/ui/table'
import { toast } from '@/components/ui/toast'

type Edit = { kind: 'correct' | 'void' | 'quality'; obs: Observation } | null

export function ObservationsTab({ study }: { study: Study }) {
  const t = useTerms()
  const [page, setPage] = useState(1)
  const [status, setStatus] = useState('current')
  const [edit, setEdit] = useState<Edit>(null)
  const canExport = usePermission('observations.export')
  const canObserve = usePermission('studies.observe')
  const canManage = usePermission('studies.manage')
  const canCorrect = canObserve || canManage
  const isProcess = study.method === 'process'
  const isSampling = study.method === 'work_sampling'
  const list = useQuery({
    queryKey: [`/studies/${study.id}/observations`, page, status],
    queryFn: async () => {
      const r = await api.get<Observation[]>(`/studies/${study.id}/observations`, { page, per_page: 50, 'filter[status]': status, sort: '-started_at' })
      return { rows: r.data, meta: r.meta as unknown as PageMeta }
    },
    placeholderData: keepPreviousData,
  })

  const exportCsv = () => api.download(`/studies/${study.id}/observations`, { format: 'csv', 'filter[status]': status }, `${study.code}-observations.csv`).catch((e) => toast.error(errorMessage(e)))

  if (list.error) return <ErrorState error={list.error} onRetry={list.refetch} />
  const meta = list.data?.meta

  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center gap-2">
        <Select aria-label="Which observations" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }} className="h-8 w-56 text-sm">
          <option value="current">Current (used in analysis)</option>
          <option value="superseded">Corrected originals</option>
          <option value="voided">Voided</option>
          <option value="draft">Drafts</option>
        </Select>
        <span className="text-sm text-ink-muted">{meta ? `${meta.total} observations` : ''}</span>
        <div className="ml-auto flex items-center gap-2">
          {canExport ? <Button size="sm" variant="secondary" onClick={exportCsv}><Download /> CSV</Button> : null}
          <Button size="icon" variant="ghost" aria-label="Previous page" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}><ChevronLeft /></Button>
          <span className="tabular text-sm text-ink-secondary">{meta?.page ?? 1} / {meta?.last_page ?? 1}</span>
          <Button size="icon" variant="ghost" aria-label="Next page" disabled={!meta || page >= meta.last_page} onClick={() => setPage((p) => p + 1)}><ChevronRight /></Button>
        </div>
      </div>
      <SimpleTable
        caption="Observations"
        dense
        rows={list.data?.rows ?? []}
        getKey={(o) => o.id}
        empty="No observations in this view."
        columns={[
          { header: isProcess ? 'Case' : isSampling ? 'Time' : t('cycle'), cell: (o) => (isProcess ? o.case_ref : isSampling ? formatDateTime(o.started_at) : o.cycle_no ?? '—') },
          { header: isProcess ? 'Step' : t('element'), cell: (o) => <span>{o.element?.code ? <span className="text-ink-muted">{o.element.code} · </span> : null}{o.element?.name}</span> },
          ...(isSampling ? [] : [{ header: 'Duration', numeric: true, cell: (o: Observation) => formatSeconds(o.duration_ms / 1000) }]),
          { header: 'Classified as', cell: (o) => <span className="text-ink-secondary">{(o.classifications ?? []).filter((c) => c.source !== 'default').map((c) => c.label).join(', ') || '—'}</span> },
          { header: 'Context', cell: (o) => <span className="text-xs text-ink-secondary">{[o.operator?.code, o.shift?.name, o.batch?.batch_no, o.location?.code, o.distance_m ? `${o.distance_m} m` : null].filter(Boolean).join(' · ') || '—'}</span> },
          { header: 'Rating', numeric: true, cell: (o) => o.performance_rating ?? '—' },
          { header: 'Observer', cell: (o) => <span className="text-ink-secondary">{o.observer?.name}</span> },
          {
            header: 'Quality',
            cell: (o) => (
              <div className="flex flex-wrap gap-1">
                {o.status !== 'submitted' ? <Badge>{humanize(o.status)}</Badge> : null}
                {o.data_quality !== 'ok' ? <Badge tone={o.data_quality === 'excluded' ? 'danger' : 'warning'} title={o.data_quality_reason ?? undefined}>{humanize(o.data_quality)}</Badge> : null}
                {o.supersedes_id ? <Badge tone="intel" title={o.correction_reason ?? undefined}>Correction</Badge> : null}
              </div>
            ),
          },
          {
            header: <span className="sr-only">Actions</span>,
            cell: (o) =>
              canCorrect && o.status === 'submitted' ? (
                <DropdownMenu>
                  <DropdownMenuTrigger asChild><Button size="icon" variant="ghost" aria-label="Observation actions"><MoreHorizontal /></Button></DropdownMenuTrigger>
                  <DropdownMenuContent>
                    <DropdownMenuItem onSelect={() => setEdit({ kind: 'correct', obs: o })}>Correct…</DropdownMenuItem>
                    <DropdownMenuItem onSelect={() => setEdit({ kind: 'quality', obs: o })}>Flag data quality…</DropdownMenuItem>
                    <DropdownMenuItem tone="danger" onSelect={() => setEdit({ kind: 'void', obs: o })}>Void…</DropdownMenuItem>
                  </DropdownMenuContent>
                </DropdownMenu>
              ) : null,
          },
        ]}
      />
      {edit ? <EditDialog edit={edit} onClose={() => setEdit(null)} /> : null}
    </div>
  )
}

function EditDialog({ edit, onClose }: { edit: NonNullable<Edit>; onClose: () => void }) {
  const o = edit.obs
  const [reason, setReason] = useState('')
  const [seconds, setSeconds] = useState(String(o.duration_ms / 1000))
  const [quality, setQuality] = useState<'suspect' | 'excluded' | 'ok'>(o.data_quality === 'ok' ? 'suspect' : 'ok')
  const path = edit.kind === 'correct' ? `/observations/${o.id}/correct` : edit.kind === 'void' ? `/observations/${o.id}/void` : `/observations/${o.id}/quality`
  const save = useApiMutation<Record<string, unknown>>('post', path, { onSuccess: onClose })
  const body = edit.kind === 'correct' ? { reason, duration_ms: Math.round(Number(seconds) * 1000) } : edit.kind === 'void' ? { reason } : { data_quality: quality, reason }
  const title = { correct: 'Correct observation', void: 'Void observation', quality: 'Data quality' }[edit.kind]

  return (
    <Dialog open onOpenChange={(v) => !v && onClose()}>
      <DialogContent title={title} description="Raw observations are never changed. A correction is saved as a new version that supersedes the original; both stay in the record." size="md">
        <div className="flex flex-col gap-4">
          {edit.kind === 'correct' ? (
            <Field label="Correct duration (seconds)"><Input type="number" min={0} step="0.1" value={seconds} onChange={(e) => setSeconds(e.target.value)} /></Field>
          ) : null}
          {edit.kind === 'quality' ? (
            <Field label="Mark as">
              <Select value={quality} onChange={(e) => setQuality(e.target.value as typeof quality)}>
                <option value="suspect">Suspect — keep in analysis, flag in reports</option>
                <option value="excluded">Excluded — leave out of analysis</option>
                <option value="ok">OK</option>
              </Select>
            </Field>
          ) : null}
          <Field label="Reason" hint="Recorded in the audit trail."><Textarea rows={2} value={reason} onChange={(e) => setReason(e.target.value)} /></Field>
        </div>
        <div className="mt-5 flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button variant={edit.kind === 'void' ? 'danger' : 'primary'} loading={save.isPending} disabled={reason.trim().length < 3} onClick={() => save.mutate(body)}>{title}</Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}
