import { Check, ChevronLeft, ChevronRight, Lock, Plus, Trash2 } from 'lucide-react'
import { useMemo, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { ApiError } from '@/lib/api'
import { useApi, useApiMutation } from '@/lib/hooks'
import { STUDY_ROLES, type Methodology, type Project, type Study, type StudyRole } from '@/lib/domain'
import { METHOD_ICON_HINT, ROLE_LABEL } from '@/lib/labels'
import { useWsNavigate } from '@/lib/ws'
import { useSessionStore } from '@/stores/session'
import { OrgUnitSelect, treeOrder, useProcessNodes, UserSelect } from '@/components/pickers'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Field } from '@/components/ui/field'
import { Input, Select, Textarea } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { DescriptionList, Note } from '@/components/ui/stat'
import { FormError, LoadingState } from '@/components/ui/states'
import { cn } from '@/lib/utils'

const STEPS = ['Methodology', 'Scope', 'Calculation settings', 'Team', 'Review'] as const

interface Member {
  user_id: string
  role: StudyRole
}

export interface SettingsForm {
  rating_method: string
  study_rating: string
  allowance_method: string
  allowance_percent: string
  allowance_seconds: string
  accuracy_target: string
  confidence: string
  demand_per_hour: string
  sampling_interval_seconds: string
  randomised: boolean
  changeovers_per_year: string
  downtime_cost_per_hour: string
  available_minutes_per_period: string
  demand_per_period: string
  precedence_mode: string
  time_basis: string
  ideal_cycle_time_s: string
  ideal_rate_per_hour: string
  oee_target: string
}

export const DEFAULT_SETTINGS: SettingsForm = {
  rating_method: 'per_observation', study_rating: '100', allowance_method: 'percent', allowance_percent: '12', allowance_seconds: '0',
  accuracy_target: '0.05', confidence: '0.95', demand_per_hour: '', sampling_interval_seconds: '300', randomised: true,
  changeovers_per_year: '', downtime_cost_per_hour: '', available_minutes_per_period: '', demand_per_period: '', precedence_mode: 'sequence', time_basis: 'standard',
  ideal_cycle_time_s: '', ideal_rate_per_hour: '', oee_target: '0.85',
}

const numOrNull = (v: string) => (v === '' ? null : Number(v))

/** Only the settings the chosen methodology declares are sent (the server rejects others). */
export function settingsPayload(allowed: string[], s: SettingsForm): Record<string, unknown> {
  const all: Record<string, unknown> = {
    rating_method: s.rating_method,
    study_rating: Number(s.study_rating),
    allowance_method: s.allowance_method,
    allowance_percent: Number(s.allowance_percent),
    allowance_seconds: Number(s.allowance_seconds),
    accuracy_target: Number(s.accuracy_target),
    confidence: Number(s.confidence),
    demand_per_hour: numOrNull(s.demand_per_hour),
    sampling_interval_seconds: Number(s.sampling_interval_seconds),
    randomised: s.randomised,
    changeovers_per_year: numOrNull(s.changeovers_per_year),
    downtime_cost_per_hour: numOrNull(s.downtime_cost_per_hour),
    available_minutes_per_period: numOrNull(s.available_minutes_per_period),
    demand_per_period: numOrNull(s.demand_per_period),
    precedence_mode: s.precedence_mode,
    time_basis: s.time_basis,
    ideal_cycle_time_s: numOrNull(s.ideal_cycle_time_s),
    ideal_rate_per_hour: numOrNull(s.ideal_rate_per_hour),
    oee_target: Number(s.oee_target),
  }
  // Optional numbers are sent as null when cleared so a stored value can be removed.
  const nullable = ['demand_per_hour', 'changeovers_per_year', 'downtime_cost_per_hour', 'available_minutes_per_period', 'demand_per_period', 'ideal_cycle_time_s', 'ideal_rate_per_hour']
  const out: Record<string, unknown> = {}
  for (const k of allowed) if (k in all && (all[k] !== null || nullable.includes(k))) out[k] = all[k]
  return out
}

