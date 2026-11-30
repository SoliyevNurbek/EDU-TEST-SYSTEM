import { screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { http, HttpResponse } from 'msw'
import { apiUrl, csrfUrl, server } from '@/test/server'
import { location, renderApp } from '@/test/render'
import type { User } from '@/types/api'

const student: User = {
  id: 7,
  name: 'Ali Valiyev',
  email: 'ali@example.com',
  student_number: 'ST000001',
  phone: null,
  status: 'active',
  role: 'student',
  institution_id: 1,
  institution: { id: 1, name: 'Sample College', code: 'SAMPLE' },
  last_login_at: null,
  created_at: null,
}

const studentDashboard = { available_tests: 2, in_progress: [], tests_taken: 0, average_percentage: 0, best_percentage: 0, recent_results: [], groups: [{ id: 1, name: 'M-101' }] }

describe('authentication and role routing', () => {
  it('redirects guests from a protected area to the login page', async () => {
    server.use(http.get(apiUrl('/auth/me'), () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })))

    renderApp('/admin/students')

    expect(await screen.findByRole('heading', { name: 'Tizimga kirish' })).toBeInTheDocument()
    expect(location.pathname).toBe('/auth/login')
    expect(location.search).toContain('redirect=%2Fadmin%2Fstudents')
  })

  it('validates the form, fetches the CSRF cookie, logs in and lands on the role dashboard', async () => {
    let csrfFetched = false
    let loginBody: unknown = null
    server.use(
      http.get(apiUrl('/auth/me'), () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })),
      http.get(csrfUrl, () => {
        csrfFetched = true

        return new HttpResponse(null, { status: 204 })
      }),
      http.post(apiUrl('/auth/login'), async ({ request }) => {
        loginBody = await request.json()

        return HttpResponse.json({ data: student })
      }),
      http.get(apiUrl('/student/dashboard'), () => HttpResponse.json({ data: studentDashboard })),
    )

    renderApp('/auth/login')
    const user = userEvent.setup()

    await user.click(await screen.findByRole('button', { name: 'Kirish' }))
    expect(await screen.findByText('Email yoki student raqamini kiriting')).toBeInTheDocument()

    await user.type(screen.getByLabelText('Email yoki student raqami'), 'ST000001')
    await user.type(screen.getByLabelText('Parol'), 'password')
    await user.click(screen.getByRole('button', { name: 'Kirish' }))

    await waitFor(() => expect(location.pathname).toBe('/student'))
    expect(csrfFetched).toBe(true)
    expect(loginBody).toMatchObject({ login: 'ST000001', password: 'password' })
    expect(await screen.findByText('Guruh: M-101', {}, { timeout: 8000 })).toBeInTheDocument()
  })

  it('shows server validation errors next to the field', async () => {
    server.use(
      http.get(apiUrl('/auth/me'), () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })),
      http.get(csrfUrl, () => new HttpResponse(null, { status: 204 })),
      http.post(apiUrl('/auth/login'), () => HttpResponse.json({ message: 'Invalid', errors: { login: ['These credentials do not match our records.'] } }, { status: 422 })),
    )

    renderApp('/auth/login')
    const user = userEvent.setup()
    await user.type(await screen.findByLabelText('Email yoki student raqami'), 'nobody')
    await user.type(screen.getByLabelText('Parol'), 'wrong')
    await user.click(screen.getByRole('button', { name: 'Kirish' }))

    expect(await screen.findByText('These credentials do not match our records.')).toBeInTheDocument()
  })

  it('sends a user of another role to the unauthorized page', async () => {
    server.use(http.get(apiUrl('/auth/me'), () => HttpResponse.json({ data: student })))

    renderApp('/admin')

    expect(await screen.findByText('Ruxsat yo‘q')).toBeInTheDocument()
    expect(location.pathname).toBe('/auth/unauthorized')
  })
})
