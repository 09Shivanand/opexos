import { Download, PackageOpen } from 'lucide-react'
import { useState } from 'react'
import { api, ApiError } from '@/lib/api'
import { formatDateTime } from '@/lib/format'
import { useApi, useApiMutation } from '@/lib/hooks'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Field } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { Note } from '@/components/ui/stat'
import { ErrorState, LoadingState } from '@/components/ui/states'
import { SimpleTable } from '@/components/ui/table'
import { toast } from '@/components/ui/toast'

interface Security {
  password_min_length: number
  token_ttl_minutes: number
  idle_timeout_minutes: number | null
  notify_new_device_login: boolean
  allowed_email_domains: string[]
  show_operator_names: boolean
}
type RetentionKey = 'audit_log_days' | 'ai_interaction_days' | 'notification_days' | 'report_file_days' | 'operator_name_days'
type Retention = Record<RetentionKey, number | null>
interface Settings {
  security: Security
  retention: Retention
  limits: { max_token_ttl_minutes: number; min_password_length: number; retention_minimums: Record<RetentionKey, number> }
}
interface Export {
  id: string; status: 'queued' | 'running' | 'done' | 'failed' | 'expired'
  rows: number | null; tables: number | null; files: number | null; size_bytes: number | null
  error: string | null; created_at: string; finished_at: string | null; expires_at: string | null
}

const RETENTION: { key: RetentionKey; label: string; hint: string; canKeep: boolean }[] = [
  { key: 'audit_log_days', label: 'Audit log', hint: 'Who did what and when. At least one year.', canKeep: false },
  { key: 'ai_interaction_days', label: 'AI activity', hint: 'Every AI request, its answer and the review decision. At least six months.', canKeep: false },
  { key: 'notification_days', label: 'Notifications', hint: 'In-app messages to people in the workspace.', canKeep: true },
  { key: 'report_file_days', label: 'Generated report files', hint: 'The report history stays; the PDF, XLSX or CSV file is removed and can be generated again.', canKeep: true },
  { key: 'operator_name_days', label: 'Operator names', hint: 'Names of people observed are removed once they have not been observed for this long. Codes and all measurements stay.', canKeep: true },
]

const bytes = (n: number | null) => (n === null ? '—' : n > 1048576 ? `${(n / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`)

export function SecurityDataPage() {
  const q = useApi<Settings>('/workspace/settings')
  if (q.isLoading) return <LoadingState />
  if (q.error || !q.data) return <ErrorState error={q.error} onRetry={q.refetch} />
  return (
    <>
      <PageHeader crumbs={[{ label: 'Workspace settings' }, { label: 'Security & data' }]} title="Security & data"
        description="How people sign in, how long records are kept, and a full copy of the workspace to take away." />
      <div className="flex flex-col gap-6">
        <SecurityCard key={JSON.stringify(q.data.security)} settings={q.data} />
        <RetentionCard key={JSON.stringify(q.data.retention)} settings={q.data} />
        <ExportCard />
      </div>
    </>
  )
}

function SecurityCard({ settings }: { settings: Settings }) {
  const s = settings.security
  const [f, setF] = useState({ ...s, idle: s.idle_timeout_minutes === null ? '' : String(s.idle_timeout_minutes), domains: s.allowed_email_domains.join(', ') })
  const save = useApiMutation<Record<string, unknown>>('patch', '/workspace/settings/security', { invalidate: ['/workspace/settings'], silentErrors: true })
  const err = save.error instanceof ApiError ? save.error : null
  return (
    <Card>
      <CardHeader title="Sign-in" description="Applies to everyone in this workspace." />
      <div className="grid gap-4 p-4 sm:grid-cols-2">
        <Field label="Minimum password length" error={err?.field('password_min_length')} hint={`At least ${settings.limits.min_password_length} characters.`}>
          <Input type="number" min={settings.limits.min_password_length} max={128} value={f.password_min_length} onChange={(e) => setF({ ...f, password_min_length: Number(e.target.value) })} />
        </Field>
        <Field label="Session length (minutes)" error={err?.field('token_ttl_minutes')} hint={`People sign in again after this. At most ${settings.limits.max_token_ttl_minutes} minutes.`}>
          <Input type="number" min={15} max={settings.limits.max_token_ttl_minutes} value={f.token_ttl_minutes} onChange={(e) => setF({ ...f, token_ttl_minutes: Number(e.target.value) })} />
        </Field>
        <Field label="Sign out after inactivity (minutes)" error={err?.field('idle_timeout_minutes')} optional hint="Leave empty to keep sessions until they expire. Useful on shared tablets.">
          <Input type="number" min={5} max={1440} value={f.idle} onChange={(e) => setF({ ...f, idle: e.target.value })} />
        </Field>
        <Field label="Invitations only to these e-mail domains" error={err?.field('allowed_email_domains') ?? err?.field("allowed_email_domains.0")} optional hint="Comma-separated, for example acme.com, acme.in">
          <Input value={f.domains} onChange={(e) => setF({ ...f, domains: e.target.value })} />
        </Field>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="size-4" checked={f.notify_new_device_login} onChange={(e) => setF({ ...f, notify_new_device_login: e.target.checked })} /> E-mail people when they sign in from a new device</label>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" className="size-4" checked={f.show_operator_names} onChange={(e) => setF({ ...f, show_operator_names: e.target.checked })} /> Show operator names (otherwise codes only)</label>
        <div className="sm:col-span-2">
          <Button loading={save.isPending} onClick={() => save.mutate({
          password_min_length: f.password_min_length, token_ttl_minutes: f.token_ttl_minutes, idle_timeout_minutes: f.idle === '' ? null : Number(f.idle),
          notify_new_device_login: f.notify_new_device_login, show_operator_names: f.show_operator_names,
          allowed_email_domains: f.domains.split(',').map((d) => d.trim()).filter(Boolean),
        })}>Save sign-in settings</Button>
        </div>
      </div>
    </Card>
  )
}

