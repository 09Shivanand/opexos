import { useId, useRef, type KeyboardEvent, type ReactNode } from 'react'
import { cn } from '@/lib/utils'

export interface TabItem {
  id: string
  label: ReactNode
  count?: number
  disabled?: boolean
}

/** Accessible tab list (arrow keys move between tabs). Content is rendered by the caller. */
export function Tabs({ items, value, onChange, className, label }: { items: TabItem[]; value: string; onChange: (id: string) => void; className?: string; label: string }) {
  const id = useId()
  const refs = useRef<(HTMLButtonElement | null)[]>([])
  const enabled = items.filter((i) => !i.disabled)

  const onKey = (e: KeyboardEvent) => {
    if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) return
    e.preventDefault()
    const idx = enabled.findIndex((i) => i.id === value)
    const next = e.key === 'Home' ? 0 : e.key === 'End' ? enabled.length - 1 : (idx + (e.key === 'ArrowRight' ? 1 : -1) + enabled.length) % enabled.length
    const target = enabled[next]
    if (!target) return
    onChange(target.id)
    refs.current[items.indexOf(target)]?.focus()
  }

  return (
    <div role="tablist" aria-label={label} onKeyDown={onKey} className={cn('flex gap-1 overflow-x-auto border-b border-line', className)}>
      {items.map((t, i) => {
        const active = t.id === value
        return (
          <button
            key={t.id}
            ref={(el) => { refs.current[i] = el }}
            role="tab"
            id={`${id}-${t.id}`}
            aria-selected={active}
            tabIndex={active ? 0 : -1}
            disabled={t.disabled}
            onClick={() => onChange(t.id)}
            className={cn(
              '-mb-px inline-flex h-9 shrink-0 items-center gap-1.5 border-b-2 px-3 text-sm font-medium whitespace-nowrap transition-colors disabled:opacity-40',
              active ? 'border-primary text-primary-ink' : 'border-transparent text-ink-secondary hover:text-ink',
            )}
          >
            {t.label}
            {t.count !== undefined ? <span className="tabular rounded-full bg-surface-sunken px-1.5 text-2xs text-ink-muted">{t.count}</span> : null}
          </button>
        )
      })}
    </div>
  )
}
