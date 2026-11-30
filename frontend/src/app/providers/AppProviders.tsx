import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { useState } from 'react'
import type * as React from 'react'
import { Toaster } from 'sonner'
import { ApiError } from '@/services/api/client'
import { AuthProvider } from './AuthProvider'
import { ThemeProvider, useTheme } from './ThemeProvider'

export function createQueryClient(): QueryClient {
  return new QueryClient({
    defaultOptions: {
      queries: {
        staleTime: 30_000,
        refetchOnWindowFocus: false,
        retry: (count, error) => !(error instanceof ApiError && error.status >= 400 && error.status < 500) && count < 2,
      },
      mutations: { retry: false },
    },
  })
}

function ThemedToaster() {
  const { theme } = useTheme()

  return <Toaster theme={theme} position="top-center" richColors closeButton />
}

export function AppProviders({ children, client }: { children: React.ReactNode; client?: QueryClient }) {
  const [queryClient] = useState(() => client ?? createQueryClient())

  return (
    <ThemeProvider>
      <QueryClientProvider client={queryClient}>
        <AuthProvider>
          {children}
          <ThemedToaster />
        </AuthProvider>
      </QueryClientProvider>
    </ThemeProvider>
  )
}