function RetentionCard({ settings }: { settings: Settings }) {
  const [r, setR] = useState<Record<RetentionKey, string>>(() =>
    Object.fromEntries(RETENTION.map(({ key }) => [key, settings.retention[key] === null ? '' : String(settings.retention[key])])) as Record<RetentionKey, string>)
  const save = useApiMutation<Record<string, unknown>>('patch', '/workspace/settings/retention', { invalidate: ['/workspace/settings'], silentErrors: true })
  const err = save.error instanceof ApiError ? save.error : null
  return (
    <Card>
      <CardHeader title="Retention" description="Applied every night. Records past their period are removed for good; the audit log records what was removed." />
      <div className="flex flex-col gap-4 p-4">
        <div className="grid gap-4 sm:grid-cols-2">
          {RETENTION.map(({ key, label, hint, canKeep }) => (
            <Field key={key} label={`${label} (days)`} optional={canKeep} error={err?.field(key)} hint={`${hint}${canKeep ? ' Empty keeps them.' : ''} Minimum ${settings.limits.retention_minimums[key]}.`}>
              <Input type="number" min={settings.limits.retention_minimums[key]} max={36500} value={r[key]} placeholder={canKeep ? 'Keep' : undefined}
                onChange={(e) => setR({ ...r, [key]: e.target.value })} />
            </Field>
          ))}
        </div>
        {err && !RETENTION.some(({ key }) => err.field(key)) ? <Note tone="warning">{err.message}</Note> : null}
        <Note>Raw observations, studies, findings and actions are kept for as long as the workspace exists. To remove them, export the workspace and ask the platform team to delete it.</Note>
        <Button className="self-start" loading={save.isPending}
          onClick={() => save.mutate(Object.fromEntries(RETENTION.map(({ key }) => [key, r[key] === '' ? null : Number(r[key])])))}>Save retention</Button>
      </div>
    </Card>
  )
}

function ExportCard() {
  // Poll while an export is being prepared.
  const list = useApi<Export[]>('/workspace/exports', undefined, { refetchInterval: (q) => (q.state.data?.some((e) => e.status === 'queued' || e.status === 'running') ? 3000 : false) })
  const start = useApiMutation('post', '/workspace/exports', { invalidate: ['/workspace/exports'] })
  const download = async (e: Export) => {
    try {
      const { data } = await api.get<{ url: string }>(`/workspace/exports/${e.id}/download`)
      window.open(data.url, '_blank', 'noopener')
    } catch (err) {
      toast.error((err as Error).message)
    }
  }
  const busy = list.data?.some((e) => e.status === 'queued' || e.status === 'running')
  return (
    <Card>
      <CardHeader title="Export everything" description="A ZIP with every record (one JSON-lines file per table), every stored file and a README. Passwords and sign-in tokens are never included. Download links work for a few days."
        actions={<Button variant="secondary" loading={start.isPending} disabled={busy} onClick={() => start.mutate({})}><PackageOpen /> Prepare export</Button>} />
      <div className="p-4">
        <SimpleTable<Export>
          caption="Workspace exports"
          rows={list.data ?? []}
          getKey={(e) => e.id}
          empty="No exports yet."
          dense
          columns={[
            { header: 'Requested', cell: (e) => formatDateTime(e.created_at) },
            { header: 'Status', cell: (e) => e.status === 'done' ? <Badge tone="success">Ready</Badge> : e.status === 'failed' ? <Badge tone="danger">Failed</Badge> : e.status === 'expired' ? <Badge>Expired</Badge> : <Badge tone="primary">Preparing…</Badge> },
            { header: 'Contents', cell: (e) => (e.rows !== null ? `${e.rows.toLocaleString()} records in ${e.tables} tables · ${e.files ?? 0} files` : e.error ?? '—') },
            { header: 'Size', numeric: true, cell: (e) => bytes(e.size_bytes) },
            { header: 'Available until', cell: (e) => (e.status === 'done' ? formatDateTime(e.expires_at) : '—') },
            { header: '', cell: (e) => (e.status === 'done' ? <Button size="sm" variant="ghost" onClick={() => void download(e)}><Download /> Download</Button> : null) },
          ]}
        />
      </div>
    </Card>
  )
}
