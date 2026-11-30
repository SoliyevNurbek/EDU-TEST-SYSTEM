import { lazy, Suspense } from 'react'
import { createBrowserRouter, Navigate, type RouteObject } from 'react-router-dom'
import { AuthLayout, ForgotPasswordPage, LoginPage, NotFoundPage, ProfilePage, ResetPasswordPage, SessionExpiredPage, UnauthorizedPage } from '@/features/auth/pages/AuthPages'
import type { Role } from '@/types/api'
import { FullPageLoader, GuestOnly, HomeRedirect, RequireRole } from './guards'

/** Lazy-load a named export so each role app is its own chunk. */
function page<M extends Record<string, unknown>>(loader: () => Promise<M>, name: keyof M & string) {
  const Component = lazy(async () => ({ default: (await loader())[name] as React.ComponentType }))

  return <Component />
}

/** The authenticated shell (Radix menus, notifications) loads separately from the auth pages. */
const AppLayout = lazy(async () => ({ default: (await import('@/app/layouts/AppLayout')).AppLayout }))

function layout(role: Role) {
  return (
    <Suspense fallback={<FullPageLoader />}>
      <AppLayout role={role} />
    </Suspense>
  )
}

const superadmin = () => import('@/apps/superadmin/pages/PlatformPages')
const adminCatalog = () => import('@/apps/admin/pages/CatalogPages')
const adminMembers = () => import('@/apps/admin/pages/MembersPages')
const adminPages = () => import('@/apps/admin/pages/AdminPages')
const teacherWorkspace = () => import('@/apps/teacher/pages/WorkspacePages')
const teacherQuestions = () => import('@/apps/teacher/pages/QuestionPages')
const teacherTests = () => import('@/apps/teacher/pages/TestPages')
const studentPages = () => import('@/apps/student/pages/StudentPages')
const notifications = () => import('@/components/shared/Notifications')

