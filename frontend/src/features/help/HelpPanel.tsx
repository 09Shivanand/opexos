import { CircleHelp } from 'lucide-react'
import { useState } from 'react'
import { useLocation } from 'react-router-dom'
import { useSessionStore } from '@/stores/session'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { cn } from '@/lib/utils'
import { GUIDES, guideFor, type Guide } from './guides'

/** Help button for the top bar: opens the guide that fits the current page and role. */
export function HelpButton() {
  const [open, setOpen] = useState(false)
  return (
    <>
      <Button variant="ghost" size="sm" onClick={() => setOpen(true)} aria-label="Help"><CircleHelp /> <span className="hidden sm:inline">Help</span></Button>
      <Dialog open={open} onOpenChange={setOpen}>{open ? <HelpContent /> : null}</Dialog>
    </>
  )
}

function HelpContent() {
  const { pathname } = useLocation()
  // Select the stored array (stable reference); derive keys outside the selector.
  const assignments = useSessionStore((s) => s.session?.user.roles)
  const [id, setId] = useState<Guide['id']>(() => guideFor(pathname, (assignments ?? []).map((r) => r.key)))
  const guide = GUIDES.find((g) => g.id === id) ?? GUIDES[0]!

  return (
    <DialogContent variant="drawer" title="Help" description="Short guides for the work you do in OpExOS.">
      <div className="flex flex-col gap-5">
        <div role="tablist" aria-label="Guides" className="flex flex-wrap gap-1.5">
          {GUIDES.map((g) => (
            <button key={g.id} role="tab" aria-selected={g.id === id} onClick={() => setId(g.id)}
              className={cn('rounded-full border px-3 py-1 text-sm transition-colors', g.id === id ? 'border-primary bg-primary-soft font-medium text-primary-ink' : 'border-line text-ink-secondary hover:border-line-strong hover:text-ink')}>
              {g.title}
            </button>
          ))}
        </div>
        <article role="tabpanel" aria-label={guide.title}>
          <p className="text-xs font-medium uppercase tracking-wide text-ink-muted">{guide.audience}</p>
          <h3 className="mt-1 text-lg font-semibold text-ink">{guide.title}</h3>
          {guide.sections.map((s) => (
            <section key={s.heading} className="mt-5">
              <h4 className="text-sm font-semibold text-ink">{s.heading}</h4>
              <ol className="mt-2 flex flex-col gap-2">
                {s.steps.map((step, i) => (
                  <li key={i} className="flex gap-2.5 text-sm leading-relaxed text-ink-secondary">
                    <span className="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-surface-sunken text-2xs font-semibold text-ink-secondary">{i + 1}</span>
                    <span>{step}</span>
                  </li>
                ))}
              </ol>
            </section>
          ))}
        </article>
      </div>
    </DialogContent>
  )
}