export function SettingsFields({ allowed, value, onChange }: { allowed: string[]; value: SettingsForm; onChange: (s: SettingsForm) => void }) {
  const has = (k: string) => allowed.includes(k)
  const set = (k: keyof SettingsForm) => (e: { target: { value: string } }) => onChange({ ...value, [k]: e.target.value })
  return (
    <div className="grid gap-4 sm:grid-cols-2">
      {has('rating_method') ? (
        <Field label="Performance rating" hint="How the observed pace is levelled to a normal pace.">
          <Select value={value.rating_method} onChange={set('rating_method')}>
            <option value="per_observation">Rate each observation</option>
            <option value="study_level">One rating for the whole study</option>
            <option value="none">No rating (normal = observed)</option>
          </Select>
        </Field>
      ) : null}
      {has('study_rating') && value.rating_method === 'study_level' ? (
        <Field label="Study rating (%)" hint="100 = normal pace.">
          <Input type="number" min={30} max={200} value={value.study_rating} onChange={set('study_rating')} />
        </Field>
      ) : <div className="hidden sm:block" />}
      {has('allowance_method') ? (
        <Field label="Allowance" hint="Personal, fatigue and delay allowance added to normal time.">
          <Select value={value.allowance_method} onChange={set('allowance_method')}>
            <option value="percent">Percentage of normal time</option>
            <option value="fixed_seconds">Fixed seconds per cycle element</option>
            <option value="none">No allowance</option>
          </Select>
        </Field>
      ) : null}
      {has('allowance_percent') && value.allowance_method === 'percent' ? (
        <Field label="Allowance (%)"><Input type="number" min={0} max={100} step="0.5" value={value.allowance_percent} onChange={set('allowance_percent')} /></Field>
      ) : null}
      {has('allowance_seconds') && value.allowance_method === 'fixed_seconds' ? (
        <Field label="Allowance (seconds)"><Input type="number" min={0} step="0.5" value={value.allowance_seconds} onChange={set('allowance_seconds')} /></Field>
      ) : null}
      {has('allowance_method') && value.allowance_method === 'none' ? <div className="hidden sm:block" /> : null}
      {has('accuracy_target') ? (
        <Field label="Accuracy target" hint="Relative error allowed when deciding if enough data was captured.">
          <Select value={value.accuracy_target} onChange={set('accuracy_target')}>
            <option value="0.02">± 2 %</option>
            <option value="0.05">± 5 %</option>
            <option value="0.1">± 10 %</option>
          </Select>
        </Field>
      ) : null}
      {has('confidence') ? (
        <Field label="Confidence level">
          <Select value={value.confidence} onChange={set('confidence')}>
            <option value="0.9">90 %</option>
            <option value="0.95">95 %</option>
            <option value="0.99">99 %</option>
          </Select>
        </Field>
      ) : null}
      {has('demand_per_hour') ? (
        <Field label="Demand per hour" optional hint="Customer demand, used to test bottlenecks against capacity (takt).">
          <Input type="number" min={0} step="0.1" value={value.demand_per_hour} onChange={set('demand_per_hour')} />
        </Field>
      ) : null}
      {has('sampling_interval_seconds') ? (
        <Field label="Average sampling interval (seconds)" hint="Snapshots are planned about this far apart.">
          <Input type="number" min={30} max={7200} value={value.sampling_interval_seconds} onChange={set('sampling_interval_seconds')} />
        </Field>
      ) : null}
      {has('available_minutes_per_period') ? (
        <Field label="Available time per period (minutes)" optional hint="Working time the line runs in one period (e.g. a shift, net of breaks).">
          <Input type="number" min={1} step="1" value={value.available_minutes_per_period} onChange={set('available_minutes_per_period')} />
        </Field>
      ) : null}
      {has('demand_per_period') ? (
        <Field label="Demand per period (units)" optional hint="Units the customer needs in that period. Takt = available time ÷ demand.">
          <Input type="number" min={0} step="1" value={value.demand_per_period} onChange={set('demand_per_period')} />
        </Field>
      ) : null}
      {has('precedence_mode') ? (
        <Field label="Task order when rebalancing" hint="Which tasks may move ahead of others in the proposed balance.">
          <Select value={value.precedence_mode} onChange={set('precedence_mode')}>
            <option value="sequence">Keep the element order (safe default)</option>
            <option value="free">Any order</option>
            <option value="custom">Custom predecessors</option>
          </Select>
        </Field>
      ) : null}
      {has('time_basis') ? (
        <Field label="Task time used for balancing">
          <Select value={value.time_basis} onChange={set('time_basis')}>
            <option value="standard">Standard time (rated, with allowance)</option>
            <option value="observed">Observed mean</option>
          </Select>
        </Field>
      ) : null}
      {has('ideal_rate_per_hour') ? (
        <Field label="Rated speed (units per hour)" optional hint="The equipment's ideal or nameplate speed — the basis of performance.">
          <Input type="number" min={0} step="1" value={value.ideal_rate_per_hour} onChange={set('ideal_rate_per_hour')} />
        </Field>
      ) : null}
      {has('ideal_cycle_time_s') ? (
        <Field label="Ideal cycle time (seconds per unit)" optional hint="Alternative to the rated speed; used when both are set.">
          <Input type="number" min={0} step="0.001" value={value.ideal_cycle_time_s} onChange={set('ideal_cycle_time_s')} />
        </Field>
      ) : null}
      {has('oee_target') ? (
        <Field label="OEE target">
          <Select value={value.oee_target} onChange={set('oee_target')}>
            {['0.6', '0.65', '0.7', '0.75', '0.8', '0.85', '0.9'].map((v) => <option key={v} value={v}>{Math.round(Number(v) * 100)} %</option>)}
          </Select>
        </Field>
      ) : null}
      {has('changeovers_per_year') ? (
        <Field label="Changeovers per year" optional hint="Turns the time saved per changeover into machine hours a year.">
          <Input type="number" min={0} step="1" value={value.changeovers_per_year} onChange={set('changeovers_per_year')} />
        </Field>
      ) : null}
      {has('downtime_cost_per_hour') ? (
        <Field label="Value of one machine hour" optional hint="Contribution or cost of an hour of downtime, in your currency.">
          <Input type="number" min={0} step="1" value={value.downtime_cost_per_hour} onChange={set('downtime_cost_per_hour')} />
        </Field>
      ) : null}
      {has('randomised') ? (
        <label className="flex items-center gap-2 self-end text-sm text-ink">
          <input type="checkbox" checked={value.randomised} onChange={(e) => onChange({ ...value, randomised: e.target.checked })} className="size-4" />
          Randomise snapshot times (recommended — avoids bias from regular routines)
        </label>
      ) : null}
    </div>
  )
}

