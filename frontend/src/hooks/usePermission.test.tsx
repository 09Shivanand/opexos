import { renderHook } from '@testing-library/react'
import { afterEach, describe, expect, it } from 'vitest'
import type { Session } from '@/lib/types'
import { useSessionStore } from '@/stores/session'
import { usePermission } from './usePermission'

const session = (scopes: Session['permission_scopes']) => ({ user: {} as Session['user'], tenant: null, permissions: Object.keys(scopes), permission_scopes: scopes })

describe('usePermission', () => {
  afterEach(() => useSessionStore.setState({ session: null }))

  it('honours organization scoping', () => {
    useSessionStore.setState({ session: session({ 'org_units.view': ['org-a'], 'users.view': null }) })

    expect(renderHook(() => usePermission('users.view', 'anything')).result.current).toBe(true)
    expect(renderHook(() => usePermission('org_units.view', 'org-a')).result.current).toBe(true)
    expect(renderHook(() => usePermission('org_units.view', 'org-b')).result.current).toBe(false)
    expect(renderHook(() => usePermission('org_units.manage')).result.current).toBe(false)
  })
})
