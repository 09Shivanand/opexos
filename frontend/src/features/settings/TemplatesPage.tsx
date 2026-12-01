import { useState } from 'react'
import { useApi, useApiMutation } from '@/lib/hooks'
import { formatDateTime } from '@/lib/format'
import { OrganizationSelect } from '@/components/pickers'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { ConfirmDialog } from '@/components/ui/confirm-dialog'
import { PageHeader } from '@/components/ui/page-header'
import { Note } from '@/components/ui/stat'

interface Template {
  code: string
  name: string
  description: string
  latest_version: string
  latest_version_id: string
  applied_version: string | null
  applied_at: string | null
  upgrade_available: boolean
  counts: Record<string, number>
}

export function TemplatesPage() {
  const list = useApi<Template[]>('/templates')
  const [org, setOrg] = useState('')
  const [applying, setApplying] = useState<Template | null>(null)
  const apply = useApiMutation<{ version_id: string; organization_id: string | null }>('post', '/templates/apply', { success: 'Template applied. Your own changes were kept.' })
  return (
    <>
      <PageHeader crumbs={[{ label: 'Configuration' }, { label: 'Industry templates' }]} title="Industry templates" description="Templates configure terminology, hierarchy levels, classifications, KPIs, report templates and the process library for an industry — no code differs between industries." />
      <Note className="mb-4">Applying a template adds and updates its configuration. Anything you customised is kept, and every change is in the audit log.</Note>
      <OrganizationSelect value={org} onChange={(e) => setOrg(e.target.value)} placeholder="Workspace-wide (all organizations)" className="mb-4 h-9 max-w-sm" aria-label="Apply to" />
      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        {(list.data ?? []).map((t) => (
          <Card key={t.code} className="flex flex-col p-4">
            <div className="flex items-start justify-between gap-2">
              <h2 className="font-semibold text-ink">{t.name}</h2>
              {t.applied_version ? <Badge tone="success">Applied v{t.applied_version}</Badge> : <Badge>v{t.latest_version}</Badge>}
            </div>
            <p className="mt-1 flex-1 text-sm text-ink-secondary">{t.description}</p>
            <p className="mt-2 text-xs text-ink-muted">{Object.entries(t.counts).map(([k, v]) => `${v} ${k.replace(/_/g, ' ')}`).join(' · ')}</p>
            {t.applied_at ? <p className="text-xs text-ink-muted">Applied {formatDateTime(t.applied_at)}</p> : null}
            <Button className="mt-3 self-start" size="sm" variant={t.applied_version ? 'secondary' : 'primary'} onClick={() => setApplying(t)}>{t.upgrade_available ? 'Upgrade' : t.applied_version ? 'Re-apply' : 'Apply'}</Button>
          </Card>
        ))}
      </div>
      <ConfirmDialog open={!!applying} onOpenChange={(o) => !o && setApplying(null)} tone="primary"
        title={`Apply ${applying?.name ?? ''}?`} description="New terminology, classifications, KPIs and report templates are added. Customised items are not overwritten."
        confirmLabel="Apply template" onConfirm={async () => { await apply.mutateAsync({ version_id: applying!.latest_version_id, organization_id: org || null }).catch(() => undefined) }} />
    </>
  )
}