export function StudyWizard() {
  const [params] = useSearchParams()
  const navigate = useWsNavigate()
  const me = useSessionStore((s) => s.session?.user)
  const methodologies = useApi<Methodology[]>('/methodologies')
  const projects = useApi<Project[]>('/projects', { per_page: 100, sort: 'name' })
  const [step, setStep] = useState(0)
  const [method, setMethod] = useState<Methodology | null>(null)
  const [f, setF] = useState({
    project_id: params.get('project') ?? '', code: '', name: '', org_unit_id: '', process_node_id: '', objective: '', scope: '', starts_on: '', ends_on: '', planned_observation_count: '100',
  })
  const [settings, setSettings] = useState<SettingsForm>(DEFAULT_SETTINGS)
  const [members, setMembers] = useState<Member[]>(() => (me ? [{ user_id: me.id, role: 'lead' }] : []))
  const project = projects.data?.find((p) => p.id === f.project_id)
  const nodes = useProcessNodes(project?.organization_id)
  const create = useApiMutation<Record<string, unknown>, Study>('post', '/studies', {
    silentErrors: true,
    onSuccess: (r) => navigate(r.data.method === 'process' ? `/studies/${r.data.id}/map` : `/studies/${r.data.id}`),
  })
  const err = create.error instanceof ApiError ? create.error : null

  const grouped = useMemo(() => {
    const g = new Map<string, Methodology[]>()
    for (const m of methodologies.data ?? []) g.set(m.category, [...(g.get(m.category) ?? []), m])
    return [...g.entries()].sort(([, a], [, b]) => Number(b.some((m) => m.status === 'live')) - Number(a.some((m) => m.status === 'live')))
  }, [methodologies.data])

  if (methodologies.isLoading) return <LoadingState />

  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((s) => ({ ...s, [k]: e.target.value }))
  const isProcess = method?.key === 'process'
  const scopeOk = !!(f.project_id && f.code && f.name && f.org_unit_id && (isProcess || f.process_node_id))
  const canNext = step === 0 ? !!method : step === 1 ? scopeOk : step === 3 ? members.length > 0 : true

  const submit = () =>
    create.mutate({
      project_id: f.project_id, code: f.code, name: f.name, method: method!.key, org_unit_id: f.org_unit_id,
      process_node_id: isProcess ? null : f.process_node_id || null, objective: f.objective || null, scope: f.scope || null,
      starts_on: f.starts_on || null, ends_on: f.ends_on || null, planned_observation_count: Number(f.planned_observation_count) || 0,
      settings: settingsPayload(method!.settings ?? [], settings), members: members.filter((m) => m.user_id),
    })

  return (
    <>
      <PageHeader crumbs={[{ label: 'Studies', to: '/studies' }, { label: 'New study' }]} title="Plan a study" description="Choose how you will measure, what you will observe, and who is on the team." />
      <ol className="mb-6 flex flex-wrap gap-2" aria-label="Steps">
        {STEPS.map((s, i) => (
          <li key={s} aria-current={i === step ? 'step' : undefined} className={cn('flex items-center gap-2 rounded-full border px-3 py-1 text-sm', i === step ? 'border-primary bg-primary-soft text-primary-ink' : i < step ? 'border-line text-ink' : 'border-line text-ink-muted')}>
            <span className={cn('flex size-5 items-center justify-center rounded-full text-2xs', i < step ? 'bg-success text-white' : 'bg-surface-sunken')}>{i < step ? <Check className="size-3" /> : i + 1}</span>
            {s}
          </li>
        ))}
      </ol>

      {step === 0 ? (
        <div className="flex flex-col gap-6">
          {grouped.map(([category, list]) => (
            <section key={category}>
              <h2 className="mb-2 text-sm font-semibold text-ink-secondary">{category}</h2>
              <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                {list.map((m) => {
                  const live = m.status === 'live'
                  const selected = method?.key === m.key
                  return (
                    <button
                      key={m.key}
                      type="button"
                      disabled={!live}
                      onClick={() => setMethod(m)}
                      aria-pressed={selected}
                      className={cn(
                        'flex flex-col items-start gap-1.5 rounded-lg border bg-surface p-4 text-left transition-colors',
                        selected ? 'border-primary ring-2 ring-primary/30' : 'border-line hover:border-line-strong',
                        !live && 'cursor-not-allowed bg-surface-sunken opacity-70',
                      )}
                    >
                      <span className="flex w-full items-center justify-between gap-2">
                        <span className="font-medium text-ink">{m.name}</span>
                        {live ? <Badge tone="primary">{m.code}</Badge> : <Badge><Lock className="size-3" /> Planned</Badge>}
                      </span>
                      <span className="text-sm text-ink-secondary">{m.description}</span>
                      {live && METHOD_ICON_HINT[m.key] ? <span className="text-xs text-ink-muted">{METHOD_ICON_HINT[m.key]}</span> : null}
                    </button>
                  )
                })}
              </div>
            </section>
          ))}
        </div>
      ) : null}

      {step === 1 ? (
        <Card className="grid gap-4 p-5 sm:grid-cols-2">
          <Field label="Project" className="sm:col-span-2">
            <Select value={f.project_id} onChange={(e) => setF((s) => ({ ...s, project_id: e.target.value, org_unit_id: '', process_node_id: '' }))}>
              <option value="">Choose a project</option>
              {(projects.data ?? []).filter((p) => !['completed', 'cancelled'].includes(p.status)).map((p) => <option key={p.id} value={p.id}>{p.code} · {p.name}</option>)}
            </Select>
          </Field>
          <Field label="Study code" hint="Unique in the project, e.g. TS-01"><Input value={f.code} onChange={set('code')} /></Field>
          <Field label="Study name"><Input value={f.name} onChange={set('name')} /></Field>
          <Field label="Where is it observed?" hint="The site, line, department or unit.">
            <OrgUnitSelect organizationId={project?.organization_id} value={f.org_unit_id} onChange={set('org_unit_id')} />
          </Field>
          {isProcess ? (
            <Note className="self-end">Process studies observe the steps of a process map. You will draw it right after creating the study.</Note>
          ) : (
            <Field label="Process scope" hint="The operation whose elements will be timed.">
              <Select value={f.process_node_id} onChange={set('process_node_id')} disabled={!project}>
                <option value="">Choose from the process library</option>
                {treeOrder(nodes.data ?? []).map((n) => <option key={n.id} value={n.id}>{'  '.repeat(n.depth ?? 0)}{n.code} · {n.name}</option>)}
              </Select>
            </Field>
          )}
          <Field label="Objective" optional className="sm:col-span-2"><Textarea rows={2} value={f.objective} onChange={set('objective')} /></Field>
          <Field label="Scope and boundaries" optional className="sm:col-span-2"><Textarea rows={2} value={f.scope} onChange={set('scope')} /></Field>
          <Field label="Starts" optional><Input type="date" value={f.starts_on} onChange={set('starts_on')} /></Field>
          <Field label="Ends" optional><Input type="date" value={f.ends_on} onChange={set('ends_on')} /></Field>
          <Field label={method?.key === 'work_sampling' ? 'Planned snapshots' : 'Planned observations'}><Input type="number" min={0} value={f.planned_observation_count} onChange={set('planned_observation_count')} /></Field>
        </Card>
      ) : null}

      {step === 2 && method ? (
        <Card className="p-5">
          <p className="mb-4 text-sm text-ink-secondary">Settings for a {method.name}. They can be changed until results are signed off; every report states the values used.</p>
          <SettingsFields allowed={method.settings ?? []} value={settings} onChange={setSettings} />
        </Card>
      ) : null}

      {step === 3 ? (
        <Card className="p-5">
          <p className="mb-4 text-sm text-ink-secondary">Observers capture data; reviewers and approvers sign off results. Customer representatives see results once the study is in review.</p>
          <div className="flex flex-col gap-2">
            {members.map((m, i) => (
              <div key={i} className="flex flex-wrap items-center gap-2">
                <UserSelect aria-label="Person" value={m.user_id} onChange={(e) => setMembers((ms) => ms.map((x, j) => (j === i ? { ...x, user_id: e.target.value } : x)))} className="min-w-64 flex-1" />
                <Select aria-label="Role" value={m.role} onChange={(e) => setMembers((ms) => ms.map((x, j) => (j === i ? { ...x, role: e.target.value as StudyRole } : x)))} className="w-60">
                  {STUDY_ROLES.map((r) => <option key={r} value={r}>{ROLE_LABEL[r]}</option>)}
                </Select>
                <Button variant="ghost" size="icon" aria-label="Remove" onClick={() => setMembers((ms) => ms.filter((_, j) => j !== i))}><Trash2 /></Button>
              </div>
            ))}
          </div>
          <Button variant="secondary" size="sm" className="mt-3" onClick={() => setMembers((ms) => [...ms, { user_id: '', role: 'observer' }])}><Plus /> Add person</Button>
          {!members.some((m) => m.role === 'observer') ? <Note tone="warning" className="mt-4">Add at least one observer before the study can start collecting data.</Note> : null}
        </Card>
      ) : null}

      {step === 4 && method ? (
        <Card className="p-5">
          {err ? <div className="mb-4"><FormError error={err} /></div> : null}
          <DescriptionList items={[
            { term: 'Methodology', detail: `${method.name} (${method.code})` },
            { term: 'Project', detail: project?.name },
            { term: 'Study', detail: `${f.code} · ${f.name}` },
            { term: 'Process scope', detail: isProcess ? 'Process map (drawn next)' : treeOrder(nodes.data ?? []).find((n) => n.id === f.process_node_id)?.name },
            { term: 'Planned', detail: f.planned_observation_count },
            { term: 'Team', detail: members.filter((m) => m.user_id).map((m) => ROLE_LABEL[m.role]).join(', ') },
          ]} />
        </Card>
      ) : null}

      <div className="mt-6 flex justify-between">
        <Button variant="secondary" disabled={step === 0} onClick={() => setStep((s) => s - 1)}><ChevronLeft /> Back</Button>
        {step < STEPS.length - 1 ? (
          <Button disabled={!canNext} onClick={() => setStep((s) => s + 1)}>Continue <ChevronRight /></Button>
        ) : (
          <Button loading={create.isPending} onClick={submit}>Create study</Button>
        )}
      </div>
    </>
  )
}
