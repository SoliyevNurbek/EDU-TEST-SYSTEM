import { env } from '@/lib/env'
import type { ApiErrorBody } from '@/types/api'

export class ApiError extends Error {
  readonly status: number
  readonly errors: Record<string, string[]>

  constructor(status: number, message: string, errors: Record<string, string[]> = {}) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.errors = errors
  }

  get isValidation(): boolean {
    return this.status === 422
  }

  firstError(): string {
    return Object.values(this.errors)[0]?.[0] ?? this.message
  }
}

type QueryValue = string | number | boolean | null | undefined

export interface RequestOptions {
  params?: Record<string, unknown>
  headers?: Record<string, string>
  responseType?: 'json' | 'blob'
  /** Statuses that resolve instead of throwing (default: 2xx). */
  validateStatus?: (status: number) => boolean
}

export interface ApiResponse<T> {
  data: T
  status: number
}

const timeoutMs = 30_000
const unsafeMethods = ['POST', 'PUT', 'PATCH', 'DELETE']

// A tunnel or proxy reconnecting takes ~15 s; only requests that are safe to send twice are retried.
const retryDelaysMs = [1_000, 2_000, 4_000, 6_000, 8_000]
const gatewayStatuses = [502, 504, 530]

let csrfRequest: Promise<unknown> | null = null

const sleep = (ms: number) => new Promise((resolve) => setTimeout(resolve, ms))

/** Re-sends on a network failure (fetch TypeError) or a gateway status; timeouts are not retried. */
async function withRetry(send: () => Promise<Response>): Promise<Response> {
  for (let attempt = 0; ; attempt += 1) {
    const last = attempt >= retryDelaysMs.length
    try {
      const response = await send()
      if (last || !gatewayStatuses.includes(response.status)) return response
    } catch (error) {
      if (last || !(error instanceof TypeError)) throw error
    }
    await sleep(retryDelaysMs[attempt])
  }
}

/** Obtains the CSRF cookie once per page load (and again after a 419). */
export function ensureCsrfCookie(force = false): Promise<unknown> {
  if (!csrfRequest || force) {
    csrfRequest = withRetry(() => fetch(`${env.apiBaseUrl}/sanctum/csrf-cookie`, { credentials: 'include', headers: { Accept: 'application/json' } }))
      .catch(() => {
        throw toApiError(0, undefined)
      })
      .then((response) => {
        if (!response.ok) throw new ApiError(response.status, `So‘rov bajarilmadi (${response.status}).`)

        return response
      })
      .catch((error) => {
        csrfRequest = null
        throw error
      })
  }

  return csrfRequest
}

function readCookie(name: string): string | null {
  const match = document.cookie.match(new RegExp(`(?:^|; )${name}=([^;]*)`))

  return match ? decodeURIComponent(match[1]) : null
}

function buildUrl(path: string, params?: Record<string, unknown>): string {
  const url = /^https?:\/\//.test(path) ? path : `${env.apiUrl}${path}`
  const search = new URLSearchParams()

  for (const [key, value] of Object.entries(params ?? {})) {
    if (value !== undefined && value !== null) search.append(key, String(value as QueryValue))
  }

  const query = search.toString()

  return query ? `${url}${url.includes('?') ? '&' : '?'}${query}` : url
}

async function readBody(response: Response, responseType: RequestOptions['responseType']): Promise<unknown> {
  if (responseType === 'blob' && response.ok) return response.blob()

  const text = await response.text()
  if (!text) return ''

  try {
    return JSON.parse(text) as unknown
  } catch {
    return text
  }
}

function toApiError(status: number, body: unknown): ApiError {
  const errorBody = body && typeof body === 'object' ? (body as ApiErrorBody) : undefined
  const message = errorBody?.message
    ? errorBody.message
    : status === 0
      ? 'Server bilan aloqa yo‘q. Internet aloqasini tekshiring.'
      : status === 503 || gatewayStatuses.includes(status)
        ? 'Server vaqtincha javob bermayapti. Birozdan keyin qayta urinib ko‘ring.'
        : `So‘rov bajarilmadi (${status}).`

  return new ApiError(status, message, errorBody?.errors ?? {})
}

