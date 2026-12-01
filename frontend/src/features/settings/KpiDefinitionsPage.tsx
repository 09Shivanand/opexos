import { Plus } from 'lucide-react'
import { useEffect, useState } from 'react'
import { api } from '@/lib/api'
import { useApi, useApiMutation } from '@/lib/hooks'
import type { KpiValue, Study } from '@/lib/domain'
import { formatValue } from '@/lib/labels'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Field } from '@/components/ui/field'
import { Input, Select, Textarea } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { Note } from '@/components/ui/stat'
import { SimpleTable } from '@/components/ui/table'

type Definition = KpiValue['definition'] & { active: boolean; aggregation: string; template_key: string | null; is_customised: boolean; data_source: string | null }
interface Language { variables: { name: string; description: string }[]; series: { name: string; description: string }[]; functions: { name: string; min_args: number; max_args: number }[] }

const METHODS = [['time', 'Time'], ['motion', 'Motion'], ['time_motion', 'Time & motion'], ['work_sampling', 'Work sampling'], ['process', 'Process'], ['smed', 'SMED'], ['line_balancing', 'Line balancing'], ['oee', 'OEE']]

export function KpiDefinitionsPage() {
  const list = useApi<Definition[]>('/kpi-definitions', { per_page: 100 })
  const [editing, setEditing] = useState<Definition | 'new' | null>(null)
  return (
    <>
      <PageHeader crumbs={[{ label: 'Configuration' }, { label: 'KPI definitions' }]} title="KPI definitions" description="KPIs are formulas over the study data. Each one says which methodologies it applies to, so a process study never shows a cycle-time KPI." actions={<Button onClick={() => setEditing('new')}><Plus /> New KPI</Button>} />
      <SimpleTable caption="KPI definitions" rows={list.data ?? []} getKey={(d) => d.id} onRowClick={(d) => setEditing(d)} columns={[
        { header: 'KPI', cell: (d) => <div><p className="font-medium text-ink">{d.name}</p><p className="text-xs text-ink-muted">{d.code}</p></div> },
        { header: 'Formula', cell: (d) => <code className="rounded bg-surface-sunken px-1.5 py-0.5 text-xs">{d.formula}</code> },
        { header: 'Applies to', cell: (d) => <span className="text-xs text-ink-secondary">{d.methodologies?.length ? d.methodologies.map((m) => METHODS.find(([k]) => k === m)?.[1] ?? m).join(', ') : 'All methodologies'}</span> },
        { header: 'Unit', cell: (d) => d.unit ?? '—' },
        { header: 'Source', cell: (d) => (d.template_key ? <Badge>{d.is_customised ? 'Template, customised' : 'Template'}</Badge> : <Badge tone="primary">Custom</Badge>) },
        { header: 'Active', cell: (d) => (d.active ? 'Yes' : 'No') },
      ]} />
      {editing ? <KpiDialog def={editing === 'new' ? null : editing} onClose={() => setEditing(null)} /> : null}
    </>
  )
}

