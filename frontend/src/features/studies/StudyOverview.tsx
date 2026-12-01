import { Pencil, Plus, Trash2 } from 'lucide-react'
import { useTerms } from '@/lib/terms'
import { useState } from 'react'
import { useApi, useApiMutation } from '@/lib/hooks'
import { STUDY_ROLES, type Methodology, type Study, type StudyRole } from '@/lib/domain'
import { formatPct, ROLE_LABEL, formatSeconds } from '@/lib/labels'
import { formatDateTime } from '@/lib/format'
import { UserSelect } from '@/components/pickers'
import { BarList } from '@/components/charts/charts'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Select } from '@/components/ui/input'
import { DescriptionList, Stat, StatGrid } from '@/components/ui/stat'
import { DEFAULT_SETTINGS, SettingsFields, settingsPayload, type SettingsForm } from './StudyWizard'

interface Progress {
  planned: number
  captured: number
  submitted: number
  open_sessions: number
  last_capture_at: string | null
  by_observer: { observer_id: string; name: string; captured: number; submitted: number; last_capture_at: string | null }[]
  by_element: { key: string; name: string; code: string | null; captured: number }[]
}

const SETTING_LABEL: Record<string, (v: unknown) => string> = {
  rating_method: (v) => ({ per_observation: 'Rated per observation', study_level: 'One study rating', none: 'Not rated' })[String(v)] ?? String(v),
  study_rating: (v) => `${v} %`,
  allowance_method: (v) => ({ percent: 'Percentage allowance', fixed_seconds: 'Fixed seconds', none: 'No allowance' })[String(v)] ?? String(v),
  allowance_percent: (v) => `${v} %`,
  allowance_seconds: (v) => formatSeconds(Number(v)),
  accuracy_target: (v) => `± ${Number(v) * 100} %`,
  confidence: (v) => `${Number(v) * 100} %`,
  demand_per_hour: (v) => `${v} per hour`,
  sampling_interval_seconds: (v) => formatSeconds(Number(v)),
  randomised: (v) => (v ? 'Random times' : 'Fixed interval'),
  changeovers_per_year: (v) => `${v} changeovers a year`,
  downtime_cost_per_hour: (v) => `${v} per machine hour`,
  available_minutes_per_period: (v) => `${v} min available per period`,
  demand_per_period: (v) => `${v} units per period`,
  precedence_mode: (v) => ({ sequence: 'Keep element order', free: 'Any order', custom: 'Custom predecessors' })[String(v)] ?? String(v),
  time_basis: (v) => (v === 'observed' ? 'Observed mean' : 'Standard time'),
  ideal_rate_per_hour: (v) => `${v} units per hour (rated)`,
  ideal_cycle_time_s: (v) => `${v} s per unit (ideal)`,
  oee_target: (v) => `${Math.round(Number(v) * 100)} %`,
}

export function StudyOverview({ study, canEdit }: { study: Study; canEdit: boolean }) {
  const t = useTerms()
  const progress = useApi<Progress>(`/studies/${study.id}/progress`, undefined, { refetchInterval: study.status === 'in_progress' ? 15000 : false })
  const p = progress.data
  const [team, setTeam] = useState(false)
  const [editSettings, setEditSettings] = useState(false)
  const shown = Object.entries(study.settings).filter(([k, v]) => k in SETTING_LABEL && v !== null && v !== '')

  return (
    <div className="flex flex-col gap-5">
      <StatGrid>
        <Stat label="Planned" value={study.planned_observation_count} />
        <Stat label="Captured" value={p?.captured ?? '—'} hint={p ? `${p.submitted} submitted` : undefined} />
        <Stat label="Progress" value={formatPct(study.progress, 0)} />
        <Stat label="Last capture" value={p?.last_capture_at ? formatDateTime(p.last_capture_at) : 'None yet'} hint={p?.open_sessions ? `${p.open_sessions} open session(s)` : undefined} />
      </StatGrid>
      <div className="grid gap-5 lg:grid-cols-2">
        <Card>
          <CardHeader title="Captured by element" description="Observations so far for each element or step." />
          <div className="p-4">
            {p?.by_element.length ? (
              <BarList label="Captured by element" items={p.by_element.map((e) => ({ key: e.key, label: `${e.code ? `${e.code} · ` : ''}${e.name}`, value: e.captured, display: e.captured }))} />
            ) : <p className="text-sm text-ink-muted">Nothing to capture yet.</p>}
          </div>
        </Card>
        <div className="flex flex-col gap-5">
          <Card>
            <CardHeader title="Study team" actions={canEdit ? <Button size="sm" variant="secondary" onClick={() => setTeam(true)}><Pencil /> Edit</Button> : null} />
            <ul className="divide-y divide-line">
              {(study.members ?? []).map((m) => (
                <li key={m.id} className="flex items-center justify-between px-4 py-2 text-sm">
                  <span className="text-ink">{m.name}</span>
                  <span className="text-ink-secondary">{ROLE_LABEL[m.role] ?? m.role}</span>
                </li>
              ))}
            </ul>
          </Card>
          <Card>
            <CardHeader title="Calculation settings" actions={canEdit ? <Button size="sm" variant="secondary" onClick={() => setEditSettings(true)}><Pencil /> Change</Button> : null} />
            <div className="p-4">
              <DescriptionList items={shown.length ? shown.map(([k, v]) => ({ term: k.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase()), detail: SETTING_LABEL[k]?.(v) ?? String(v) })) : [{ term: 'Settings', detail: 'Defaults' }]} />
            </div>
          </Card>
        </div>
      </div>
      <Card>
        <CardHeader title="Scope" />
        <div className="p-4">
          <DescriptionList items={[
            { term: 'Objective', detail: study.objective },
            { term: 'Scope', detail: study.scope },
            { term: 'Location', detail: study.org_unit?.name },
            { term: 'Process', detail: study.process_node ? `${study.process_node.code} · ${study.process_node.name}` : study.method === 'process' ? 'Process map' : null },
            { term: 'Dates', detail: `${study.starts_on ?? '—'} → ${study.ends_on ?? '—'}` },
            { term: t('batch', { plural: true }), detail: study.batches?.map((b) => b.batch_no).join(', ') || null },
          ]} />
        </div>
      </Card>
      {team ? <TeamDialog study={study} onClose={() => setTeam(false)} /> : null}
      {editSettings ? <SettingsDialog study={study} onClose={() => setEditSettings(false)} /> : null}
    </div>
  )
}

