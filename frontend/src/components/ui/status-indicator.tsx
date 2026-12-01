import { AlertTriangle, CheckCircle2, Info, MinusCircle, XCircle } from 'lucide-react'
import { cn } from '@/lib/utils'

export type Status = 'healthy' | 'warning' | 'critical' | 'info' | 'inactive'

const config: Record<Status, { icon: typeof Info; className: string; defaultLabel: string }> = {
  healthy: { icon: CheckCircle2, className: 'text-success', defaultLabel: 'Healthy' },
  warning: { icon: AlertTriangle, className: 'text-warning', defaultLabel: 'Warning' },
  critical: { icon: XCircle, className: 'text-danger', defaultLabel: 'Critical' },
  info: { icon: Info, className: 'text-info', defaultLabel: 'Info' },
  inactive: { icon: MinusCircle, className: 'text-ink-muted', defaultLabel: 'Inactive' },
}

/** Status always carries an icon and a text label — never colour alone (WCAG 1.4.1). */
export function StatusIndicator({ status, label, className }: { status: Status; label?: string; className?: string }) {
  const { icon: Icon, className: tone, defaultLabel } = config[status]
  return (
    <span className={cn('inline-flex items-center gap-1.5 text-sm', className)}>
      <Icon className={cn('size-4 shrink-0', tone)} aria-hidden />
      <span className="text-ink-secondary">{label ?? defaultLabel}</span>
    </span>
  )
}
