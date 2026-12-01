import * as DialogPrimitive from '@radix-ui/react-dialog'
import { LogOut, Menu, Monitor, Moon, PanelLeftClose, PanelLeftOpen, Sun } from 'lucide-react'
import { NavLink, Outlet, useNavigate } from 'react-router-dom'
import { wsPath } from '@/lib/ws'
import { api } from '@/lib/api'
import { LogoMark } from '@/components/Logo'
import { cn } from '@/lib/utils'
import { HelpButton } from '@/features/help/HelpPanel'
import { useSessionStore } from '@/stores/session'
import { useUiStore, type ThemePreference } from '@/stores/ui'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { platformNav, workspaceNav, type NavGroup } from './nav'
import { queryClient } from '@/lib/query'

function Logo({ collapsed }: { collapsed?: boolean }) {
  return (
    <div className="flex items-center gap-2">
      <LogoMark className="size-7" />
      {!collapsed ? <span className="text-lg font-semibold tracking-tight text-ink">OpExOS</span> : null}
    </div>
  )
}

function NavList({ groups, collapsed, onNavigate }: { groups: NavGroup[]; collapsed?: boolean; onNavigate?: () => void }) {
  const session = useSessionStore((s) => s.session)
  const slug = session?.tenant?.slug
  const href = (to: string) => (slug && !to.startsWith('/platform') ? wsPath(slug, to) : to)
  const can = (p?: string) => !p || (session ? p in session.permission_scopes : false)

  return (
    <nav aria-label="Main" className="flex flex-col gap-5">
      {groups.map((group, gi) => {
        const items = group.items.filter((i) => can(i.permission))
        if (!items.length) return null
        return (
          <div key={gi}>
            {group.label && !collapsed ? <p className="mb-1.5 px-3 text-xs font-medium text-ink-muted">{group.label}</p> : null}
            <ul className="flex flex-col gap-0.5">
              {items.map(({ to, label, icon: Icon }) => (
                <li key={to}>
                  <NavLink
                    to={href(to)}
                    end={to === '/'}
                    onClick={onNavigate}
                    title={collapsed ? label : undefined}
                    className={({ isActive }) =>
                      cn(
                        'relative flex h-8 items-center gap-2.5 rounded-md px-3 text-base text-ink-secondary hover:bg-surface-sunken hover:text-ink',
                        isActive && 'bg-primary-soft font-medium text-primary-ink before:absolute before:inset-y-1.5 before:left-0 before:w-0.5 before:rounded-full before:bg-primary',
                        collapsed && 'justify-center px-0',
                      )
                    }
                  >
                    <Icon className="size-4 shrink-0" aria-hidden />
                    {collapsed ? <span className="sr-only">{label}</span> : label}
                  </NavLink>
                </li>
              ))}
            </ul>
          </div>
        )
      })}
    </nav>
  )
}

function ThemeMenuItems() {
  const { theme, setTheme } = useUiStore()
  const options: { value: ThemePreference; label: string; icon: typeof Sun }[] = [
    { value: 'light', label: 'Light', icon: Sun },
    { value: 'dark', label: 'Dark', icon: Moon },
    { value: 'system', label: 'Match system', icon: Monitor },
  ]
  return (
    <>
      <DropdownMenuLabel>Theme</DropdownMenuLabel>
      {options.map(({ value, label, icon: Icon }) => (
        <DropdownMenuItem key={value} onSelect={() => setTheme(value)}>
          <Icon /> {label}
          {theme === value ? <span className="ml-auto text-xs text-primary">Selected</span> : null}
        </DropdownMenuItem>
      ))}
    </>
  )
}

