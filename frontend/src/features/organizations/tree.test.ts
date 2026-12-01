import { describe, expect, it } from 'vitest'
import type { OrgUnit } from '@/lib/types'
import { allowedLevels } from './OrgUnitDialog'
import { buildTree, filterUnits, subtreeIds } from './tree'

const unit = (id: string, parent: string | null, ancestors: string[], name = id, sort = 0): OrgUnit => ({
  id, parent_id: parent, ancestor_ids: ancestors, name, code: id.toUpperCase(), sort_order: sort,
  organization_id: 'o', level_type_id: 'l', description: null, status: 'active', depth: ancestors.length,
  custom_fields: {}, created_at: '', updated_at: '',
})

const units = [
  unit('site', null, []),
  unit('mill', 'site', ['site']),
  unit('pm1', 'mill', ['site', 'mill'], 'Paper Machine 1', 1),
  unit('psp', 'mill', ['site', 'mill'], 'Pulp prep', 0),
  unit('reel', 'pm1', ['site', 'mill', 'pm1'], 'Reel handling'),
]

describe('hierarchy helpers', () => {
  it('builds a sorted forest', () => {
    const [root] = buildTree(units)
    expect(root!.unit.id).toBe('site')
    expect(root!.children[0]!.children.map((c) => c.unit.id)).toEqual(['psp', 'pm1'])
  })

  it('keeps ancestors of matches when filtering', () => {
    expect(filterUnits(units, 'reel').map((u) => u.id)).toEqual(['site', 'mill', 'pm1', 'reel'])
    expect(filterUnits(units, '  ')).toHaveLength(5)
  })

  it('finds a subtree so a unit cannot move under its descendants', () => {
    expect([...subtreeIds(units, 'mill')].sort()).toEqual(['mill', 'pm1', 'psp', 'reel'])
  })

  it('offers only levels configured for the position', () => {
    const levels = [
      { id: '1', code: 'site', name: 'Site', plural_name: 'Sites', sort_order: 1, allows_root: true, allowed_parent_codes: [] },
      { id: '2', code: 'mill', name: 'Mill', plural_name: 'Mills', sort_order: 2, allows_root: false, allowed_parent_codes: ['site'] },
    ]
    expect(allowedLevels(levels, null).map((l) => l.code)).toEqual(['site'])
    expect(allowedLevels(levels, 'site').map((l) => l.code)).toEqual(['mill'])
    expect(allowedLevels(levels, 'mill')).toEqual([])
  })
})
