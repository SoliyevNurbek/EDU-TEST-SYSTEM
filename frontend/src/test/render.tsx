import { render } from '@testing-library/react'
import { MemoryRouter, useLocation, useRoutes } from 'react-router-dom'
import { AppProviders } from '@/app/providers/AppProviders'
import { createQueryClient } from '@/app/providers/queryClient'
import { routes } from '@/app/router/routes'

/** Latest location, so tests can assert on redirects. */
export const location = { pathname: '', search: '' }

function Routes() {
  const current = useLocation()
  location.pathname = current.pathname
  location.search = current.search

  return useRoutes(routes)
}

/**
 * Renders the real route tree at a given URL with fresh providers.
 * (MemoryRouter + useRoutes: the data router builds fetch Requests, whose
 * AbortSignal is incompatible between jsdom and Node.)
 */
export function renderApp(url: string) {
  const client = createQueryClient()
  client.setDefaultOptions({ queries: { retry: false, staleTime: 0 } })

  return render(
    <AppProviders client={client}>
      <MemoryRouter initialEntries={[url]}>
        <Routes />
      </MemoryRouter>
    </AppProviders>,
  )
}
