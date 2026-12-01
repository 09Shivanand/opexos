import { ArrowDown, ArrowUp, ArrowUpDown, ChevronLeft, ChevronRight, Columns3, Search } from 'lucide-react'
import { useEffect, useState, type ReactNode } from 'react'
import type { PageMeta } from '@/lib/types'
import { cn } from '@/lib/utils'
import { Button } from './button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuLabel, DropdownMenuTrigger } from './dropdown-menu'
import * as Menu from '@radix-ui/react-dropdown-menu'
import { EmptyState, ErrorState, LoadingState } from './states'

export interface Column<T> {
  id: string
  header: string
  cell: (row: T) => ReactNode
  /** Server sort key; omit for unsortable columns */
  sortKey?: string
  align?: 'left' | 'right'
  /** Numeric columns use tabular figures and right alignment */
  numeric?: boolean
  hideable?: boolean
  defaultHidden?: boolean
  className?: string
}

export interface TableQuery {
  page: number
  perPage: number
  sort: string
  q: string
}

interface DataTableProps<T> {
  columns: Column<T>[]
  rows: T[] | undefined
  meta?: PageMeta
  query: TableQuery
  onQueryChange: (q: TableQuery) => void
  getRowId: (row: T) => string
  isLoading?: boolean
  error?: unknown
  onRetry?: () => void
  searchPlaceholder?: string
  toolbar?: ReactNode
  empty: { title: string; description?: string; action?: ReactNode }
  rowActions?: (row: T) => ReactNode
  onRowClick?: (row: T) => void
  caption: string
}

