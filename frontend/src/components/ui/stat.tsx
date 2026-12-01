import type { ReactNode } from 'react'
import { cn } from '@/lib/utils'

export function Stat({ label, value, hint, tone, className }: { label: ReactNode; value: ReactNode; hint?: ReactNode; tone?: 'danger' | 'warning' | 'success'; className?: string }) {
  return (
    <div className={cn('rounded-lg border border-line bg-surface px-4 py-3', className)}>
      <p className="text-xs text-ink-secondary">{label}</p>
      <p className={cn('tabular mt-1 text-xl font-semibold tracking-tight text-ink', tone === 'danger' && 'text-danger', tone === 'warning' && 'text-warning', tone === 'success' && 'text-success')}>{value}</p>
      {hint ? <p className="mt-0.5 text-xs text-ink-muted">{hint}</p> : null}
    </div>
  )
}

export function StatGrid({ children, className }: { children: ReactNode; className?: string }) {
  return <div className={cn('grid gap-3 sm:grid-cols-2 lg:grid-cols-4', className)}>{children}</div>
}

/** Short explanatory note, e.g. how a figure is calculated or what a label means. */
export function Note({ children, tone = 'neutral', className }: { children: ReactNode; tone?: 'neutral' | 'intel' | 'warning'; className?: string }) {
  return (
    <p className={cn('rounded-md px-3 py-2 text-sm', tone === 'intel' && 'bg-intel-soft text-intel', tone === 'warning' && 'bg-warning-soft text-warning', tone === 'neutral' && 'bg-surface-sunken text-ink-secondary', className)}>
      {children}
    </p>
  )
}

export function DescriptionList({ items, className }: { items: { term: ReactNode; detail: ReactNode }[]; className?: string }) {
  return (
    <dl className={cn('grid gap-x-6 gap-y-3 sm:grid-cols-2', className)}>
      {items.map((it, i) => (
        <div key={i}>
          <dt className="text-xs text-ink-muted">{it.term}</dt>
          <dd className="mt-0.5 text-sm text-ink">{it.detail ?? '—'}</dd>
        </div>
      ))}
    </dl>
  )
}
