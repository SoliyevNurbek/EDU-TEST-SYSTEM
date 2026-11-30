import { http, HttpResponse } from 'msw'
import { setupServer } from 'msw/node'
import { env } from '@/lib/env'

/** MSW server for tests only — it stands in for the backend in jsdom, never in the app. */
export const apiUrl = (path: string) => `${env.apiUrl}${path}`
export const csrfUrl = `${env.apiBaseUrl}/sanctum/csrf-cookie`

/** Requests every authenticated screen makes (header notification bell). */
const defaultHandlers = [
  http.get(apiUrl('/notifications'), () => HttpResponse.json({ data: [], current_page: 1, last_page: 1, per_page: 20, total: 0, from: null, to: null, unread_count: 0 })),
]

export const server = setupServer(...defaultHandlers)
