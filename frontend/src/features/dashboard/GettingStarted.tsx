import { CheckCircle2, ChevronRight, Circle, X } from 'lucide-react'
import { useState } from 'react'
import { useApi } from '@/lib/hooks'
import { WsLink } from '@/lib/ws'
import { useSessionStore } from '@/stores/session'
import { Button } from '@/components/ui/button'
import { Card, CardHeader } from '@/components/ui/card'

interface Onboarding {
  steps: { key: string; title: string; description: string; path: string; done: boolean }[]
  done: number
  total: number
}

const dismissKey = (tenant?: string) => `opexos.onboarding-hidden.${tenant ?? ''}`

/** Workspace set-up checklist for administrators; each step is checked from real data. */
export function GettingStarted() {
  const tenant = useSessionStore((s) => s.session?.tenant?.slug)
  const [hidden, setHidden] = useState(() => {
    try {
      return window.localStorage.getItem(dismissKey(tenant)) === '1'
    } catch {
      return false
    }
  })
  const q = useApi<Onboarding>(hidden ? null : '/workspace/onboarding')
  if (hidden || !q.data || q.data.done === q.data.total) return null
  const { steps, done, total } = q.data
  const next = steps.find((s) => !s.done)
  const hide = () => {
    try {
      window.localStorage.setItem(dismissKey(tenant), '1')
    } catch {
      /* private mode: hide for this visit only */
    }
    setHidden(true)
  }

  return (
    <Card className="mb-6">
      <CardHeader
        title="Getting started"
        description={`${done} of ${total} done. Each step is checked from what exists in the workspace.`}
        actions={<Button variant="ghost" size="icon" aria-label="Hide getting started" onClick={hide}><X /></Button>}
      />
      <div className="px-4 pt-3">
        <div className="h-1.5 overflow-hidden rounded-full bg-surface-sunken" role="progressbar" aria-label="Set-up progress" aria-valuemin={0} aria-valuemax={total} aria-valuenow={done}>
          <div className="h-full rounded-full bg-success" style={{ width: `${(done / total) * 100}%` }} />
        </div>
      </div>
      <ol className="grid gap-x-6 p-2 sm:grid-cols-2 xl:grid-cols-3">
        {steps.map((s) => (
          <li key={s.key}>
            <WsLink to={s.path} className="group flex items-start gap-2.5 rounded-md p-2 hover:bg-surface-sunken">
              {s.done ? <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-success" aria-label="Done" /> : <Circle className={`mt-0.5 size-4 shrink-0 ${s === next ? 'text-primary' : 'text-ink-muted'}`} aria-label="To do" />}
              <span className="min-w-0 flex-1">
                <span className={`block text-sm font-medium ${s.done ? 'text-ink-secondary line-through decoration-ink-muted/50' : 'text-ink'}`}>{s.title}</span>
                {!s.done ? <span className="block text-xs text-ink-muted">{s.description}</span> : null}
              </span>
              {!s.done ? <ChevronRight className="mt-0.5 size-4 shrink-0 text-ink-muted opacity-0 transition-opacity group-hover:opacity-100" aria-hidden /> : null}
            </WsLink>
          </li>
        ))}
      </ol>
    </Card>
  )
}
