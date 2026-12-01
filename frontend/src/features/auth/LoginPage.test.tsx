import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { createMemoryRouter, RouterProvider } from 'react-router-dom'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useSessionStore } from '@/stores/session'
import { LoginPage } from './LoginPage'

function renderLogin(entry = '/login') {
  const router = createMemoryRouter([
    { path: '/login', element: <LoginPage /> },
    { path: '/platform/tenants', element: <p>Platform home</p> },
    { path: '/:workspace/login', element: <LoginPage /> },
    { path: '/:workspace', element: <p>Signed in home</p> },
  ], { initialEntries: [entry] })
  render(<RouterProvider router={router} />)
}

const session = {
  token: '1|opx_x', token_type: 'Bearer', expires_at: new Date(Date.now() + 3600_000).toISOString(),
  user: { id: 'u', name: 'Asha', email: 'asha@x.test', is_platform_admin: false, status: 'active' },
  tenant: { slug: 'demo-paper', name: 'Demo Paper' }, permissions: [], permission_scopes: {},
}

describe('LoginPage', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    useSessionStore.setState({ token: null, expiresAt: null, workspace: null, session: null })
  })

  it('signs in to the requested workspace', async () => {
    const fetch = vi.fn().mockResolvedValue(new Response(JSON.stringify({ data: session, meta: {}, message: null }), { status: 200 }))
    vi.stubGlobal('fetch', fetch)
    renderLogin()

    await userEvent.type(screen.getByLabelText('Workspace'), 'Demo-Paper')
    await userEvent.type(screen.getByLabelText('Email'), 'asha@x.test')
    await userEvent.type(screen.getByLabelText('Password'), 'Secret-Password-1')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))

    expect(await screen.findByText('Signed in home')).toBeInTheDocument()
    expect(fetch.mock.calls[0]![1].headers['X-Tenant']).toBe('demo-paper')
    expect(useSessionStore.getState().workspace).toBe('demo-paper')
    expect(sessionStorage.getItem('opexos.session')).toContain('1|opx_x')
    expect(localStorage.getItem('opexos.session')).toBeNull()
  })

  it('takes the workspace from the address (opexos.app/{workspace}/login)', async () => {
    const fetch = vi.fn().mockResolvedValue(new Response(JSON.stringify({ data: session, meta: {}, message: null }), { status: 200 }))
    vi.stubGlobal('fetch', fetch)
    renderLogin('/demo-paper/login')

    expect(screen.queryByLabelText('Workspace')).toBeNull()
    expect(screen.getByText('demo-paper')).toBeInTheDocument()
    await userEvent.type(screen.getByLabelText('Email'), 'asha@x.test')
    await userEvent.type(screen.getByLabelText('Password'), 'Secret-Password-1')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))

    expect(await screen.findByText('Signed in home')).toBeInTheDocument()
    expect(fetch.mock.calls[0]![1].headers['X-Tenant']).toBe('demo-paper')
  })

  it('shows the server message on failure and stays on the page', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response(JSON.stringify({
      data: null, message: 'These credentials do not match our records.', error: { code: 'invalid_credentials', status: 422 },
    }), { status: 422 })))
    renderLogin()

    await userEvent.type(screen.getByLabelText('Workspace'), 'acme')
    await userEvent.type(screen.getByLabelText('Email'), 'x@x.test')
    await userEvent.type(screen.getByLabelText('Password'), 'nope')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))

    expect(await screen.findByRole('alert')).toHaveTextContent('These credentials do not match our records.')
  })

  it('platform sign-in omits the workspace', async () => {
    const fetch = vi.fn().mockResolvedValue(new Response(JSON.stringify({ data: { ...session, user: { ...session.user, is_platform_admin: true }, tenant: null } }), { status: 200 }))
    vi.stubGlobal('fetch', fetch)
    renderLogin()

    await userEvent.click(screen.getByRole('button', { name: 'Platform administrator sign-in' }))
    expect(screen.queryByLabelText('Workspace')).not.toBeInTheDocument()
    await userEvent.type(screen.getByLabelText('Email'), 'root@x.test')
    await userEvent.type(screen.getByLabelText('Password'), 'Secret-Password-1')
    await userEvent.click(screen.getByRole('button', { name: 'Sign in' }))

    expect(await screen.findByText('Platform home')).toBeInTheDocument()
    expect(fetch.mock.calls[0]![1].headers['X-Tenant']).toBeUndefined()
  })
})