export function AppShell() {
  const session = useSessionStore((s) => s.session)
  const signOut = useSessionStore((s) => s.signOut)
  const { sidebarCollapsed, toggleSidebar, mobileNavOpen, setMobileNav } = useUiStore()
  const navigate = useNavigate()
  const groups = session?.user.is_platform_admin ? platformNav : workspaceNav
  const tenant = session?.tenant

  const handleSignOut = async () => {
    try {
      await api.post('/auth/logout')
    } catch {
      /* token may already be invalid; sign out locally regardless */
    }
    signOut(true)
    queryClient.clear()
    navigate(tenant ? `/${tenant.slug}/login` : '/login', { replace: true })
  }

  const initials = (session?.user.name ?? '?').split(/\s+/).map((p) => p[0]).slice(0, 2).join('').toUpperCase()

  return (
    <div className="flex min-h-screen bg-canvas">
      <a href="#main" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded-md focus:bg-surface focus:px-3 focus:py-2">
        Skip to content
      </a>

      {/* Desktop sidebar */}
      <aside className={cn('sticky top-0 hidden h-screen shrink-0 flex-col border-r border-line bg-surface lg:flex', sidebarCollapsed ? 'w-16' : 'w-60')}>
        <div className={cn('flex h-14 items-center border-b border-line', sidebarCollapsed ? 'justify-center' : 'px-4')}>
          <Logo collapsed={sidebarCollapsed} />
        </div>
        <div className="flex-1 overflow-y-auto p-2 pt-4">
          <NavList groups={groups} collapsed={sidebarCollapsed} />
        </div>
        <div className="border-t border-line p-2">
          <Button variant="ghost" size="sm" className={cn('w-full', sidebarCollapsed ? 'justify-center' : 'justify-start')} onClick={toggleSidebar} aria-label={sidebarCollapsed ? 'Expand navigation' : 'Collapse navigation'}>
            {sidebarCollapsed ? <PanelLeftOpen /> : <><PanelLeftClose /> Collapse</>}
          </Button>
        </div>
      </aside>

      {/* Mobile navigation drawer */}
      <DialogPrimitive.Root open={mobileNavOpen} onOpenChange={setMobileNav}>
        <DialogPrimitive.Portal>
          <DialogPrimitive.Overlay className="fixed inset-0 z-40 bg-slate-950/40 lg:hidden" />
          <DialogPrimitive.Content className="fixed inset-y-0 left-0 z-50 flex w-72 flex-col border-r border-line bg-surface p-3 lg:hidden">
            <DialogPrimitive.Title className="sr-only">Navigation</DialogPrimitive.Title>
            <DialogPrimitive.Description className="sr-only">Main navigation</DialogPrimitive.Description>
            <div className="mb-4 px-1">
              <Logo />
            </div>
            <NavList groups={groups} onNavigate={() => setMobileNav(false)} />
          </DialogPrimitive.Content>
        </DialogPrimitive.Portal>
      </DialogPrimitive.Root>

      <div className="flex min-w-0 flex-1 flex-col">
        <header className="sticky top-0 z-30 flex h-14 items-center gap-3 border-b border-line bg-surface/95 px-4 backdrop-blur supports-[backdrop-filter]:bg-surface/80">
          <Button variant="ghost" size="icon" className="lg:hidden" onClick={() => setMobileNav(true)} aria-label="Open navigation">
            <Menu />
          </Button>
          <div className="flex min-w-0 items-center gap-2">
            <span className="truncate text-base font-medium text-ink">{tenant ? tenant.name : 'Platform administration'}</span>
            {tenant?.is_demo ? <Badge tone="warning" title="All data in this workspace is synthetic">Demo data</Badge> : null}
          </div>

          <div className="ml-auto flex items-center gap-2">
            {tenant ? <HelpButton /> : null}
            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <button className="flex items-center gap-2 rounded-md p-1 pr-2 hover:bg-surface-sunken" aria-label="Account menu">
                  <span className="flex size-7 items-center justify-center rounded-full bg-primary-soft text-xs font-semibold text-primary-ink">{initials}</span>
                  <span className="hidden text-left sm:block">
                    <span className="block text-sm font-medium leading-tight text-ink">{session?.user.name}</span>
                    <span className="block text-xs leading-tight text-ink-muted">{session?.user.roles?.[0]?.name ?? (session?.user.is_platform_admin ? 'Platform admin' : '')}</span>
                  </span>
                </button>
              </DropdownMenuTrigger>
              <DropdownMenuContent>
                <DropdownMenuLabel>{session?.user.email}</DropdownMenuLabel>
                <DropdownMenuSeparator />
                <ThemeMenuItems />
                <DropdownMenuSeparator />
                <DropdownMenuItem onSelect={handleSignOut}>
                  <LogOut /> Sign out
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        </header>

        <main id="main" className="mx-auto w-full max-w-[1400px] flex-1 px-4 py-6 sm:px-6">
          <Outlet />
        </main>
      </div>
    </div>
  )
}
