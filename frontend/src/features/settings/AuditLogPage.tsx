import { ChevronDown } from 'lucide-react'
import { Fragment, useState } from 'react'
import type { AuditLog } from '@/lib/types'
import { formatDateTime } from '@/lib/format'
import { cn } from '@/lib/utils'
import { useSessionStore } from '@/stores/session'
import { Button } from '@/components/ui/button'
import { useTableQuery } from '@/components/ui/data-table'
import { Select } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { EmptyState, ErrorState, LoadingState } from '@/components/ui/states'
import { useAuditLogs } from './api'
import { describeAuditEvent as describe } from './describe'

const EVENT_FILTERS = [
  { value: '', label: 'All events' },
  { value: 'auth.', label: 'Sign-ins and sign-outs' },
  { value: 'organization.', label: 'Organizations' },
  { value: 'org_unit.', label: 'Org units' },
  { value: 'org_level_type.', label: 'Hierarchy levels' },
  { value: 'user.', label: 'Users and role assignments' },
  { value: 'role.', label: 'Role permissions' },
  { value: 'tenant.', label: 'Workspace' },
]

function Diff({ log }: { log: AuditLog }) {
  const keys = [...new Set([...Object.keys(log.old_values ?? {}), ...Object.keys(log.new_values ?? {})])]
  const show = (v: unknown) => (v === null || v === undefined ? '—' : typeof v === 'object' ? JSON.stringify(v) : String(v))
  return (
    <div className="space-y-2 px-3 pb-3">
      {keys.length ? (
        <table className="w-full text-sm">
          <thead><tr className="text-left text-ink-muted"><th className="py-1 pr-3 font-normal">Field</th><th className="py-1 pr-3 font-normal">Before</th><th className="py-1 font-normal">After</th></tr></thead>
          <tbody>
            {keys.map((k) => (
              <tr key={k} className="align-top">
                <td className="py-1 pr-3 text-ink-secondary">{k}</td>
                <td className="break-all py-1 pr-3 text-ink-muted">{show(log.old_values?.[k])}</td>
                <td className="break-all py-1 text-ink">{show(log.new_values?.[k])}</td>
              </tr>
            ))}
          </tbody>
        </table>
      ) : null}
      {log.metadata ? <p className="text-sm text-ink-muted">Details: {Object.entries(log.metadata).map(([k, v]) => `${k} ${show(v)}`).join(', ')}</p> : null}
      <p className="text-xs text-ink-muted">IP {log.ip_address ?? 'unknown'}{log.request_id ? `, request ${log.request_id}` : ''}</p>
    </div>
  )
}

export function AuditLogPage() {
  const [query, setQuery] = useTableQuery({ perPage: 50, sort: '-created_at' })
  const [event, setEvent] = useState('')
  const [open, setOpen] = useState<string | null>(null)
  const { data, isLoading, error, refetch } = useAuditLogs(query, event)
  const tz = useSessionStore((s) => s.session?.tenant?.timezone)

  return (
    <>
      <PageHeader
        crumbs={[{ label: 'Workspace settings' }, { label: 'Audit log' }]}
        title="Audit log"
        description="A permanent record of sign-ins and changes in this workspace. Entries cannot be edited or deleted."
        actions={
          <Select aria-label="Event type" value={event} onChange={(e) => { setEvent(e.target.value); setQuery({ ...query, page: 1 }) }} className="w-60">
            {EVENT_FILTERS.map((f) => <option key={f.value} value={f.value}>{f.label}</option>)}
          </Select>
        }
      />
      <div className="rounded-lg border border-line bg-surface">
        {error ? (
          <ErrorState error={error} onRetry={refetch} />
        ) : isLoading && !data ? (
          <LoadingState rows={8} />
        ) : !data?.data.length ? (
          <EmptyState title="No entries for this filter" />
        ) : (
          <div className="overflow-x-auto">
          <table className="w-full border-collapse text-base">
            <caption className="sr-only">Audit log entries</caption>
            <thead className="sticky top-0 bg-surface-sunken">
              <tr className="text-left text-sm text-ink-secondary">
                <th scope="col" className="border-b border-line px-3 py-2 font-medium">When</th>
                <th scope="col" className="border-b border-line px-3 py-2 font-medium">What happened</th>
                <th scope="col" className="hidden border-b border-line px-3 py-2 font-medium md:table-cell">Item</th>
                <th scope="col" className="border-b border-line px-3 py-2 font-medium">By</th>
                <th scope="col" className="w-10 border-b border-line"><span className="sr-only">Details</span></th>
              </tr>
            </thead>
            <tbody>
              {data.data.map((log) => (
                <Fragment key={log.id}>
                  <tr className="border-b border-line">
                    <td className="tabular whitespace-nowrap px-3 py-2 text-sm text-ink-secondary">{formatDateTime(log.created_at, tz)}</td>
                    <td className={cn('px-3 py-2', log.event === 'auth.login_failed' && 'text-warning')}>{describe(log)}</td>
                    <td className="hidden px-3 py-2 text-sm text-ink-secondary md:table-cell">{log.subject?.label ?? '—'}</td>
                    <td className="px-3 py-2 text-sm text-ink-secondary">{log.actor?.name ?? 'System'}</td>
                    <td className="px-2">
                      <Button variant="ghost" size="icon" aria-expanded={open === log.id} aria-label="Show details" onClick={() => setOpen(open === log.id ? null : log.id)}>
                        <ChevronDown className={cn('transition-transform', open === log.id && 'rotate-180')} />
                      </Button>
                    </td>
                  </tr>
                  {open === log.id ? (
                    <tr className="border-b border-line bg-surface-sunken/50"><td colSpan={5}><Diff log={log} /></td></tr>
                  ) : null}
                </Fragment>
              ))}
            </tbody>
          </table>
          </div>
        )}
        {data && data.meta.last_page > 1 ? (
          <div className="tabular flex items-center justify-end gap-2 border-t border-line px-3 py-2 text-sm text-ink-secondary">
            <Button variant="secondary" size="sm" disabled={query.page <= 1} onClick={() => setQuery({ ...query, page: query.page - 1 })}>Newer</Button>
            <span>Page {data.meta.page} of {data.meta.last_page}</span>
            <Button variant="secondary" size="sm" disabled={query.page >= data.meta.last_page} onClick={() => setQuery({ ...query, page: query.page + 1 })}>Older</Button>
          </div>
        ) : null}
      </div>
    </>
  )
}
