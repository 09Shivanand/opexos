import { useState } from 'react'
import { useApi } from '@/lib/hooks'
import type { Project, Study } from '@/lib/domain'
import { Card } from '@/components/ui/card'
import { Field } from '@/components/ui/field'
import { Select } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { EmptyState } from '@/components/ui/states'
import { ReportsPanel } from './ReportsPanel'

export function ReportsPage() {
  const projects = useApi<Project[]>('/projects', { per_page: 100, sort: 'name' })
  const studies = useApi<Study[]>('/studies', { per_page: 100, sort: '-created_at' })
  const [scope, setScope] = useState('')
  const [type, id] = scope.split(':') as ['studies' | 'projects', string]

  return (
    <>
      <PageHeader title="Reports" description="Study and project reports in PDF, Excel and CSV, built from approved results." />
      <Card className="mb-5 p-4">
        <Field label="Report on">
          <Select value={scope} onChange={(e) => setScope(e.target.value)} className="max-w-xl">
            <option value="">Choose a study or project</option>
            <optgroup label="Studies">
              {(studies.data ?? []).map((s) => <option key={s.id} value={`studies:${s.id}`}>{s.code} · {s.name}</option>)}
            </optgroup>
            <optgroup label="Projects">
              {(projects.data ?? []).map((p) => <option key={p.id} value={`projects:${p.id}`}>{p.code} · {p.name}</option>)}
            </optgroup>
          </Select>
        </Field>
      </Card>
      {scope ? <ReportsPanel key={scope} scope={type} scopeId={id} /> : <EmptyState title="Choose what to report on" description="Pick a study or a project to see its reports and generate new ones." />}
    </>
  )
}
