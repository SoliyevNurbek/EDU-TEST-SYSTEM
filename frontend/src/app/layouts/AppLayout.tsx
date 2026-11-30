import { GraduationCap, LogOut, Menu, Moon, Sun, X } from 'lucide-react'
import { Suspense, useEffect, useState } from 'react'
import { NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom'
import { useAuth } from '@/app/providers/AuthProvider'
import { useTheme } from '@/app/providers/ThemeProvider'
import { NotificationBell } from '@/components/shared/Notifications'
import { LoadingBlock } from '@/components/shared/states'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { roleHome, roleLabel } from '@/features/auth/api'
import { env } from '@/lib/env'
import { cn, initials } from '@/lib/utils'
import type { Role } from '@/types/api'
import { navigation } from './navigation'

function SidebarNav({ role, onNavigate }: { role: Role; onNavigate?: () => void }) {
  return (
    <nav className="space-y-6" aria-label="Asosiy menyu">
      {navigation[role].map((section, index) => (
        <div key={section.title ?? index} className="space-y-1">
          {section.title && <p className="px-3 pb-1 text-xs font-medium uppercase tracking-wider text-muted-foreground">{section.title}</p>}
          {section.items.map((item) => (
            <NavLink
              key={item.to}
              to={item.to}
              end={item.to === roleHome[role]}
              onClick={onNavigate}
              className={({ isActive }) =>
                cn(
                  'flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition-colors',
                  isActive ? 'bg-primary/10 font-medium text-primary' : 'text-muted-foreground hover:bg-accent hover:text-foreground',
                )
              }
            >
              <item.icon className="size-4 shrink-0" />
              {item.label}
            </NavLink>
          ))}
        </div>
      ))}
    </nav>
  )
}

function Brand({ subtitle }: { subtitle?: string }) {
  return (
    <div className="flex items-center gap-2.5">
      <span className="flex size-9 items-center justify-center rounded-xl bg-primary text-primary-foreground">
        <GraduationCap className="size-5" />
      </span>
      <div className="leading-tight">
        <p className="font-semibold">{env.appName}</p>
        {subtitle && <p className="max-w-40 truncate text-xs text-muted-foreground">{subtitle}</p>}
      </div>
    </div>
  )
}

/**
 * Shell shared by all role apps: sidebar on desktop, drawer + bottom bar on phones.
 */
export function AppLayout({ role }: { role: Role }) {
  const { user, logout } = useAuth()
  const { theme, toggle } = useTheme()
  const [drawerOpen, setDrawerOpen] = useState(false)
  const location = useLocation()
  const navigate = useNavigate()
  const subtitle = user?.institution?.name ?? roleLabel[role]
  const mobileItems = navigation[role].flatMap((section) => section.items).filter((item) => item.mobile).slice(0, 5)

  useEffect(() => setDrawerOpen(false), [location.pathname])

  const signOut = async () => {
    await logout()
    navigate('/auth/login', { replace: true })
  }

  return (
    <div className="min-h-dvh lg:grid lg:grid-cols-[16rem_1fr]">
      <aside className="no-print sticky top-0 hidden h-dvh flex-col gap-6 overflow-y-auto border-r bg-card p-4 lg:flex">
        <Brand subtitle={subtitle} />
        <SidebarNav role={role} />
      </aside>

      {drawerOpen && (
        <div className="fixed inset-0 z-40 lg:hidden" role="dialog" aria-modal="true" aria-label="Menyu">
          <div className="absolute inset-0 bg-black/40" onClick={() => setDrawerOpen(false)} />
          <div className="absolute inset-y-0 left-0 flex w-72 max-w-[85vw] flex-col gap-6 overflow-y-auto bg-card p-4 shadow-xl">
            <div className="flex items-center justify-between">
              <Brand subtitle={subtitle} />
              <Button variant="ghost" size="icon-sm" onClick={() => setDrawerOpen(false)} aria-label="Menyuni yopish">
                <X />
              </Button>
            </div>
            <SidebarNav role={role} onNavigate={() => setDrawerOpen(false)} />
          </div>
        </div>
      )}

      <div className="flex min-w-0 flex-col">
        <header className="no-print sticky top-0 z-30 flex h-14 items-center gap-2 border-b bg-background/85 px-3 backdrop-blur sm:px-6">
          <Button variant="ghost" size="icon-sm" className="lg:hidden" onClick={() => setDrawerOpen(true)} aria-label="Menyuni ochish">
            <Menu />
          </Button>
          <div className="lg:hidden">
            <Brand />
          </div>
          <div className="ml-auto flex items-center gap-1">
            <NotificationBell role={role} />
            <Button variant="ghost" size="icon-sm" onClick={toggle} aria-label="Mavzuni almashtirish">
              {theme === 'dark' ? <Sun /> : <Moon />}
            </Button>
            <DropdownMenu>
              <DropdownMenuTrigger asChild>
                <button className="flex items-center gap-2 rounded-full p-0.5 pr-2 hover:bg-accent" aria-label="Profil menyusi">
                  <span className="flex size-8 items-center justify-center rounded-full bg-primary/15 text-xs font-semibold text-primary">{initials(user?.name)}</span>
                  <span className="hidden max-w-36 truncate text-sm sm:block">{user?.name}</span>
                </button>
              </DropdownMenuTrigger>
              <DropdownMenuContent>
                <DropdownMenuLabel>
                  <span className="block font-medium text-foreground">{user?.name}</span>
                  {user?.email} · {roleLabel[role]}
                </DropdownMenuLabel>
                <DropdownMenuSeparator />
                {(role === 'teacher' || role === 'student') && (
                  <DropdownMenuItem onSelect={() => navigate(`/${role}/profile`)}>Profil</DropdownMenuItem>
                )}
                <DropdownMenuItem onSelect={signOut} className="text-destructive">
                  <LogOut /> Chiqish
                </DropdownMenuItem>
              </DropdownMenuContent>
            </DropdownMenu>
          </div>
        </header>

        <main className="mx-auto w-full max-w-7xl flex-1 p-4 pb-24 sm:p-6 lg:pb-8">
          <Suspense fallback={<LoadingBlock rows={6} />}>
            <Outlet />
          </Suspense>
        </main>

        <nav className="no-print fixed inset-x-0 bottom-0 z-30 grid border-t bg-card/95 pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden" style={{ gridTemplateColumns: `repeat(${mobileItems.length}, minmax(0, 1fr))` }} aria-label="Pastki menyu">
          {mobileItems.map((item) => (
            <NavLink
              key={item.to}
              to={item.to}
              end={item.to === roleHome[role]}
              className={({ isActive }) => cn('flex flex-col items-center gap-0.5 py-2 text-[11px]', isActive ? 'text-primary' : 'text-muted-foreground')}
            >
              <item.icon className="size-5" />
              <span className="max-w-full truncate px-1">{item.label}</span>
            </NavLink>
          ))}
        </nav>
      </div>
    </div>
  )
}