function TeamDialog({ study, onClose }: { study: Study; onClose: () => void }) {
  const [rows, setRows] = useState((study.members ?? []).map((m) => ({ user_id: m.user_id, role: m.role })))
  const save = useApiMutation<{ members: typeof rows }>('put', `/studies/${study.id}/members`, { onSuccess: onClose })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title="Study team" description="One role per person. Observers capture; reviewers and approvers sign off." size="lg">
        <div className="flex flex-col gap-2">
          {rows.map((m, i) => (
            <div key={i} className="flex gap-2">
              <UserSelect aria-label="Person" value={m.user_id} onChange={(e) => setRows((r) => r.map((x, j) => (j === i ? { ...x, user_id: e.target.value } : x)))} className="flex-1" />
              <Select aria-label="Role" value={m.role} onChange={(e) => setRows((r) => r.map((x, j) => (j === i ? { ...x, role: e.target.value as StudyRole } : x)))} className="w-56">
                {STUDY_ROLES.map((r) => <option key={r} value={r}>{ROLE_LABEL[r]}</option>)}
              </Select>
              <Button variant="ghost" size="icon" aria-label="Remove" onClick={() => setRows((r) => r.filter((_, j) => j !== i))}><Trash2 /></Button>
            </div>
          ))}
          <Button variant="secondary" size="sm" className="self-start" onClick={() => setRows((r) => [...r, { user_id: '', role: 'observer' }])}><Plus /> Add person</Button>
        </div>
        <div className="mt-5 flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button loading={save.isPending} onClick={() => save.mutate({ members: rows.filter((r) => r.user_id) })}>Save team</Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}

function SettingsDialog({ study, onClose }: { study: Study; onClose: () => void }) {
  const m = useApi<Methodology>(`/methodologies/${study.method}`)
  const s = study.settings as Record<string, unknown>
  const [form, setForm] = useState<SettingsForm>(() => {
    const out = { ...DEFAULT_SETTINGS }
    for (const k of Object.keys(out) as (keyof SettingsForm)[]) {
      if (s[k] !== undefined && s[k] !== null) (out as Record<string, unknown>)[k] = typeof out[k] === 'boolean' ? Boolean(s[k]) : String(s[k])
    }
    return out
  })
  const save = useApiMutation<{ settings: Record<string, unknown> }>('patch', `/studies/${study.id}`, { onSuccess: onClose, success: 'Settings saved; analysis will recompute.' })
  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title="Calculation settings" description="Changing settings recomputes the analysis; existing observations are not changed." size="lg">
        <SettingsFields allowed={m.data?.settings ?? []} value={form} onChange={setForm} />
        <div className="mt-5 flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button loading={save.isPending} disabled={!m.data} onClick={() => save.mutate({ settings: { ...s, ...settingsPayload(m.data?.settings ?? [], form) } })}>Save settings</Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}
