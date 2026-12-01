import { ChevronRight, MoreHorizontal, Plus } from 'lucide-react'
import { useState, type KeyboardEvent } from 'react'
import type { OrgUnit } from '@/lib/types'
import { cn } from '@/lib/utils'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import type { TreeNode } from './tree'

interface Props {
  nodes: TreeNode[]
  selectedId: string | null
  onSelect: (u: OrgUnit) => void
  canManage: boolean
  onAddChild: (u: OrgUnit) => void
  onEdit: (u: OrgUnit) => void
  onDelete: (u: OrgUnit) => void
  /** Force-expand everything (used while filtering) */
  expandAll?: boolean
}

/**
 * The hierarchy as the customer configured it. Each row carries its level name on a rail,
 * so a mill reads "Mill › Machine › Machine section" and an automotive plant
 * "Plant › Shop › Line › Station" — same engine, different configuration.
 */
export function HierarchyTree({ nodes, expandAll, ...rest }: Props) {
  const [collapsed, setCollapsed] = useState<Set<string>>(new Set())
  const toggle = (id: string) =>
    setCollapsed((prev) => {
      const next = new Set(prev)
      if (next.has(id)) next.delete(id)
      else next.add(id)
      return next
    })

  return (
    <ul role="tree" aria-label="Organization hierarchy" className="py-1">
      {nodes.map((n) => (
        <Row key={n.unit.id} node={n} level={1} collapsed={expandAll ? new Set() : collapsed} toggle={toggle} {...rest} />
      ))}
    </ul>
  )
}

function Row({ node, level, collapsed, toggle, selectedId, onSelect, canManage, onAddChild, onEdit, onDelete }: Omit<Props, 'nodes' | 'expandAll'> & { node: TreeNode; level: number; collapsed: Set<string>; toggle: (id: string) => void }) {
  const { unit, children } = node
  const hasChildren = children.length > 0
  const isOpen = hasChildren && !collapsed.has(unit.id)
  const selected = selectedId === unit.id

  const onKeyDown = (e: KeyboardEvent<HTMLDivElement>) => {
    if (e.target !== e.currentTarget) return
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); onSelect(unit) }
    if (e.key === 'ArrowRight' && hasChildren && !isOpen) { e.preventDefault(); toggle(unit.id) }
    if (e.key === 'ArrowLeft' && isOpen) { e.preventDefault(); toggle(unit.id) }
  }

  return (
    <li role="treeitem" aria-level={level} aria-expanded={hasChildren ? isOpen : undefined} aria-selected={selected}>
      <div
        tabIndex={0}
        onClick={() => onSelect(unit)}
        onKeyDown={onKeyDown}
        className={cn(
          'group relative flex h-10 cursor-pointer items-center gap-2 pr-2 focus-visible:outline-offset-[-2px]',
          selected ? 'bg-primary-soft' : 'hover:bg-surface-sunken/70',
        )}
        style={{ paddingLeft: `${(level - 1) * 1.5 + 0.5}rem` }}
      >
        {/* Level rails: one guide per ancestor depth */}
        {Array.from({ length: level - 1 }, (_, i) => (
          <span key={i} aria-hidden className="absolute inset-y-0 w-px bg-line" style={{ left: `${i * 1.5 + 1.15}rem` }} />
        ))}
        <button
          type="button"
          tabIndex={-1}
          aria-label={isOpen ? `Collapse ${unit.name}` : `Expand ${unit.name}`}
          onClick={(e) => { e.stopPropagation(); if (hasChildren) toggle(unit.id) }}
          className={cn('flex size-5 shrink-0 items-center justify-center rounded text-ink-muted', hasChildren ? 'hover:bg-surface-sunken hover:text-ink' : 'invisible')}
        >
          <ChevronRight className={cn('size-4 transition-transform', isOpen && 'rotate-90')} />
        </button>
        <span className="w-20 shrink-0 truncate rounded-sm border-l-2 sm:w-28 border-intel/60 pl-1.5 text-xs text-intel" title={`Level: ${unit.level?.name}`}>
          {unit.level?.name}
        </span>
        <span className={cn('min-w-0 truncate text-base', selected ? 'font-medium text-primary-ink' : 'text-ink', unit.status === 'inactive' && 'text-ink-muted line-through decoration-ink-muted/50')}>
          {unit.name}
        </span>
        <span className="tabular hidden shrink-0 text-sm text-ink-muted sm:inline">{unit.code}</span>
        {unit.status === 'inactive' ? <span className="text-xs text-ink-muted">Inactive</span> : null}

        {canManage ? (
          <div className="ml-auto flex items-center gap-0.5 opacity-100 sm:opacity-0 sm:group-focus-within:opacity-100 sm:group-hover:opacity-100" onClick={(e) => e.stopPropagation()}>
            <Button variant="ghost" size="icon" className="size-7" aria-label={`Add under ${unit.name}`} onClick={() => onAddChild(unit)}>
              <Plus />
            </Button>
            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="icon" className="size-7" aria-label={`Actions for ${unit.name}`}><MoreHorizontal /></Button>
              </DropdownMenuTrigger>
              <DropdownMenuContent>
                <DropdownMenuItem onSelect={() => onEdit(unit)}>Edit or move</DropdownMenuItem>
                <DropdownMenuItem tone="danger" onSelect={() => onDelete(unit)} disabled={hasChildren}>
                  {hasChildren ? 'Delete (remove children first)' : 'Delete'}
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        ) : null}
      </div>
      {isOpen ? (
        <ul role="group">
          {children.map((c) => (
            <Row key={c.unit.id} node={c} level={level + 1} collapsed={collapsed} toggle={toggle} selectedId={selectedId} onSelect={onSelect} canManage={canManage} onAddChild={onAddChild} onEdit={onEdit} onDelete={onDelete} />
          ))}
        </ul>
      ) : null}
    </li>
  )
}
