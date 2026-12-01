import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { RefreshCw, RotateCcw, Trash2 } from 'lucide-react'
import { api } from '@/lib/api'
import { formatDateTime } from '@/lib/format'
import { Stat, StatGrid } from '@/components/ui/stat'
import { SimpleTable } from '@/components/ui/table'
import { toast } from '@/components/ui/toast'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { PageHeader } from '@/components/ui/page-header'
import { StatusIndicator } from '@/components/ui/status-indicator'
import { ErrorState, LoadingState } from '@/components/ui/states'

interface Operations {
  version: string
  environment: string
  queue_connection: string
  ai_paused: { reason: string | null; since: string | null } | null
  queues: Record<string, number | null>
  failed_jobs: { total: number; last_24h: number }
  workspaces: Record<string, number>
  observations_last_hour: number
  ai: { requests_24h: Record<string, number>; tokens_month: number; cost_month: number; p95_latency_ms_24h: number }
  reports: { runs_24h: Record<string, number>; duration_seconds_24h: { p50?: number | null; p95?: number | null } }
  retention_and_deletion: { deletions_pending: number; exports_running: number }
  failed: { id: string; queue: string; job: string; failed_at: string; error: string }[]
}

interface Readiness {
  version?: string
  status: 'ready' | 'not_ready'
  checks: Record<string, { status: 'ok' | 'fail' | 'skipped'; error?: string }>
}

const LABELS: Record<string, { name: string; why: string }> = {
  database: { name: 'Database', why: 'PostgreSQL reachable' },
  rls_role: { name: 'Tenant isolation', why: 'Database role is subject to row-level security' },
  cache: { name: 'Cache', why: 'Cache read and write' },
  redis: { name: 'Redis', why: 'Queue and cache backend reachable' },
}

export function PlatformStatusPage() {
  const ready = useQuery({
    queryKey: ['health-ready'],
    queryFn: async () => {
      const res = await fetch(`${(import.meta.env.VITE_API_BASE_URL as string | undefined) ?? ''}/health/ready`, { headers: { Accept: 'application/json' } })
      return (await res.json()) as Readiness
    },
    refetchInterval: 30_000,
  })

  return (
    <>
      <PageHeader title="Platform status" description="Readiness, queues, failures and usage across the platform — counts only, never workspace data. Refreshes every 30 seconds." actions={<Button variant="secondary" onClick={() => ready.refetch()} loading={ready.isFetching}><RefreshCw /> Check now</Button>} />
      <Card className="mb-6 max-w-2xl">
        <CardHeader title={ready.data ? (ready.data.status === 'ready' ? 'All systems ready' : 'Attention needed') : 'Checking…'} />
        {ready.error ? <ErrorState error={ready.error} /> : !ready.data ? <LoadingState rows={4} /> : (
          <ul className="divide-y divide-line">
            {Object.entries(ready.data.checks).map(([key, c]) => (
              <li key={key} className="flex items-center justify-between gap-4 px-4 py-3">
                <div>
                  <p className="font-medium text-ink">{LABELS[key]?.name ?? key}</p>
                  <p className="text-sm text-ink-muted">{c.error ?? LABELS[key]?.why}</p>
                </div>
                <StatusIndicator status={c.status === 'ok' ? 'healthy' : c.status === 'skipped' ? 'inactive' : 'critical'} label={c.status === 'ok' ? 'OK' : c.status === 'skipped' ? 'Not used' : 'Failing'} />
              </li>
            ))}
          </ul>
        )}
      </Card>
      <OperationsPanel />
    </>
  )
}

const sum = (r: Record<string, number>) => Object.values(r).reduce((a, b) => a + b, 0)

