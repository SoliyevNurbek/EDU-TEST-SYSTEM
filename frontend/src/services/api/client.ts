import axios, { AxiosError, type AxiosRequestConfig } from 'axios'
import { env } from '@/lib/env'
import type { ApiErrorBody } from '@/types/api'

/**
 * Axios instance for /api/v1. Authentication is the Sanctum session cookie:
 * credentials are always sent and the XSRF-TOKEN cookie is echoed as a header,
 * also across subdomains (app.* -> api.*). No token is kept in localStorage.
 */
export const api = axios.create({
  baseURL: env.apiUrl,
  withCredentials: true,
  withXSRFToken: true,
  xsrfCookieName: 'XSRF-TOKEN',
  xsrfHeaderName: 'X-XSRF-TOKEN',
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
  timeout: 30000,
})

let csrfRequest: Promise<unknown> | null = null

/** Obtains the CSRF cookie once per page load (and again after a 419). */
export function ensureCsrfCookie(force = false): Promise<unknown> {
  if (!csrfRequest || force) {
    csrfRequest = axios
      .get(`${env.apiBaseUrl}/sanctum/csrf-cookie`, { withCredentials: true, headers: { Accept: 'application/json' } })
      .catch((error) => {
        csrfRequest = null
        throw error
      })
  }

  return csrfRequest
}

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

type RetriableConfig = AxiosRequestConfig & { _csrfRetried?: boolean }

const unsafeMethods = ['post', 'put', 'patch', 'delete']

api.interceptors.request.use(async (config) => {
  if (unsafeMethods.includes((config.method ?? 'get').toLowerCase())) {
    await ensureCsrfCookie()
  }

  return config
})

api.interceptors.response.use(
  (response) => response,
  async (error: AxiosError<ApiErrorBody>) => {
    const config = error.config as RetriableConfig | undefined
    const status = error.response?.status ?? 0

    if (status === 419 && config && !config._csrfRetried) {
      config._csrfRetried = true
      await ensureCsrfCookie(true)

      return api.request(config)
    }

    if (status === 401 && !config?.url?.endsWith('/auth/me')) {
      window.dispatchEvent(new CustomEvent('auth:expired'))
    }

    let body = error.response?.data as ApiErrorBody | Blob | undefined

    // File downloads use responseType "blob", so error bodies arrive as a Blob.
    if (body instanceof Blob) {
      try {
        body = JSON.parse(await body.text()) as ApiErrorBody
      } catch {
        body = undefined
      }
    }

    const message =
      body && typeof body === 'object' && 'message' in body && body.message
        ? body.message
        : status === 0
          ? 'Server bilan aloqa yo‘q. Internet aloqasini tekshiring.'
          : `So‘rov bajarilmadi (${status}).`

    return Promise.reject(new ApiError(status, message, body?.errors ?? {}))
  },
)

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
