import { describe, expect, it } from 'vitest'
import { isWorkspaceSlug, wsPath } from './ws'

describe('workspace paths', () => {
  it('prefixes app paths with the workspace slug', () => {
    expect(wsPath('acme-paper', '/')).toBe('/acme-paper')
    expect(wsPath('acme-paper', '/studies/1')).toBe('/acme-paper/studies/1')
    expect(wsPath('acme-paper', 'actions')).toBe('/acme-paper/actions')
  })

  it('never treats reserved segments as workspaces', () => {
    expect(isWorkspaceSlug('demo-health')).toBe(true)
    for (const s of ['login', 'platform', 'api', 'health', undefined, 'A', 'Bad Slug']) expect(isWorkspaceSlug(s)).toBe(false)
  })
})
