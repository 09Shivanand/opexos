import { QueryClientProvider } from '@tanstack/react-query'
import { lazy, Suspense, type ComponentType, type ReactNode } from 'react'
import { createBrowserRouter, RouterProvider } from 'react-router-dom'
import { queryClient } from '@/lib/query'
import { WsLink } from '@/lib/ws'
import { ErrorBoundary } from '@/components/ErrorBoundary'
import { AppShell } from '@/components/layout/AppShell'
import { EmptyState, LoadingState } from '@/components/ui/states'
import { Toaster } from '@/components/ui/toast'
import { LoginPage } from '@/features/auth/LoginPage'
import { RequireAuth, RootRedirect } from '@/features/auth/RequireAuth'

// Route-level code splitting: each module loads on first visit.
function page<K extends string>(loader: () => Promise<Record<K, ComponentType>>, name: K) {
  return lazy(() => loader().then((m) => ({ default: m[name] })))
}

const DashboardPage = page(() => import('@/features/dashboard/DashboardPage'), 'DashboardPage')
const SitesPage = page(() => import('@/features/dashboard/SitesPage'), 'SitesPage')
const SiteDashboardPage = page(() => import('@/features/dashboard/SiteDashboardPage'), 'SiteDashboardPage')
const ProjectsPage = page(() => import('@/features/projects/ProjectsPage'), 'ProjectsPage')
const ProjectDetailPage = page(() => import('@/features/projects/ProjectDetailPage'), 'ProjectDetailPage')
const StudiesPage = page(() => import('@/features/studies/StudiesPage'), 'StudiesPage')
const StudyWizard = page(() => import('@/features/studies/StudyWizard'), 'StudyWizard')
const StudyDetailPage = page(() => import('@/features/studies/StudyDetailPage'), 'StudyDetailPage')
const CapturePage = page(() => import('@/features/capture/CapturePage'), 'CapturePage')
const ProcessMapPage = page(() => import('@/features/process-map/ProcessMapPage'), 'ProcessMapPage')
const FindingsPage = page(() => import('@/features/findings/FindingsPage'), 'FindingsPage')
const FindingDetailPage = page(() => import('@/features/findings/FindingDetailPage'), 'FindingDetailPage')
const ActionsBoardPage = page(() => import('@/features/actions/ActionsBoardPage'), 'ActionsBoardPage')
const ReportsPage = page(() => import('@/features/reports/ReportsPage'), 'ReportsPage')
const AiReviewPage = page(() => import('@/features/ai/AiReviewPage'), 'AiReviewPage')
const ProcessLibraryPage = page(() => import('@/features/process/ProcessLibraryPage'), 'ProcessLibraryPage')
const OrganizationDetailPage = page(() => import('@/features/organizations/OrganizationDetailPage'), 'OrganizationDetailPage')
const OrganizationsPage = page(() => import('@/features/organizations/OrganizationsPage'), 'OrganizationsPage')
const MasterDataPage = page(() => import('@/features/settings/MasterDataPage'), 'MasterDataPage')
const TemplatesPage = page(() => import('@/features/settings/TemplatesPage'), 'TemplatesPage')
const KpiDefinitionsPage = page(() => import('@/features/settings/KpiDefinitionsPage'), 'KpiDefinitionsPage')
const AiSettingsPage = page(() => import('@/features/settings/AiSettingsPage'), 'AiSettingsPage')
const PlatformStatusPage = page(() => import('@/features/platform/PlatformStatusPage'), 'PlatformStatusPage')
const TenantsPage = page(() => import('@/features/platform/TenantsPage'), 'TenantsPage')
const AuditLogPage = page(() => import('@/features/settings/AuditLogPage'), 'AuditLogPage')
const SecurityDataPage = page(() => import('@/features/settings/SecurityDataPage'), 'SecurityDataPage')
const BrandingPage = page(() => import('@/features/settings/BrandingPage'), 'BrandingPage')
const HierarchyLevelsPage = page(() => import('@/features/settings/HierarchyLevelsPage'), 'HierarchyLevelsPage')
const RolesPage = page(() => import('@/features/settings/RolesPage'), 'RolesPage')
const UsersPage = page(() => import('@/features/settings/UsersPage'), 'UsersPage')

function NotFound() {
  return <EmptyState title="Page not found" description="The address may be mistyped, or the page has moved." action={<WsLink to="/" className="text-primary hover:underline">Go to the dashboard</WsLink>} />
}

function Page({ children }: { children: ReactNode }) {
  return <Suspense fallback={<LoadingState />}>{children}</Suspense>
}

const workspacePages: [string | undefined, ReactNode][] = [
  [undefined, <DashboardPage />],
  ['sites', <SitesPage />],
  ['sites/:unitId', <SiteDashboardPage />],
  ['projects', <ProjectsPage />],
  ['projects/:id', <ProjectDetailPage />],
  ['studies', <StudiesPage />],
  ['studies/new', <StudyWizard />],
  ['studies/:id', <StudyDetailPage />],
  ['studies/:id/capture', <CapturePage />],
  ['studies/:id/map', <ProcessMapPage />],
  ['findings', <FindingsPage />],
  ['findings/:id', <FindingDetailPage />],
  ['actions', <ActionsBoardPage />],
  ['reports', <ReportsPage />],
  ['ai', <AiReviewPage />],
  ['processes', <ProcessLibraryPage />],
  ['organizations', <OrganizationsPage />],
  ['organizations/:id', <OrganizationDetailPage />],
  ['settings/master-data', <MasterDataPage />],
  ['settings/templates', <TemplatesPage />],
  ['settings/kpis', <KpiDefinitionsPage />],
  ['settings/ai', <AiSettingsPage />],
  ['settings/users', <UsersPage />],
  ['settings/roles', <RolesPage />],
  ['settings/hierarchy', <HierarchyLevelsPage />],
  ['settings/audit', <AuditLogPage />],
  ['settings/security', <SecurityDataPage />],
  ['settings/branding', <BrandingPage />],
]

export const routes = [
  { path: '/', element: <RootRedirect /> },
  { path: '/login', element: <LoginPage /> },
  {
    path: '/platform',
    element: (
      <RequireAuth platform>
        <AppShell />
      </RequireAuth>
    ),
    children: [
      { path: 'tenants', element: <Page><TenantsPage /></Page> },
      { path: 'about', element: <Page><PlatformStatusPage /></Page> },
      { path: '*', element: <NotFound /> },
    ],
  },
  // Path-based workspaces: opexos.app/{workspace}/…
  { path: '/:workspace/login', element: <LoginPage /> },
  {
    path: '/:workspace',
    element: (
      <RequireAuth>
        <AppShell />
      </RequireAuth>
    ),
    children: [
      ...workspacePages.map(([path, el]) => (path ? { path, element: <Page>{el}</Page> } : { index: true, element: <Page>{el}</Page> })),
      { path: '*', element: <NotFound /> },
    ],
  },
]

const router = createBrowserRouter(routes)

export function App() {
  return (
    <ErrorBoundary>
      <QueryClientProvider client={queryClient}>
        <RouterProvider router={router} />
        <Toaster />
      </QueryClientProvider>
    </ErrorBoundary>
  )
}
