import { ArrowDownRight, ArrowUpRight, Minus } from 'lucide-react'
import type { ReactNode } from 'react'
import { cn } from '@/lib/utils'
import { StatusIndicator, type Status } from './status-indicator'

export interface KpiCardProps {
  name: string
  value: string
  unit?: string
  /** Optional target, rendered as "Target: 10.0 min" */
  target?: string
  /** Signed variance against target, e.g. "+2.4 min" */
  variance?: string
  /** Trend percentage; direction is shown with an icon and words, not colour alone */
  trend?: { direction: 'up' | 'down' | 'flat'; label: string }
  status?: Status
  statusLabel?: string
  footer?: ReactNode
  className?: string
}

/** KPI card per docs/ux/design-system.md §KPI cards. */
export function KpiCard({ name, value, unit, target, variance, trend, status, statusLabel, footer, className }: KpiCardProps) {
  const TrendIcon = trend?.direction === 'up' ? ArrowUpRight : trend?.direction === 'down' ? ArrowDownRight : Minus
  return (
    <div className={cn('rounded-lg border border-line bg-surface p-4', className)}>
      <p className="text-sm text-ink-secondary">{name}</p>
      <p className="mt-1.5 flex items-baseline gap-1.5">
        <span className="tabular text-display font-semibold tracking-tight text-ink">{value}</span>
        {unit ? <span className="text-base text-ink-muted">{unit}</span> : null}
      </p>
      {target || variance || trend ? (
        <div className="tabular mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-ink-secondary">
          {target ? <span>Target: {target}</span> : null}
          {variance ? <span>{variance}</span> : null}
          {trend ? (
            <span className="inline-flex items-center gap-0.5">
              <TrendIcon className="size-3.5" aria-hidden />
              <span>
                <span className="sr-only">{trend.direction === 'up' ? 'Up ' : trend.direction === 'down' ? 'Down ' : 'Unchanged '}</span>
                {trend.label}
              </span>
            </span>
          ) : null}
        </div>
      ) : null}
      {status ? <StatusIndicator status={status} label={statusLabel} className="mt-3" /> : null}
      {footer ? <div className="mt-3 border-t border-line pt-3 text-sm text-ink-muted">{footer}</div> : null}
    </div>
  )
}