/**
 * Minimal fetch client for /api/v1. Authentication is the Sanctum session cookie:
 * credentials are always sent and the XSRF-TOKEN cookie is echoed as a header,
 * also across subdomains (app.* -> api.*). No token is kept in localStorage.
 */
async function request<T>(method: string, path: string, body?: unknown, options: RequestOptions = {}, csrfRetried = false): Promise<ApiResponse<T>> {
  if (unsafeMethods.includes(method)) await ensureCsrfCookie()

  const headers: Record<string, string> = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...options.headers }
  const xsrf = readCookie('XSRF-TOKEN')
  if (xsrf) headers['X-XSRF-TOKEN'] = xsrf

  let payload: BodyInit | undefined
  if (body instanceof FormData || body instanceof Blob) {
    payload = body
  } else if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
    payload = JSON.stringify(body)
  }

  // Timeout via a race rather than an AbortSignal: a signal from another realm (jsdom in tests) is rejected by fetch.
  const send = async (): Promise<Response> => {
    let timer: ReturnType<typeof setTimeout> | undefined
    const timeout = new Promise<never>((_, reject) => {
      timer = setTimeout(() => reject(new Error('timeout')), timeoutMs)
    })
    try {
      return await Promise.race([fetch(buildUrl(path, options.params), { method, headers, body: payload, credentials: 'include' }), timeout])
    } finally {
      clearTimeout(timer)
    }
  }
  let response: Response

  try {
    response = method === 'GET' ? await withRetry(send) : await send()
  } catch {
    throw toApiError(0, undefined)
  }

  if (response.status === 419 && !csrfRetried) {
    await ensureCsrfCookie(true)

    return request<T>(method, path, body, options, true)
  }

  if (response.status === 401 && !path.endsWith('/auth/me')) {
    window.dispatchEvent(new CustomEvent('auth:expired'))
  }

  const data = await readBody(response, options.responseType)

  const accepted = options.validateStatus ? options.validateStatus(response.status) : response.ok
  if (!accepted) throw toApiError(response.status, data)

  return { data: data as T, status: response.status }
}

export const api = {
  get: <T = unknown>(path: string, options?: RequestOptions) => request<T>('GET', path, undefined, options),
  delete: <T = unknown>(path: string, options?: RequestOptions) => request<T>('DELETE', path, undefined, options),
  post: <T = unknown>(path: string, body?: unknown, options?: RequestOptions) => request<T>('POST', path, body, options),
  put: <T = unknown>(path: string, body?: unknown, options?: RequestOptions) => request<T>('PUT', path, body, options),
  patch: <T = unknown>(path: string, body?: unknown, options?: RequestOptions) => request<T>('PATCH', path, body, options),
}

/** Query-string params in the shared list contract (?search, ?filter[x], ?sort, ?page, ?per_page). */
export interface ListParams {
  search?: string
  sort?: string
  page?: number
  per_page?: number
  all?: boolean
  filter?: Record<string, string | number | boolean | null | undefined>
  [key: string]: unknown
}

export function toQuery(params: ListParams = {}): Record<string, unknown> {
  const { filter, all, ...rest } = params
  const query: Record<string, unknown> = {}

  for (const [key, value] of Object.entries(rest)) {
    if (value !== undefined && value !== null && value !== '') query[key] = value
  }

  if (all) query.all = 1

  for (const [key, value] of Object.entries(filter ?? {})) {
    if (value !== undefined && value !== null && value !== '') query[`filter[${key}]`] = value
  }

  return query
}

/** Downloads a file endpoint (CSV export) with the session cookie and saves it. */
export async function downloadFile(path: string, params: ListParams = {}, filename = 'export.csv'): Promise<void> {
  const response = await api.get<Blob>(path, { params: toQuery(params), responseType: 'blob' })
  const url = URL.createObjectURL(response.data)
  const link = document.createElement('a')
  link.href = url
  link.download = filename
  document.body.appendChild(link)
  link.click()
  link.remove()
  URL.revokeObjectURL(url)
}