export const routes: RouteObject[] = [
  { path: '/', element: <HomeRedirect /> },
  {
    path: '/auth',
    element: <AuthLayout />,
    children: [
      { index: true, element: <Navigate to="login" replace /> },
      {
        element: <GuestOnly />,
        children: [
          { path: 'login', element: <LoginPage /> },
          { path: 'forgot-password', element: <ForgotPasswordPage /> },
          { path: 'reset-password', element: <ResetPasswordPage /> },
        ],
      },
      { path: 'session-expired', element: <SessionExpiredPage /> },
      { path: 'unauthorized', element: <UnauthorizedPage /> },
    ],
  },
  {
    path: '/superadmin',
    element: <RequireRole role="superadmin" />,
    children: [
      {
        element: layout('superadmin'),
        children: [
          { index: true, element: page(() => import('@/apps/superadmin/pages/DashboardPage'), 'default') },
          { path: 'institutions', element: page(() => import('@/apps/superadmin/pages/InstitutionsPage'), 'default') },
          { path: 'institutions/:id', element: page(() => import('@/apps/superadmin/pages/InstitutionDetailsPage'), 'default') },
          { path: 'plans', element: page(() => import('@/apps/superadmin/pages/PlansPage'), 'default') },
          { path: 'subscriptions', element: page(() => import('@/apps/superadmin/pages/SubscriptionsPage'), 'default') },
          { path: 'users', element: page(() => import('@/apps/superadmin/pages/UsersPage'), 'default') },
          { path: 'analytics', element: page(superadmin, 'AnalyticsPage') },
          { path: 'health', element: page(superadmin, 'HealthPage') },
          { path: 'audit-logs', element: page(superadmin, 'SuperadminAuditLogsPage') },
          { path: 'settings', element: page(superadmin, 'PlatformSettingsPage') },
          { path: 'security', element: page(superadmin, 'SecuritySettingsPage') },
          { path: 'notifications', element: page(notifications, 'NotificationsPage') },
        ],
      },
    ],
  },
  {
    path: '/admin',
    element: <RequireRole role="admin" />,
    children: [
      {
        element: layout('admin'),
        children: [
          { index: true, element: page(adminPages, 'AdminDashboardPage') },
          { path: 'students', element: page(adminMembers, 'StudentsPage') },
          { path: 'students/:id', element: page(adminMembers, 'StudentDetailPage') },
          { path: 'teachers', element: page(adminMembers, 'TeachersPage') },
          { path: 'enrollments', element: page(adminPages, 'EnrollmentsPage') },
          { path: 'directions', element: page(adminCatalog, 'DirectionsPage') },
          { path: 'subjects', element: page(adminCatalog, 'SubjectsPage') },
          { path: 'groups', element: page(adminCatalog, 'GroupsPage') },
          { path: 'academic-years', element: page(adminCatalog, 'AcademicYearsPage') },
          { path: 'tests', element: page(adminPages, 'AdminTestsPage') },
          { path: 'monitoring', element: page(adminPages, 'AdminMonitoringPage') },
          { path: 'results', element: page(adminPages, 'AdminResultsPage') },
          { path: 'rankings', element: page(adminPages, 'AdminRankingsPage') },
          { path: 'reports', element: page(adminPages, 'AdminReportsPage') },
          { path: 'import-export', element: page(() => import('@/apps/admin/pages/ImportExportPage'), 'default') },
          { path: 'audit-logs', element: page(adminPages, 'AdminAuditLogsPage') },
          { path: 'settings', element: page(adminPages, 'InstitutionSettingsPage') },
          { path: 'notifications', element: page(notifications, 'NotificationsPage') },
        ],
      },
    ],
  },
  {
    path: '/teacher',
    element: <RequireRole role="teacher" />,
    children: [
      {
        element: layout('teacher'),
        children: [
          { index: true, element: page(teacherWorkspace, 'TeacherDashboardPage') },
          { path: 'subjects', element: page(teacherWorkspace, 'MySubjectsPage') },
          { path: 'groups', element: page(teacherWorkspace, 'MyGroupsPage') },
          { path: 'questions', element: page(teacherQuestions, 'QuestionBankPage') },
          { path: 'questions/new', element: page(teacherQuestions, 'QuestionEditorPage') },
          { path: 'questions/:id', element: page(teacherQuestions, 'QuestionEditorPage') },
          { path: 'categories', element: page(teacherWorkspace, 'CategoriesPage') },
          { path: 'tests', element: page(teacherTests, 'TeacherTestsPage') },
          { path: 'tests/new', element: page(teacherTests, 'TestBuilderPage') },
          { path: 'tests/:id', element: page(teacherTests, 'TestDetailPage') },
          { path: 'tests/:id/edit', element: page(teacherTests, 'TestBuilderPage') },
          { path: 'active', element: page(teacherWorkspace, 'ActiveTestsPage') },
          { path: 'results', element: page(teacherWorkspace, 'TeacherResultsPage') },
          { path: 'performance', element: page(teacherWorkspace, 'PerformancePage') },
          { path: 'reports', element: page(teacherWorkspace, 'TeacherReportsPage') },
          { path: 'notifications', element: page(notifications, 'NotificationsPage') },
          { path: 'profile', element: <ProfilePage /> },
        ],
      },
    ],
  },
  {
    path: '/student',
    element: <RequireRole role="student" />,
    children: [
      {
        element: layout('student'),
        children: [
          { index: true, element: page(studentPages, 'StudentDashboardPage') },
          { path: 'tests', element: page(studentPages, 'AvailableTestsPage') },
          { path: 'attempts/:id', element: page(() => import('@/apps/student/pages/TakeTestPage'), 'default') },
          { path: 'history', element: page(studentPages, 'HistoryPage') },
          { path: 'results', element: page(studentPages, 'MyResultsPage') },
          { path: 'results/:id', element: page(studentPages, 'ResultDetailPage') },
          { path: 'rankings', element: page(studentPages, 'MyRankingsPage') },
          { path: 'notifications', element: page(notifications, 'NotificationsPage') },
          { path: 'profile', element: <ProfilePage /> },
        ],
      },
    ],
  },
  { path: '*', element: <NotFoundPage /> },
]

export const createRouter = () => createBrowserRouter(routes)
