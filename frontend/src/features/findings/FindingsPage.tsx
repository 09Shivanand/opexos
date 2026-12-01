import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useState } from 'react'
import { api } from '@/lib/api'
import type { Finding } from '@/lib/domain'
import type { PageMeta } from '@/lib/types'
import { FINDING_STATUS } from '@/lib/labels'
import { Button } from '@/components/ui/button'
import { Input, Select } from '@/components/ui/input'
import { PageHeader } from '@/components/ui/page-header'
import { ErrorState, LoadingState } from '@/components/ui/states'
import { FindingsList } from './FindingsList'

export function FindingsPage() {
  const [status, setStatus] = useState('')
  const [origin, setOrigin] = useState('')
  const [q, setQ] = useState('')
  const [page, setPage] = useState(1)
  const list = useQuery({
    queryKey: ['/findings', status, origin, q, page],
    queryFn: async () => {
      const r = await api.get<Finding[]>('/findings', { page, per_page: 25, q, 'filter[status]': status, 'filter[origin]': origin })
      return { rows: r.data, meta: r.meta as unknown as PageMeta }
    },
    placeholderData: keepPreviousData,
  })
  return (
    <>
      <PageHeader title="Findings" description="Evidence-backed statements about how work is done, from every study you can see." />
      <div className="mb-3 flex flex-wrap gap-2">
        <Input type="search" placeholder="Search findings" value={q} onChange={(e) => { setQ(e.target.value); setPage(1) }} className="h-8 w-64 text-sm" aria-label="Search findings" />
        <Select aria-label="Status" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }} className="h-8 w-40 text-sm">
          <option value="">All statuses</option>
          {Object.entries(FINDING_STATUS).map(([k, v]) => <option key={k} value={k}>{v.label}</option>)}
        </Select>
        <Select aria-label="Origin" value={origin} onChange={(e) => { setOrigin(e.target.value); setPage(1) }} className="h-8 w-40 text-sm">
          <option value="">Human and AI</option>
          <option value="human">Written by people</option>
          <option value="ai">AI-drafted</option>
        </Select>
      </div>
      {list.isLoading ? <LoadingState /> : list.error ? <ErrorState error={list.error} onRetry={list.refetch} /> : <FindingsList rows={list.data?.rows ?? []} showStudy />}
      {list.data && list.data.meta.last_page > 1 ? (
        <div className="mt-3 flex justify-end gap-2">
          <Button size="sm" variant="secondary" disabled={page <= 1} onClick={() => setPage((p) => p - 1)}>Previous</Button>
          <Button size="sm" variant="secondary" disabled={page >= list.data.meta.last_page} onClick={() => setPage((p) => p + 1)}>Next</Button>
        </div>
      ) : null}
    </>
  )
}
