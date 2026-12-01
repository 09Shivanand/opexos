import { AlertCircle, type LucideIcon } from 'lucide-react'
import type { ReactNode } from 'react'
import { ApiError } from '@/lib/api'
import { cn } from '@/lib/utils'
import { Button } from './button'

export function Skeleton({ className }: { className?: string }) {
  return <div className={cn('animate-pulse rounded-md bg-surface-sunken', className)} aria-hidden />
}

export function LoadingState({ rows = 5, label = 'Loading' }: { rows?: number; label?: string }) {
  return (
    <div className="space-y-2 p-4" role="status" aria-live="polite">
      <span className="sr-only">{label}…</span>
      {Array.from({ length: rows }, (_, i) => (
        <Skeleton key={i} className="h-8 w-full" />
      ))}
    </div>
  )
}

export function EmptyState({ icon: Icon, title, description, action }: { icon?: LucideIcon; title: string; description?: ReactNode; action?: ReactNode }) {
  return (
    <div className="flex flex-col items-center px-6 py-12 text-center">
      {Icon ? <Icon className="mb-3 size-8 text-ink-muted" aria-hidden /> : null}
      <p className="text-lg font-medium text-ink">{title}</p>
      {description ? <p className="mt-1 max-w-md text-base text-ink-muted">{description}</p> : null}
      {action ? <div className="mt-4">{action}</div> : null}
    </div>
  )
}

export function ErrorState({ error, onRetry }: { error: unknown; onRetry?: () => void }) {
  const message = error instanceof Error ? error.message : 'This information could not be loaded.'
  const requestId = error instanceof ApiError ? error.requestId : null
  return (
    <div className="flex flex-col items-center px-6 py-10 text-center" role="alert">
      <AlertCircle className="mb-3 size-8 text-danger" aria-hidden />
      <p className="text-lg font-medium text-ink">Could not load this view</p>
      <p className="mt-1 max-w-md text-base text-ink-muted">{message}</p>
      {requestId ? <p className="mt-2 text-xs text-ink-muted">Reference: {requestId}</p> : null}
      {onRetry ? (
        <Button variant="secondary" className="mt-4" onClick={onRetry}>
          Try again
        </Button>
      ) : null}
    </div>
  )
}

/** Inline banner for form-level errors (non-field). */
export function FormError({ error }: { error: unknown }) {
  if (!error) return null
  const message = error instanceof Error ? error.message : 'Something went wrong.'
  return (
    <div role="alert" className="mb-4 flex gap-2 rounded-md border border-danger/30 bg-danger-soft px-3 py-2 text-sm text-danger">
      <AlertCircle className="mt-0.5 size-4 shrink-0" aria-hidden />
      <span>{message}</span>
    </div>
  )
}
