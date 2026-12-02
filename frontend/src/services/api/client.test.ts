import { http, HttpResponse } from 'msw'
import { api, ApiError, toQuery } from '@/services/api/client'
import { apiUrl, csrfUrl, server } from '@/test/server'

describe('api client', () => {
  afterEach(() => {
    document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT; path=/'
  })

  it('serializes list params and skips empty values', async () => {
    let seen = ''
    server.use(
      http.get(apiUrl('/items'), ({ request }) => {
        seen = new URL(request.url).search
        return HttpResponse.json({ data: [] })
      }),
    )

    await api.get('/items', { params: toQuery({ search: 'ali', page: 2, filter: { status: 'active', group_id: '' } }) })

    expect(decodeURIComponent(seen)).toBe('?search=ali&page=2&filter[status]=active')
  })

  it('fetches the CSRF cookie before a write and echoes it as X-XSRF-TOKEN', async () => {
    document.cookie = 'XSRF-TOKEN=abc%3D%3D; path=/'
    let header: string | null = null
    let contentType: string | null = null
    server.use(
      http.get(csrfUrl, () => new HttpResponse(null, { status: 204 })),
      http.post(apiUrl('/items'), ({ request }) => {
        header = request.headers.get('X-XSRF-TOKEN')
        contentType = request.headers.get('Content-Type')
        return HttpResponse.json({ data: { id: 1 } }, { status: 201 })
      }),
    )

    const response = await api.post<{ data: { id: number } }>('/items', { name: 'x' })

    expect(response).toEqual({ data: { data: { id: 1 } }, status: 201 })
    expect(header).toBe('abc==')
    expect(contentType).toBe('application/json')
  })

  it('refreshes the CSRF cookie and retries once after a 419', async () => {
    let csrfCalls = 0
    let attempts = 0
    server.use(
      http.get(csrfUrl, () => {
        csrfCalls++
        return new HttpResponse(null, { status: 204 })
      }),
      http.put(apiUrl('/items/1'), () => {
        attempts++
        return attempts === 1 ? HttpResponse.json({ message: 'CSRF token mismatch.' }, { status: 419 }) : HttpResponse.json({ data: { id: 1 } })
      }),
    )

    const response = await api.put('/items/1', { name: 'y' })

    expect(response.status).toBe(200)
    expect(attempts).toBe(2)
    expect(csrfCalls).toBeGreaterThanOrEqual(1)
  })

  it('retries a GET while the gateway is briefly unreachable', async () => {
    let calls = 0
    server.use(
      http.get(apiUrl('/items'), () => {
        calls += 1
        if (calls === 1) return HttpResponse.error()
        if (calls === 2) return new HttpResponse('origin down', { status: 530 })
        return HttpResponse.json({ data: [] })
      }),
    )

    const response = await api.get('/items')

    expect(response.status).toBe(200)
    expect(calls).toBe(3)
  }, 10_000)

  it('never re-sends a write after a network failure and explains it', async () => {
    document.cookie = 'XSRF-TOKEN=abc; path=/'
    let calls = 0
    server.use(
      http.get(csrfUrl, () => new HttpResponse(null, { status: 204 })),
      http.post(apiUrl('/items'), () => {
        calls += 1
        return HttpResponse.error()
      }),
    )

    const error = await api.post('/items', { name: 'x' }).catch((caught: unknown) => caught)

    expect(error).toBeInstanceOf(ApiError)
    expect((error as ApiError).message).toBe('Server bilan aloqa yo‘q. Internet aloqasini tekshiring.')
    expect(calls).toBe(1)
  })

  it('turns a 422 into an ApiError with field errors', async () => {
    server.use(
      http.get(csrfUrl, () => new HttpResponse(null, { status: 204 })),
      http.patch(apiUrl('/items/1'), () => HttpResponse.json({ message: 'Invalid.', errors: { name: ['Name is required.'] } }, { status: 422 })),
    )

    const error = await api.patch('/items/1', {}).catch((caught: unknown) => caught)

    expect(error).toBeInstanceOf(ApiError)
    expect((error as ApiError).isValidation).toBe(true)
    expect((error as ApiError).firstError()).toBe('Name is required.')
  })

  it('announces an expired session on 401 and resolves statuses accepted by validateStatus', async () => {
    const expired = vi.fn()
    window.addEventListener('auth:expired', expired)
    server.use(
      http.get(apiUrl('/private'), () => HttpResponse.json({ message: 'Unauthenticated.' }, { status: 401 })),
      http.get(apiUrl('/health'), () => HttpResponse.json({ data: { ok: false } }, { status: 503 })),
    )

    await expect(api.get('/private')).rejects.toMatchObject({ status: 401, message: 'Unauthenticated.' })
    expect(expired).toHaveBeenCalledTimes(1)
    await expect(api.get('/health', { validateStatus: (status) => status === 503 })).resolves.toEqual({ data: { data: { ok: false } }, status: 503 })

    window.removeEventListener('auth:expired', expired)
  })
})