function KpiDialog({ def, onClose }: { def: Definition | null; onClose: () => void }) {
  const language = useApi<Language>('/kpi-language')
  const studies = useApi<Study[]>('/studies', { per_page: 100, sort: '-created_at' })
  const [f, setF] = useState({
    code: def?.code ?? '', name: def?.name ?? '', description: def?.description ?? '', unit: def?.unit ?? '', formula: def?.formula ?? '',
    direction: def?.direction ?? 'lower_is_better', target: def?.target?.toString() ?? '', warning: def?.warning?.toString() ?? '', critical: def?.critical?.toString() ?? '',
    display_format: def?.display_format ?? 'number:1', methodologies: def?.methodologies ?? [], active: def?.active ?? true,
  })
  const [lastCheck, setCheck] = useState<{ valid: boolean; error: string | null } | null>(null)
  const [previewStudy, setPreviewStudy] = useState('')
  const [preview, setPreview] = useState<string | null>(null)
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((s) => ({ ...s, [k]: e.target.value }))
  const check = f.formula ? lastCheck : null

  useEffect(() => {
    if (!f.formula) return
    const t = window.setTimeout(async () => {
      const { data } = await api.post<{ valid: boolean; error: string | null }>('/kpi-definitions/validate', { formula: f.formula })
      setCheck(data)
    }, 400)
    return () => window.clearTimeout(t)
  }, [f.formula])

  const runPreview = async () => {
    try {
      const { data } = await api.post<{ value: number | null; inputs: Record<string, number> }>('/kpi-definitions/preview', { formula: f.formula, study_id: previewStudy })
      setPreview(`${formatValue(data.value, f.display_format, f.unit)} — from ${Object.entries(data.inputs).map(([k, v]) => `${k} = ${typeof v === 'number' ? v.toFixed(2) : v}`).join(', ')}`)
    } catch (e) {
      setPreview((e as Error).message)
    }
  }
  const num = (v: string) => (v === '' ? null : Number(v))
  const save = useApiMutation<Record<string, unknown>>(def ? 'patch' : 'post', def ? `/kpi-definitions/${def.id}` : '/kpi-definitions', { invalidate: ['/kpi-definitions'], onSuccess: onClose })

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title={def ? `Edit ${def.name}` : 'New KPI'} size="lg">
        <div className="grid gap-4 sm:grid-cols-2">
          <Field label="Name"><Input value={f.name} onChange={set('name')} /></Field>
          <Field label="Code" hint="lower_case, unique"><Input value={f.code} onChange={set('code')} disabled={!!def} /></Field>
          <Field label="Formula" className="sm:col-span-2" error={check && !check.valid ? check.error ?? 'Invalid formula' : undefined} hint={check?.valid ? 'Formula is valid.' : 'Use variables and functions from the list below, e.g. ratio(nva_time, observed_time) * 100'}>
            <Textarea rows={2} value={f.formula} onChange={set('formula')} className="font-mono text-sm" />
          </Field>
          <details className="sm:col-span-2 text-xs text-ink-secondary">
            <summary className="cursor-pointer text-primary">Variables and functions</summary>
            <ul className="mt-2 grid max-h-48 gap-1 overflow-y-auto sm:grid-cols-2">
              {(language.data?.variables ?? []).map((v) => <li key={v.name}><code className="text-ink">{v.name}</code> — {v.description}</li>)}
              {(language.data?.functions ?? []).map((v) => <li key={v.name}><code className="text-ink">{v.name}()</code></li>)}
            </ul>
          </details>
          <Field label="Unit" optional><Input value={f.unit} onChange={set('unit')} /></Field>
          <Field label="Display"><Select value={f.display_format} onChange={set('display_format')}><option value="number:0">Whole number</option><option value="number:1">1 decimal</option><option value="number:2">2 decimals</option><option value="duration">Duration</option><option value="percent:1">Percent</option></Select></Field>
          <Field label="Better when"><Select value={f.direction} onChange={set('direction')}><option value="lower_is_better">Lower</option><option value="higher_is_better">Higher</option><option value="target_band">Close to target</option></Select></Field>
          <Field label="Target" optional><Input type="number" value={f.target} onChange={set('target')} /></Field>
          <Field label="Warning at" optional><Input type="number" value={f.warning} onChange={set('warning')} /></Field>
          <Field label="Critical at" optional><Input type="number" value={f.critical} onChange={set('critical')} /></Field>
          <fieldset className="sm:col-span-2">
            <legend className="mb-1 text-sm font-medium text-ink">Applies to methodologies <span className="font-normal text-ink-muted">(none ticked = all)</span></legend>
            <div className="flex flex-wrap gap-3">
              {METHODS.map(([k = '', label]) => (
                <label key={k} className="flex items-center gap-1.5 text-sm"><input type="checkbox" className="size-4" checked={f.methodologies.includes(k)} onChange={(e) => setF((s) => ({ ...s, methodologies: e.target.checked ? [...s.methodologies, k] : s.methodologies.filter((m) => m !== k) }))} />{label}</label>
              ))}
            </div>
          </fieldset>
          <Field label="Description" optional className="sm:col-span-2"><Input value={f.description} onChange={set('description')} /></Field>
        </div>
        <Card className="mt-4">
          <CardHeader title="Test on a study" />
          <div className="flex flex-wrap gap-2 p-3">
            <Select aria-label="Study" value={previewStudy} onChange={(e) => setPreviewStudy(e.target.value)} className="h-8 flex-1 text-sm">
              <option value="">Choose a study</option>
              {(studies.data ?? []).filter((s) => s.results_visible).map((s) => <option key={s.id} value={s.id}>{s.code} · {s.name}</option>)}
            </Select>
            <Button size="sm" variant="secondary" disabled={!previewStudy || !check?.valid} onClick={runPreview}>Calculate</Button>
          </div>
          {preview ? <Note className="m-3 mt-0">{preview}</Note> : null}
        </Card>
        <div className="mt-5 flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button disabled={!check?.valid || !f.name || !f.code} loading={save.isPending} onClick={() => save.mutate({
            ...(def ? {} : { code: f.code }), name: f.name, description: f.description || null, unit: f.unit || null, formula: f.formula, direction: f.direction,
            target: num(f.target), warning: num(f.warning), critical: num(f.critical), display_format: f.display_format, methodologies: f.methodologies, active: f.active,
          })}>Save KPI</Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}
