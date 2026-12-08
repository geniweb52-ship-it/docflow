import { lazy, Suspense, type ReactNode } from 'react'
import { createBrowserRouter } from 'react-router'
import { Loading } from '@/components/QueryState'
import NotFoundPage from '@/features/common/NotFoundPage'
import type { Permission } from '@/lib/api/types'
import { LayoutRoute, RequireAuth, RequirePermission } from './RequireAuth'

// Découpage du code par route (CDC §4.4 règle 9)
const LoginPage = lazy(() => import('@/features/auth/LoginPage'))
const InvitationPage = lazy(() => import('@/features/auth/LoginPage').then((m) => ({ default: m.InvitationPage })))
const DashboardPage = lazy(() => import('@/features/dashboard/DashboardPage'))
const SearchPage = lazy(() => import('@/features/search/SearchPage'))
const TasksPage = lazy(() => import('@/features/tasks/TasksPage'))
const LocationsPage = lazy(() => import('@/features/archives/LocationsPage'))
const BoxesPage = lazy(() => import('@/features/archives/BoxesPage'))
const BoxDetailPage = lazy(() => import('@/features/archives/BoxDetailPage'))
const FolderDetailPage = lazy(() => import('@/features/archives/FolderDetailPage'))
const MovementsPage = lazy(() => import('@/features/archives/MovementsPage'))
const MovementScanPage = lazy(() => import('@/features/archives/MovementScanPage'))
const LoansPage = lazy(() => import('@/features/archives/LoansPage'))
const InventoriesPage = lazy(() => import('@/features/archives/InventoriesPage'))
const InventoryDetailPage = lazy(() => import('@/features/archives/InventoryDetailPage'))
const ScanPage = lazy(() => import('@/features/archives/ScanPage').then((m) => ({ default: m.ScanPage })))
const ScanResolvePage = lazy(() => import('@/features/archives/ScanPage').then((m) => ({ default: m.ScanResolvePage })))
const DocumentsPage = lazy(() => import('@/features/documents/DocumentsPage'))
const DepositPage = lazy(() => import('@/features/documents/DepositPage'))
const ImportBatchesPage = lazy(() => import('@/features/documents/ImportBatchesPage'))
const SharedWithMePage = lazy(() => import('@/features/documents/SharedWithMePage'))
const ImportBatchDetailPage = lazy(() => import('@/features/documents/ImportBatchDetailPage'))
const DocumentDetailPage = lazy(() => import('@/features/documents/DocumentDetailPage'))
const RetentionPage = lazy(() => import('@/features/retention/RetentionPage'))
const AuditPage = lazy(() => import('@/features/audit/AuditPage'))
const UsersPage = lazy(() => import('@/features/admin/UsersPage'))
const ReferentialsPage = lazy(() => import('@/features/admin/ReferentialsPage'))
const HelpPage = lazy(() => import('@/features/help/HelpPage'))
const ProfilePage = lazy(() => import('@/features/profile/ProfilePage'))

const page = (node: ReactNode, permission?: Permission) => (
  <Suspense fallback={<Loading />}>{permission ? <RequirePermission permission={permission}>{node}</RequirePermission> : node}</Suspense>
)

export const router = createBrowserRouter([
  { path: '/login', element: page(<LoginPage />) },
  { path: '/invitation', element: page(<InvitationPage />) },
  {
    element: <RequireAuth />,
    children: [
      // Écrans plein écran (terrain, mobile)
      { path: '/scan', element: page(<ScanPage />) },
      { path: '/archives/mouvements/scan', element: page(<MovementScanPage />, 'movement.create') },
      {
        element: <LayoutRoute />,
        children: [
          { path: '/', element: page(<DashboardPage />) },
          { path: '/recherche', element: page(<SearchPage />, 'search.use') },
          { path: '/scan/:code', element: page(<ScanResolvePage />) },
          { path: '/taches', element: page(<TasksPage />) },
          { path: '/aide', element: page(<HelpPage />) },

          { path: '/archives/emplacements', element: page(<LocationsPage />, 'location.view') },
          { path: '/archives/boites', element: page(<BoxesPage />, 'box.view') },
          { path: '/archives/boites/:id', element: page(<BoxDetailPage />, 'box.view') },
          { path: '/archives/dossiers/:id', element: page(<FolderDetailPage />, 'box.view') },
          { path: '/archives/mouvements', element: page(<MovementsPage />, 'movement.create') },
          { path: '/archives/prets', element: page(<LoansPage />, 'loan.request') },
          { path: '/archives/inventaires', element: page(<InventoriesPage />, 'inventory.view') },
          { path: '/archives/inventaires/:id', element: page(<InventoryDetailPage />, 'inventory.view') },

          { path: '/documents', element: page(<DocumentsPage />, 'document.view') },
          { path: '/documents/depot', element: page(<DepositPage />, 'document.create') },
          { path: '/documents/lots', element: page(<ImportBatchesPage />, 'document.create') },
          { path: '/documents/partages', element: page(<SharedWithMePage />, 'document.view') },
          { path: '/documents/lots/:id', element: page(<ImportBatchDetailPage />, 'document.create') },
          { path: '/documents/:id', element: page(<DocumentDetailPage />, 'document.view') },

          { path: '/conservation', element: page(<RetentionPage />, 'retention.view') },
          { path: '/audit', element: page(<AuditPage />, 'audit.view') },
          { path: '/admin', element: page(<UsersPage />, 'admin.access') },
          { path: '/admin/utilisateurs', element: page(<UsersPage />, 'admin.access') },
          { path: '/admin/referentiels', element: page(<ReferentialsPage />, 'admin.access') },
          { path: '/profil', element: page(<ProfilePage />) },
          { path: '*', element: <NotFoundPage /> },
        ],
      },
    ],
  },
])