/** Server-driven table: sorting, search, pagination and column visibility. */
export function DataTable<T>(props: DataTableProps<T>) {
  const { columns, rows, meta, query, onQueryChange, getRowId, isLoading, error, onRetry, toolbar, empty, rowActions, onRowClick, caption } = props
  const [hidden, setHidden] = useState<Set<string>>(() => new Set(columns.filter((c) => c.defaultHidden).map((c) => c.id)))
  const [search, setSearch] = useState(query.q)

  // Debounced search
  useEffect(() => {
    if (search === query.q) return
    const t = window.setTimeout(() => onQueryChange({ ...query, q: search, page: 1 }), 300)
    return () => window.clearTimeout(t)
  }, [search, query, onQueryChange])

  const visible = columns.filter((c) => !hidden.has(c.id))
  const sortField = query.sort.replace(/^-/, '')
  const sortDesc = query.sort.startsWith('-')

  const toggleSort = (key: string) => onQueryChange({ ...query, sort: sortField === key && !sortDesc ? `-${key}` : key, page: 1 })

  return (
    <div className="rounded-lg border border-line bg-surface">
      <div className="flex flex-wrap items-center gap-2 border-b border-line px-3 py-2.5">
        <div className="relative min-w-48 flex-1 sm:max-w-xs">
          <Search className="pointer-events-none absolute left-2.5 top-1/2 size-4 -translate-y-1/2 text-ink-muted" aria-hidden />
          <input
            type="search"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder={props.searchPlaceholder ?? 'Search'}
            aria-label={props.searchPlaceholder ?? 'Search'}
            className="h-8 w-full rounded-md border border-line-strong bg-surface pl-8 pr-2 text-sm text-ink placeholder:text-ink-muted focus-visible:border-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/25"
          />
        </div>
        <div className="ml-auto flex items-center gap-2">
          {toolbar}
          {columns.some((c) => c.hideable) ? (
            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <Button variant="secondary" size="sm" aria-label="Choose columns">
                  <Columns3 /> Columns
                </Button>
              </DropdownMenuTrigger>
              <DropdownMenuContent>
                <DropdownMenuLabel>Visible columns</DropdownMenuLabel>
                {columns
                  .filter((c) => c.hideable)
                  .map((c) => (
                    <Menu.CheckboxItem
                      key={c.id}
                      checked={!hidden.has(c.id)}
                      onCheckedChange={(on) =>
                        setHidden((prev) => {
                          const next = new Set(prev)
                          if (on) next.delete(c.id)
                          else next.add(c.id)
                          return next
                        })
                      }
                      onSelect={(e) => e.preventDefault()}
                      className="flex cursor-default items-center gap-2 rounded-md px-2 py-1.5 text-sm outline-none data-[highlighted]:bg-surface-sunken"
                    >
                      <span className={cn('flex size-4 items-center justify-center rounded-sm border', !hidden.has(c.id) ? 'border-primary bg-primary text-white' : 'border-line-strong')}>
                        {!hidden.has(c.id) ? '✓' : ''}
                      </span>
                      {c.header}
                    </Menu.CheckboxItem>
                  ))}
              </DropdownMenuContent>
            </DropdownMenu>
          ) : null}
        </div>
      </div>

      {error ? (
        <ErrorState error={error} onRetry={onRetry} />
      ) : isLoading && !rows ? (
        <LoadingState />
      ) : rows && rows.length === 0 ? (
        <EmptyState title={query.q ? `No results for “${query.q}”` : empty.title} description={query.q ? 'Try a different search term.' : empty.description} action={query.q ? undefined : empty.action} />
      ) : (
        <div className="max-h-[calc(100vh-18rem)] overflow-auto">
          <table className="w-full border-collapse text-left text-base">
            <caption className="sr-only">{caption}</caption>
            <thead className="sticky top-0 z-10 bg-surface-sunken">
              <tr>
                {visible.map((c) => {
                  const active = c.sortKey && sortField === c.sortKey
                  const SortIcon = active ? (sortDesc ? ArrowDown : ArrowUp) : ArrowUpDown
                  return (
                    <th
                      key={c.id}
                      scope="col"
                      aria-sort={active ? (sortDesc ? 'descending' : 'ascending') : undefined}
                      className={cn('whitespace-nowrap border-b border-line px-3 py-2 text-sm font-medium text-ink-secondary', (c.numeric || c.align === 'right') && 'text-right')}
                    >
                      {c.sortKey ? (
                        <button className="inline-flex items-center gap-1 hover:text-ink" onClick={() => toggleSort(c.sortKey!)}>
                          {c.header}
                          <SortIcon className={cn('size-3.5', !active && 'opacity-40')} aria-hidden />
                        </button>
                      ) : (
                        c.header
                      )}
                    </th>
                  )
                })}
                {rowActions ? (
                  <th scope="col" className="w-12 border-b border-line px-3 py-2">
                    <span className="sr-only">Actions</span>
                  </th>
                ) : null}
              </tr>
            </thead>
            <tbody>
              {rows?.map((row) => (
                <tr
                  key={getRowId(row)}
                  onClick={onRowClick ? () => onRowClick(row) : undefined}
                  className={cn('border-b border-line last:border-0', onRowClick && 'cursor-pointer hover:bg-surface-sunken/60')}
                >
                  {visible.map((c) => (
                    <td key={c.id} className={cn('px-3 py-2 align-middle', (c.numeric || c.align === 'right') && 'text-right', c.numeric && 'tabular', c.className)}>
                      {c.cell(row)}
                    </td>
                  ))}
                  {rowActions ? (
                    <td className="px-3 py-1.5 text-right" onClick={(e) => e.stopPropagation()}>
                      {rowActions(row)}
                    </td>
                  ) : null}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {meta && meta.total > 0 ? (
        <div className="tabular flex flex-wrap items-center justify-between gap-2 border-t border-line px-3 py-2 text-sm text-ink-secondary">
          <span>
            {(meta.page - 1) * meta.per_page + 1}–{Math.min(meta.page * meta.per_page, meta.total)} of {meta.total}
          </span>
          <div className="flex items-center gap-1">
            <Button variant="ghost" size="icon" aria-label="Previous page" disabled={meta.page <= 1} onClick={() => onQueryChange({ ...query, page: query.page - 1 })}>
              <ChevronLeft />
            </Button>
            <span>
              Page {meta.page} of {meta.last_page}
            </span>
            <Button variant="ghost" size="icon" aria-label="Next page" disabled={meta.page >= meta.last_page} onClick={() => onQueryChange({ ...query, page: query.page + 1 })}>
              <ChevronRight />
            </Button>
          </div>
        </div>
      ) : null}
    </div>
  )
}

export function useTableQuery(initial: Partial<TableQuery> = {}) {
  return useState<TableQuery>({ page: 1, perPage: 25, sort: 'name', q: '', ...initial })
}
