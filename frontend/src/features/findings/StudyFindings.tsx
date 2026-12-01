import { Plus } from 'lucide-react'
import { useState } from 'react'
import { useApi } from '@/lib/hooks'
import type { Finding, Study } from '@/lib/domain'
import { usePermission } from '@/hooks/usePermission'
import { Button } from '@/components/ui/button'
import { LoadingState } from '@/components/ui/states'
import { FindingDialog } from './FindingDialog'
import { FindingsList } from './FindingsList'

export function StudyFindings({ study }: { study: Study }) {
  const list = useApi<Finding[]>('/findings', { 'filter[study_id]': study.id, per_page: 100 })
  const canCreate = usePermission('findings.manage') && study.results_visible
  const [open, setOpen] = useState(false)
  return (
    <div className="flex flex-col gap-3">
      {canCreate ? <div className="flex justify-end"><Button onClick={() => setOpen(true)}><Plus /> New finding</Button></div> : null}
      {list.isLoading ? <LoadingState /> : <FindingsList rows={list.data ?? []} empty="No findings yet. Findings are written from the analysis and need evidence." />}
      {open ? <FindingDialog study={study} onClose={() => setOpen(false)} /> : null}
    </div>
  )
}