function OperationsPanel() {
  const qc = useQueryClient()
  const ops = useQuery({ queryKey: ['platform-ops'], queryFn: async () => (await api.get<Operations>('/platform/operations')).data, refetchInterval: 30_000 })
  const act = useMutation({
    mutationFn: ({ id, retry }: { id: string; retry: boolean }) => (retry ? api.post(`/platform/operations/failed-jobs/${id}/retry`, {}) : api.delete(`/platform/operations/failed-jobs/${id}`)),
    onSuccess: (r) => {
      toast.success(r.message ?? 'Done')
      void qc.invalidateQueries({ queryKey: ['platform-ops'] })
    },
    onError: (e: Error) => toast.error(e.message),
  })
  const pause = useMutation({
    mutationFn: (paused: boolean) => api.post('/platform/operations/ai-pause', { paused, reason: paused ? 'Paused from the platform status page (provider outage or incident).' : null }),
    onSuccess: (r) => {
      toast.success(r.message ?? 'Done')
      void qc.invalidateQueries({ queryKey: ['platform-ops'] })
    },
    onError: (e: Error) => toast.error(e.message),
  })
  if (ops.error) return <ErrorState error={ops.error} onRetry={ops.refetch} />
  if (!ops.data) return <LoadingState rows={4} />
  const o = ops.data
  const waiting = Object.values(o.queues).reduce<number>((a, b) => a + (b ?? 0), 0)
  const dur = o.reports.duration_seconds_24h
  return (
    <div className="flex flex-col gap-6">
      <Card>
        <CardHeader
          title={o.ai_paused ? 'AI assistance is paused on the platform' : 'AI assistance is running'}
          description={o.ai_paused ? `${o.ai_paused.reason ?? ''}${o.ai_paused.since ? ` Since ${formatDateTime(o.ai_paused.since)}.` : ''} AI requests are refused; everything else works.` : 'Pause it during a provider outage: AI requests are refused with a clear message and nothing else is affected.'}
          actions={<Button variant={o.ai_paused ? 'primary' : 'secondary'} loading={pause.isPending} onClick={() => pause.mutate(!o.ai_paused)}>{o.ai_paused ? 'Resume AI' : 'Pause AI'}</Button>}
        />
      </Card>
      <StatGrid>
        <Stat label="Release" value={o.version} hint={`${o.environment} · queue: ${o.queue_connection}`} />
        <Stat label="Jobs waiting" value={waiting} tone={waiting > 100 ? 'warning' : undefined} hint={Object.entries(o.queues).filter(([, n]) => n).map(([q, n]) => `${q} ${n}`).join(' · ') || 'all queues empty'} />
        <Stat label="Failed jobs" value={o.failed_jobs.total} tone={o.failed_jobs.last_24h ? 'danger' : undefined} hint={`${o.failed_jobs.last_24h} in the last 24 h`} />
        <Stat label="Observations, last hour" value={o.observations_last_hour.toLocaleString()} />
        <Stat label="AI requests, 24 h" value={sum(o.ai.requests_24h)} hint={`${(o.ai.requests_24h.failed ?? 0) + (o.ai.requests_24h.rejected_schema ?? 0) + (o.ai.requests_24h.rejected_grounding ?? 0) + (o.ai.requests_24h.rejected_policy ?? 0)} failed or rejected · p95 ${o.ai.p95_latency_ms_24h} ms`} />
        <Stat label="AI this month" value={o.ai.tokens_month.toLocaleString()} hint={`tokens · est. ${o.ai.cost_month.toFixed(2)}`} />
        <Stat label="Reports, 24 h" value={sum(o.reports.runs_24h)} hint={dur.p95 ? `p50 ${Number(dur.p50).toFixed(1)} s · p95 ${Number(dur.p95).toFixed(1)} s` : 'none finished'} />
        <Stat label="Workspaces" value={sum(o.workspaces)} hint={`${o.workspaces.active ?? 0} active · ${o.workspaces.suspended ?? 0} suspended · ${o.retention_and_deletion.deletions_pending} awaiting deletion`} />
      </StatGrid>
      <Card>
        <CardHeader title="Failed jobs" description="Most recent first. Retry once the cause is fixed; discard jobs that should not run again. Full traces are in the logs." />
        <div className="p-4">
          <SimpleTable
            caption="Failed jobs"
            rows={o.failed}
            getKey={(j) => j.id}
            empty="No failed jobs."
            dense
            columns={[
              { header: 'Failed', cell: (j) => formatDateTime(j.failed_at) },
              { header: 'Job', cell: (j) => <span className="font-medium text-ink">{j.job}</span> },
              { header: 'Queue', cell: (j) => j.queue },
              { header: 'Error', cell: (j) => <span className="text-ink-secondary">{j.error}</span> },
              {
                header: '', cell: (j) => (
                  <div className="flex justify-end gap-1">
                    <Button size="sm" variant="ghost" onClick={() => act.mutate({ id: j.id, retry: true })}><RotateCcw /> Retry</Button>
                    <Button size="sm" variant="ghost" aria-label={`Discard ${j.job}`} onClick={() => act.mutate({ id: j.id, retry: false })}><Trash2 /></Button>
                  </div>
                ),
              },
            ]}
          />
        </div>
      </Card>
    </div>
  )
}
