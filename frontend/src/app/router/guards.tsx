import { Navigate, Outlet, useLocation } from 'react-router-dom'
import { useAuth } from '@/app/providers/AuthProvider'
import { LoadingBlock } from '@/components/shared/states'
import { roleHome } from '@/features/auth/api'
import type { Role } from '@/types/api'

export function FullPageLoader() {
  return (
    <div className="mx-auto flex min-h-dvh max-w-md items-center">
      <LoadingBlock rows={3} className="w-full" />
    </div>
  )
}

/** Routing guard only — the API enforces the same role on every request. */
export function RequireRole({ role }: { role: Role }) {
  const { user, isLoading } = useAuth()
  const location = useLocation()

  if (isLoading) return <FullPageLoader />
  if (!user) return <Navigate to={`/auth/login?redirect=${encodeURIComponent(location.pathname + location.search)}`} replace />
  if (user.role !== role) return <Navigate to="/auth/unauthorized" replace />

  return <Outlet />
}

export function GuestOnly() {
  const { user, isLoading } = useAuth()

  if (isLoading) return <FullPageLoader />
  if (user?.role) return <Navigate to={roleHome[user.role]} replace />

  return <Outlet />
}

export function HomeRedirect() {
  const { user, isLoading } = useAuth()

  if (isLoading) return <FullPageLoader />

  return <Navigate to={user?.role ? roleHome[user.role] : '/auth/login'} replace />
}
