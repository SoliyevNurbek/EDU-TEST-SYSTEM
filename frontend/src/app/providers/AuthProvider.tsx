import { useQuery, useQueryClient } from '@tanstack/react-query'
import { createContext, useCallback, useContext, useEffect, useMemo } from 'react'
import type * as React from 'react'
import { authApi, type LoginInput } from '@/features/auth/api'
import { ApiError } from '@/services/api/client'
import type { User } from '@/types/api'

interface AuthContextValue {
  user: User | null
  isLoading: boolean
  login: (input: LoginInput) => Promise<User>
  logout: () => Promise<void>
  refresh: () => Promise<unknown>
}

const AuthContext = createContext<AuthContextValue | null>(null)
export const ME_QUERY_KEY = ['auth', 'me'] as const

/**
 * Session state comes from GET /auth/me (cookie-based). The role in the
 * response drives routing, but every permission is re-checked by the API.
 */
export function AuthProvider({ children }: { children: React.ReactNode }) {
  const queryClient = useQueryClient()

  const me = useQuery({
    queryKey: ME_QUERY_KEY,
    queryFn: async () => {
      try {
        return await authApi.me()
      } catch (error) {
        if (error instanceof ApiError && (error.status === 401 || error.status === 403)) return null
        throw error
      }
    },
    staleTime: 5 * 60_000,
    retry: (count, error) => !(error instanceof ApiError && error.status < 500) && count < 2,
  })

  /**
   * Replaces the session user and drops every other cached query. The session
   * query itself is kept: clearing the whole cache would leave the mounted
   * observer attached to a removed query, still reporting the previous user.
   */
  const switchSession = useCallback(
    (user: User | null) => {
      queryClient.removeQueries({ predicate: (query) => query.queryKey[0] !== ME_QUERY_KEY[0] })
      queryClient.setQueryData(ME_QUERY_KEY, user)
    },
    [queryClient],
  )

  const login = useCallback(
    async (input: LoginInput) => {
      const user = await authApi.login(input)
      switchSession(user)

      return user
    },
    [switchSession],
  )

  const logout = useCallback(async () => {
    try {
      await authApi.logout()
    } finally {
      switchSession(null)
    }
  }, [switchSession])

  useEffect(() => {
    const onExpired = () => {
      if (queryClient.getQueryData(ME_QUERY_KEY)) {
        switchSession(null)
        window.location.assign('/auth/session-expired')
      }
    }
    window.addEventListener('auth:expired', onExpired)

    return () => window.removeEventListener('auth:expired', onExpired)
  }, [queryClient, switchSession])

  const value = useMemo<AuthContextValue>(
    () => ({ user: me.data ?? null, isLoading: me.isLoading, login, logout, refresh: () => me.refetch() }),
    [me, login, logout],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth(): AuthContextValue {
  const context = useContext(AuthContext)
  if (!context) throw new Error('useAuth must be used inside AuthProvider')

  return context
}
