import { Check } from 'lucide-react'
import type { StudyStatus } from '@/lib/domain'
import { STUDY_PATH, STUDY_STATUS } from '@/lib/labels'
import { cn } from '@/lib/utils'

/** The study lifecycle as a horizontal stepper; the current status is announced. */
export function LifecycleStepper({ status }: { status: StudyStatus }) {
  if (status === 'cancelled') return <p className="rounded-md bg-danger-soft px-3 py-2 text-sm text-danger">This study was cancelled.</p>
  const current = STUDY_PATH.indexOf(status)
  return (
    // Focusable so keyboard users can scroll it on narrow screens (WCAG 2.1.1).
    <ol aria-label="Study lifecycle" tabIndex={0} className="flex overflow-x-auto rounded-lg border border-line bg-surface focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus">
      {STUDY_PATH.map((s, i) => {
        const done = i < current
        const now = i === current
        return (
          <li key={s} aria-current={now ? 'step' : undefined} title={STUDY_STATUS[s].hint}
            className={cn('flex min-w-28 flex-1 items-center gap-1.5 border-r border-line px-2.5 py-2 text-xs last:border-0', now ? 'bg-primary-soft font-medium text-primary-ink' : done ? 'text-ink' : 'text-ink-muted')}>
            <span className={cn('flex size-4 shrink-0 items-center justify-center rounded-full text-2xs', done ? 'bg-success text-white' : now ? 'bg-primary text-white' : 'bg-surface-sunken')}>
              {done ? <Check className="size-3" /> : i + 1}
            </span>
            <span className="leading-tight">{STUDY_STATUS[s].label}</span>
          </li>
        )
      })}
    </ol>
  )
}
