import type { OrgUnit } from '@/lib/types'

export interface TreeNode {
  unit: OrgUnit
  children: TreeNode[]
}

/** Builds a forest from the flat, depth-ordered list returned by /org-units/tree. */
export function buildTree(units: OrgUnit[]): TreeNode[] {
  const nodes = new Map<string, TreeNode>()
  for (const unit of units) nodes.set(unit.id, { unit, children: [] })

  const roots: TreeNode[] = []
  for (const unit of units) {
    const node = nodes.get(unit.id)!
    const parent = unit.parent_id ? nodes.get(unit.parent_id) : undefined
    if (parent) parent.children.push(node)
    else roots.push(node)
  }

  const order = (list: TreeNode[]) => {
    list.sort((a, b) => a.unit.sort_order - b.unit.sort_order || a.unit.name.localeCompare(b.unit.name))
    list.forEach((n) => order(n.children))
  }
  order(roots)
  return roots
}

/** Ids of a unit and all of its descendants (a unit cannot be moved under these). */
export function subtreeIds(units: OrgUnit[], rootId: string): Set<string> {
  const ids = new Set([rootId])
  for (const u of units) if (u.ancestor_ids.includes(rootId)) ids.add(u.id)
  return ids
}

/** Text filter that keeps matching units together with their ancestors. */
export function filterUnits(units: OrgUnit[], term: string): OrgUnit[] {
  const t = term.trim().toLowerCase()
  if (!t) return units
  const keep = new Set<string>()
  for (const u of units) {
    if (u.name.toLowerCase().includes(t) || u.code.toLowerCase().includes(t)) {
      keep.add(u.id)
      u.ancestor_ids.forEach((a) => keep.add(a))
    }
  }
  return units.filter((u) => keep.has(u.id))
}
