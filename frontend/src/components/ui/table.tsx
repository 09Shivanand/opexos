import type { ReactNode } from 'react'
import { cn } from '@/lib/utils'

export interface SimpleColumn<T> {
  header: ReactNode
  cell: (row: T, index: number) => ReactNode
  numeric?: boolean
  className?: string
}

/** Client-side table for analysis results and short lists. */
export function SimpleTable<T>({ columns, rows, caption, getKey, empty = 'Nothing to show yet.', dense, onRowClick }: {
  columns: SimpleColumn<T>[]
  rows: T[]
  caption: string
  getKey: (row: T, index: number) => string
  empty?: string
  dense?: boolean
  onRowClick?: (row: T) => void
}) {
  return (
    <div className="overflow-x-auto rounded-lg border border-line bg-surface">
      <table className="w-full border-collapse text-sm">
        <caption className="sr-only">{caption}</caption>
        <thead>
          <tr className="border-b border-line bg-surface-sunken text-left text-xs font-medium text-ink-secondary">
            {columns.map((c, i) => (
              <th key={i} scope="col" className={cn('px-3 font-medium', dense ? 'py-1.5' : 'py-2', c.numeric && 'text-right', c.className)}>
                {c.header}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.length === 0 ? (
            <tr>
              <td colSpan={columns.length} className="px-3 py-6 text-center text-ink-muted">{empty}</td>
            </tr>
          ) : (
            rows.map((r, ri) => (
              <tr
                key={getKey(r, ri)}
                onClick={onRowClick ? () => onRowClick(r) : undefined}
                className={cn('border-b border-line last:border-0', onRowClick && 'cursor-pointer hover:bg-surface-sunken')}
              >
                {columns.map((c, ci) => (
                  <td key={ci} className={cn('px-3 align-top text-ink', dense ? 'py-1.5' : 'py-2', c.numeric && 'tabular text-right', c.className)}>
                    {c.cell(r, ri)}
                  </td>
                ))}
              </tr>
            ))
          )}
        </tbody>
      </table>
    </div>
  )
}
