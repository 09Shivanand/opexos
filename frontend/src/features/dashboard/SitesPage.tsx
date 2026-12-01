import { MapPinned } from 'lucide-react'
import { useState } from 'react'
import { useWsNavigate } from '@/lib/ws'
import { OrganizationSelect, treeOrder, useOrganizationsList, useOrgUnits } from '@/components/pickers'
import { Card } from '@/components/ui/card'
import { PageHeader } from '@/components/ui/page-header'
import { EmptyState } from '@/components/ui/states'

export function SitesPage() {
  const orgs = useOrganizationsList()
  const [org, setOrg] = useState('')
  const organizationId = org || orgs.data?.[0]?.id
  const units = useOrgUnits(organizationId)
  const navigate = useWsNavigate()
  const list = treeOrder(units.data ?? []).filter((u) => (u.depth ?? 0) <= 2)
  return (
    <>
      <PageHeader title="Sites" description="Study results, actions and opportunities rolled up for a site, plant or department." />
      <OrganizationSelect value={organizationId ?? ''} onChange={(e) => setOrg(e.target.value)} className="mb-4 h-9 max-w-sm" aria-label="Organization" />
      {list.length ? (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {list.map((u) => (
            <Card key={u.id} className="cursor-pointer p-4 hover:border-line-strong" onClick={() => navigate(`/sites/${u.id}`)}>
              <p className="flex items-center gap-2 font-medium text-ink" style={{ paddingLeft: (u.depth ?? 0) * 12 }}><MapPinned className="size-4 text-primary" /> {u.name}</p>
              <p className="text-xs text-ink-muted" style={{ paddingLeft: (u.depth ?? 0) * 12 + 24 }}>{u.code}{u.level ? ` · ${u.level.name}` : ''}</p>
            </Card>
          ))}
        </div>
      ) : <EmptyState title="No sites yet" description="Map the organization’s hierarchy first." />}
    </>
  )
}
