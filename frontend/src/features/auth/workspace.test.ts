import { describe, expect, it } from 'vitest'
import { workspaceFromHost } from './workspace'

describe('workspaceFromHost', () => {
  it('reads the workspace from a tenant subdomain', () => {
    expect(workspaceFromHost('acme.opexos.com', 'opexos.com')).toBe('acme')
  })
  it('ignores reserved, nested and foreign hosts', () => {
    expect(workspaceFromHost('app.opexos.com', 'opexos.com')).toBeNull()
    expect(workspaceFromHost('a.b.opexos.com', 'opexos.com')).toBeNull()
    expect(workspaceFromHost('acme.evil.com', 'opexos.com')).toBeNull()
    expect(workspaceFromHost('acme.opexos.com', '')).toBeNull()
  })
})
