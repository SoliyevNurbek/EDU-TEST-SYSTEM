import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import type * as React from 'react'
import { MemoryRouter } from 'react-router-dom'
import { importsApi } from '@/features/imports/api'
import { apiUrl, csrfUrl, server } from '@/test/server'
import type { ImportReport, PlanUsage } from '@/types/api'
import { ImportPanel } from './ImportPanel'
import { NotificationsPage } from './Notifications'
import { UsageCard } from './UsageCard'

function wrap(ui: React.ReactNode) {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })

  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter>{ui}</MemoryRouter>
    </QueryClientProvider>,
  )
}

const report = (overrides: Partial<ImportReport>): ImportReport => ({ id: 9, type: 'students', status: 'completed', file: 's.xlsx', total: 2, created: 2, failed: 0, errors: [], finished_at: null, ...overrides })

describe('ImportPanel', () => {
  // The multipart upload itself is stubbed: MSW cannot read a jsdom FormData/File body on
  // every Node version (the request hangs on Node 22). Status polling still goes through MSW.
  afterEach(() => vi.restoreAllMocks())

  const file = () => new File(['x'], 'students.xlsx', { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' })

  it('shows row-level errors and that nothing was written', async () => {
    const start = vi.spyOn(importsApi, 'start').mockResolvedValue(
      report({ status: 'failed', created: 0, failed: 1, errors: [{ line: 3, errors: ['Duplicate email "a@b.uz" (also on line 2).'] }] }),
    )
    wrap(<ImportPanel area="admin" type="students" invalidate={['students']} />)
    const user = userEvent.setup()

    await user.upload(screen.getByLabelText('XLSX fayl'), file())
    await user.click(screen.getByRole('button', { name: /Yuklash/ }))

    expect(await screen.findByText(/hech narsa yozilmadi/)).toBeInTheDocument()
    expect(start).toHaveBeenCalledWith('admin', 'students', expect.objectContaining({ name: 'students.xlsx' }))
    expect(screen.getByText(/3-qator: Duplicate email/)).toBeInTheDocument()
  })

  it('polls a queued import until it completes', async () => {
    let polls = 0
    vi.spyOn(importsApi, 'start').mockResolvedValue(report({ status: 'queued', created: 0, total: 500 }))
    server.use(
      http.get(apiUrl('/admin/imports/9'), () => {
        polls += 1

        return HttpResponse.json({ data: polls < 2 ? report({ status: 'processing', created: 0, total: 500 }) : report({ total: 500, created: 500 }) })
      }),
    )
    wrap(<ImportPanel area="admin" type="students" invalidate={['students']} />)
    const user = userEvent.setup()

    await user.upload(screen.getByLabelText('XLSX fayl'), file())
    await user.click(screen.getByRole('button', { name: /Yuklash/ }))

    expect(await screen.findByText(/Qayta ishlanmoqda/)).toBeInTheDocument()
    await waitFor(() => expect(screen.getByText('Qo‘shildi: 500 / 500')).toBeInTheDocument(), { timeout: 8000 })
  }, 15000)
})

describe('UsageCard', () => {
  it('shows usage against limits and plan features', () => {
    const usage: PlanUsage = {
      plan: { id: 1, name: 'Standard', code: 'standard' },
      ends_at: null,
      features: ['excel_import', 'pdf_reports'],
      limits: { students: { used: 500, limit: 500 }, teachers: { used: 3, limit: 50 }, groups: { used: 2, limit: null }, tests: { used: 0, limit: 10 }, storage_mb: { used: 1.5, limit: 2048 } },
    }
    wrap(<UsageCard usage={usage} />)

    expect(screen.getByText('Tarif: Standard')).toBeInTheDocument()
    expect(screen.getByText('500 / 500')).toHaveClass('text-destructive')
    expect(screen.getByText('2 / ∞')).toBeInTheDocument()
    expect(screen.getByText('PDF hisobotlar')).toBeInTheDocument()
  })

  it('warns when there is no active subscription', () => {
    wrap(<UsageCard usage={{ plan: null, ends_at: null, features: [], limits: { students: { used: 0, limit: null }, teachers: { used: 0, limit: null }, groups: { used: 0, limit: null }, tests: { used: 0, limit: null }, storage_mb: { used: 0, limit: null } } }} />)

    expect(screen.getByText('Faol obuna yo‘q')).toBeInTheDocument()
  })
})

describe('NotificationsPage', () => {
  it('renders each notification kind from the API and marks them read', async () => {
    let marked = false
    server.use(
      http.get(csrfUrl, () => new HttpResponse(null, { status: 204 })),
      http.get(apiUrl('/notifications'), () =>
        HttpResponse.json({
          data: [
            { id: 'a', type: 'x', read_at: null, created_at: '2026-11-26T10:00:00Z', data: { kind: 'result_ready', title: 'Algebra', percentage: 80, result_id: 4 } },
            { id: 'b', type: 'x', read_at: null, created_at: '2026-11-26T09:00:00Z', data: { kind: 'system', title: 'Texnik ishlar', body: 'Shanba kuni', sender: 'Admin' } },
          ],
          current_page: 1, last_page: 1, per_page: 20, total: 2, from: 1, to: 2, unread_count: marked ? 0 : 2,
        }),
      ),
      http.post(apiUrl('/notifications/read'), () => {
        marked = true

        return HttpResponse.json({ message: 'ok' })
      }),
    )
    wrap(<NotificationsPage />)
    const user = userEvent.setup()

    expect(await screen.findByText('Natija tayyor: Algebra')).toBeInTheDocument()
    expect(screen.getByText(/Natija: 80%/)).toBeInTheDocument()
    expect(screen.getByText('Texnik ishlar')).toBeInTheDocument()

    await user.click(screen.getByRole('button', { name: /o‘qilgan deb belgilash/ }))
    await waitFor(() => expect(marked).toBe(true))
  })
})
