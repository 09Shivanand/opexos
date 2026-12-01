import { useState } from 'react'
import { useApi, useApiMutation } from '@/lib/hooks'
import { humanize } from '@/lib/labels'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Field } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { Note, Stat, StatGrid } from '@/components/ui/stat'
import { LoadingState } from '@/components/ui/states'

interface Status { enabled: boolean; paused?: boolean; entitled: boolean; capabilities: string[]; monthly_token_budget: number; used_this_month: number; provider: string; model: string; data_residency_note: string }
const ALL = ['classification', 'patterns', 'findings', 'recommendations', 'report_drafting']

export function AiSettingsPage() {
  const q = useApi<Status>('/ai/status')
  if (q.isLoading || !q.data) return <LoadingState />
  return <AiSettingsForm key={q.data.used_this_month} status={q.data} />
}

function AiSettingsForm({ status }: { status: Status }) {
  const q = { data: status }
  const [enabled, setEnabled] = useState(status.enabled)
  const [caps, setCaps] = useState<string[]>(status.capabilities)
  const [budget, setBudget] = useState(String(status.monthly_token_budget))
  const save = useApiMutation<Record<string, unknown>>('patch', '/workspace/ai', { invalidate: ['/ai'] })
  return (
    <>
      <PageHeader crumbs={[{ label: 'Configuration' }, { label: 'AI settings' }]} title="AI settings" description="Choose what AI may help with in this workspace. AI output is always labelled, checked against the data and reviewed by a person." />
      {!q.data.entitled ? <Note tone="warning" className="mb-5">AI is not included in this workspace’s plan.</Note> : null}
      {q.data.paused ? <Note tone="warning" className="mb-5">AI assistance is paused on the platform for maintenance. Your settings are kept; everything else works as usual.</Note> : null}
      <StatGrid className="mb-5">
        <Stat label="Provider" value={q.data.provider} hint={q.data.model} />
        <Stat label="Used this month" value={q.data.used_this_month.toLocaleString()} hint={`of ${q.data.monthly_token_budget.toLocaleString()} tokens`} />
      </StatGrid>
      <Card>
        <CardHeader title="Capabilities" description={q.data.data_residency_note} />
        <div className="flex flex-col gap-4 p-4">
          <label className="flex items-center gap-2 text-sm font-medium"><input type="checkbox" className="size-4" checked={enabled} onChange={(e) => setEnabled(e.target.checked)} /> Enable AI assistance</label>
          <fieldset className="grid gap-2 sm:grid-cols-2" disabled={!enabled}>
            {ALL.map((c) => (
              <label key={c} className="flex items-center gap-2 text-sm"><input type="checkbox" className="size-4" checked={caps.includes(c)} onChange={(e) => setCaps((x) => (e.target.checked ? [...x, c] : x.filter((y) => y !== c)))} /> {humanize(c)}</label>
            ))}
          </fieldset>
          <Field label="Monthly token budget" hint="Requests are refused once the budget is used."><Input type="number" min={0} value={budget} onChange={(e) => setBudget(e.target.value)} className="max-w-xs" /></Field>
          <Button className="self-start" loading={save.isPending} disabled={!q.data.entitled} onClick={() => save.mutate({ enabled, capabilities: caps, monthly_token_budget: Number(budget) })}>Save</Button>
        </div>
      </Card>
    </>
  )
}
