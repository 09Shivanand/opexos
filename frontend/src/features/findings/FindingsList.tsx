import type { Finding } from '@/lib/domain'
import { formatDateTime } from '@/lib/format'
import { ROOT_CAUSE_STATUS, severityTone } from '@/lib/labels'
import { useWsNavigate } from '@/lib/ws'
import { Badge } from '@/components/ui/badge'
import { AiBadge, FindingStatusBadge } from '@/components/ui/status-badge'
import { SimpleTable } from '@/components/ui/table'

export function FindingsList({ rows, showStudy, empty }: { rows: Finding[]; showStudy?: boolean; empty?: string }) {
  const navigate = useWsNavigate()
  return (
    <SimpleTable
      caption="Findings"
      rows={rows}
      getKey={(f) => f.id}
      onRowClick={(f) => navigate(`/findings/${f.id}`)}
      empty={empty ?? 'No findings yet.'}
      columns={[
        { header: 'Finding', cell: (f) => <div><p className="font-medium text-ink">{f.title}</p><p className="line-clamp-1 text-xs text-ink-muted">{f.description}</p></div> },
        ...(showStudy ? [{ header: 'Study', cell: (f: Finding) => <span className="text-ink-secondary">{f.study?.code}</span> }] : []),
        { header: 'Severity', cell: (f) => (f.severity ? <Badge tone={severityTone(f.severity.semantic)}>{f.severity.label}</Badge> : '—') },
        { header: 'Category', cell: (f) => <span className="text-ink-secondary">{f.category?.label ?? '—'}</span> },
        { header: 'Root cause', cell: (f) => <span className="text-ink-secondary">{ROOT_CAUSE_STATUS[f.root_cause_status] ?? '—'}</span> },
        { header: 'Evidence', numeric: true, cell: (f) => f.evidence_count ?? 0 },
        { header: 'Status', cell: (f) => <span className="flex gap-1"><FindingStatusBadge status={f.status} />{f.origin === 'ai' ? <AiBadge reviewed={f.status === 'approved'} /> : null}</span> },
        { header: 'Updated', cell: (f) => <span className="text-xs text-ink-muted">{formatDateTime(f.reviewed_at ?? f.created_at)}</span> },
      ]}
    />
  )
}
