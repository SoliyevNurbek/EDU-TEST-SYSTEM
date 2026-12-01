import { type QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { useState } from 'react'
import type * as React from 'react'
import { Toaster } from 'sonner'
import { AuthProvider } from './AuthProvider'
import { createQueryClient } from './queryClient'
import { ThemeProvider, useTheme } from './ThemeProvider'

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
