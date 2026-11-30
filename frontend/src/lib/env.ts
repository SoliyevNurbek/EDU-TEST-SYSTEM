/**
 * Public build-time configuration. VITE_* values end up in the browser bundle,
 * so they must never contain secrets.
 */
const apiBaseUrl = (import.meta.env.VITE_API_BASE_URL ?? 'http://localhost:8000').replace(/\/+$/, '')

export const env = {
  apiBaseUrl,
  apiUrl: `${apiBaseUrl}/api/v1`,
  appName: import.meta.env.VITE_APP_NAME ?? 'EDU Test',
  appEnv: import.meta.env.VITE_APP_ENV ?? 'local',
} as const
