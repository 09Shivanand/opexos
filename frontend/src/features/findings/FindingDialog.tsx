import { useState } from 'react'
import { ApiError } from '@/lib/api'
import { useApi, useApiMutation } from '@/lib/hooks'
import type { Finding, Study } from '@/lib/domain'
import { useWsNavigate } from '@/lib/ws'
import { ClassificationSelect } from '@/components/pickers'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Field } from '@/components/ui/field'
import { Input, Select, Textarea } from '@/components/ui/input'
import { FormError } from '@/components/ui/states'
import { metricSuggestions } from './evidence'

/* eslint-disable @typescript-eslint/no-explicit-any */
export function useMetricOptions(study: Study) {
  const kinds = study.method_info?.analyses ?? []
  const get = (k: string) => (kinds.includes(k) ? `/studies/${study.id}/analysis/${k}` : null)
  const time = useApi<any>(get('time'))
  const cycle = useApi<any>(get('cycle'))
  const delays = useApi<any>(get('delays'))
  const value = useApi<any>(get('value'))
  const motion = useApi<any>(get('motion'))
  const sampling = useApi<any>(get('sampling'))
  const process = useApi<any>(get('process'))
  const smed = useApi<any>(get('smed'))
  const line = useApi<any>(get('line-balance'))
  const oee = useApi<any>(get('oee'))
  return metricSuggestions(study.method, { time: time.data, cycle: cycle.data, delays: delays.data, value: value.data, motion: motion.data, sampling: sampling.data, process: process.data, smed: smed.data, 'line-balance': line.data, oee: oee.data })
}

export function FindingDialog({ study, onClose, finding }: { study: Study; onClose: () => void; finding?: Finding }) {
  const navigate = useWsNavigate()
  const options = useMetricOptions(study)
  const [f, setF] = useState({
    title: finding?.title ?? '', description: finding?.description ?? '', category_value_id: finding?.category_value_id ?? '', severity_value_id: finding?.severity_value_id ?? '',
    confidence: finding?.confidence ?? 'medium', root_cause_status: finding?.root_cause_status ?? 'hypothesis', root_cause: finding?.root_cause ?? '',
  })
  const [metric, setMetric] = useState('')
  const save = useApiMutation<Record<string, unknown>, Finding>(finding ? 'patch' : 'post', finding ? `/findings/${finding.id}` : '/findings', {
    silentErrors: true,
    onSuccess: (r) => { onClose(); if (!finding) navigate(`/findings/${r.data.id}`) },
  })
  const err = save.error instanceof ApiError ? save.error : null
  const fe = (k: string) => (err?.code === 'validation_failed' ? err.field(k) : undefined)
  const set = (k: keyof typeof f) => (e: { target: { value: string } }) => setF((s) => ({ ...s, [k]: e.target.value }))

  const submit = () => save.mutate({
    ...(finding ? {} : { study_id: study.id, evidence: metric ? [{ type: 'metric', metric_key: metric }] : [] }),
    ...f, category_value_id: f.category_value_id || null, severity_value_id: f.severity_value_id || null, root_cause: f.root_cause || null,
  })

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent title={finding ? 'Edit finding' : 'New finding'} description="A finding is a statement about the process backed by evidence from this study. It needs a reviewer’s approval before anyone outside the team sees it." size="lg">
        <div className="grid gap-4 sm:grid-cols-2">
          {err && err.code !== 'validation_failed' ? <div className="sm:col-span-2"><FormError error={err} /></div> : null}
          <Field label="Title" error={fe('title')} className="sm:col-span-2"><Input value={f.title} onChange={set('title')} /></Field>
          <Field label="What did you observe?" error={fe('description')} className="sm:col-span-2"><Textarea rows={3} value={f.description} onChange={set('description')} /></Field>
          <Field label="Category" optional><ClassificationSelect scheme="finding_category" value={f.category_value_id} onChange={set('category_value_id')} /></Field>
          <Field label="Severity" optional><ClassificationSelect scheme="severity" value={f.severity_value_id} onChange={set('severity_value_id')} /></Field>
          <Field label="Confidence">
            <Select value={f.confidence ?? 'medium'} onChange={set('confidence')}>
              <option value="low">Low — limited data</option>
              <option value="medium">Medium</option>
              <option value="high">High — clear and repeated</option>
            </Select>
          </Field>
          <Field label="Root cause">
            <Select value={f.root_cause_status} onChange={set('root_cause_status')}>
              <option value="not_started">Not analysed yet</option>
              <option value="hypothesis">Hypothesis</option>
              <option value="investigating">Being investigated</option>
              <option value="confirmed">Confirmed</option>
            </Select>
          </Field>
          <Field label="Root cause (as understood)" optional className="sm:col-span-2"><Textarea rows={2} value={f.root_cause} onChange={set('root_cause')} /></Field>
          {!finding ? (
            <Field label="Key evidence" optional hint="The figure is frozen with the finding, so later data cannot change what was approved." className="sm:col-span-2">
              <Select value={metric} onChange={(e) => setMetric(e.target.value)}>
                <option value="">Add evidence later</option>
                {options.map((o) => <option key={o.key} value={o.key}>{o.label}</option>)}
              </Select>
            </Field>
          ) : null}
        </div>
        <div className="mt-5 flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>Cancel</Button>
          <Button loading={save.isPending} disabled={!f.title || !f.description} onClick={submit}>{finding ? 'Save' : 'Create finding'}</Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}
