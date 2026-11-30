import { api, type ListParams, toQuery } from '@/services/api/client'
import { resource } from '@/services/api/resource'
import type { AuditLog, DailyPoint, DataEnvelope, Domain, Institution, Paginated, Plan, PlanUsage, Subscription, User } from '@/types/api'

export const institutionsApi = {
  ...resource<Institution, never>('/superadmin/institutions'),
  detail: async (id: number) => (await api.get<{ data: Institution; usage: PlanUsage }>(`/superadmin/institutions/${id}`)).data,
  domains: {
    add: async (institutionId: number, input: { domain: string; is_primary?: boolean }) =>
      (await api.post<DataEnvelope<Domain>>(`/superadmin/institutions/${institutionId}/domains`, input)).data.data,
    update: async (institutionId: number, domainId: number, input: { is_primary?: boolean; verified?: boolean }) =>
      (await api.patch<DataEnvelope<Domain>>(`/superadmin/institutions/${institutionId}/domains/${domainId}`, input)).data.data,
    remove: async (institutionId: number, domainId: number) => api.delete(`/superadmin/institutions/${institutionId}/domains/${domainId}`),
  },
}

export const plansApi = resource<Plan, never>('/superadmin/subscription-plans')

export const subscriptionsApi = {
  list: async (params: ListParams = {}) => (await api.get<Paginated<Subscription>>('/superadmin/subscriptions', { params: toQuery(params) })).data,
  create: async (input: { institution_id: number; subscription_plan_id: number; starts_at: string; ends_at?: string | null }) =>
    (await api.post<DataEnvelope<Subscription>>('/superadmin/subscriptions', input)).data.data,
  update: async (id: number, input: { status?: string; ends_at?: string | null }) =>
    (await api.put<DataEnvelope<Subscription>>(`/superadmin/subscriptions/${id}`, input)).data.data,
}

export const globalUsersApi = {
  list: async (params: ListParams = {}) => (await api.get<Paginated<User>>('/superadmin/users', { params: toQuery(params) })).data,
  setStatus: async (id: number, status: 'active' | 'disabled') => (await api.patch<DataEnvelope<User>>(`/superadmin/users/${id}`, { status })).data.data,
}

export interface PlatformDashboard {
  institutions: { total: number; active: number }
  users: Record<string, number>
  subscriptions: { active: number; expiring_30_days: number }
  tests: number
  attempts_today: number
  active_attempts: number
  recent_institutions: Array<Pick<Institution, 'id' | 'name' | 'code' | 'status' | 'created_at'>>
}

export interface PlatformAnalytics {
  days: number
  daily: DailyPoint[]
  by_institution: Array<{ id: number; name: string; users_count: number; results_count: number }>
}

export interface SystemHealth {
  status: 'ok' | 'degraded'
  checks: Record<string, { ok: boolean; latency_ms: number; error?: string }>
  queue: { connection: string; pending_jobs: number | null; failed_jobs: number | null }
  runtime: Record<string, string>
  checked_at: string
}

export const platformApi = {
  dashboard: async () => (await api.get<DataEnvelope<PlatformDashboard>>('/superadmin/dashboard')).data.data,
  analytics: async (days: number) => (await api.get<DataEnvelope<PlatformAnalytics>>('/superadmin/analytics', { params: { days } })).data.data,
  /** 503 still carries the health payload, so it is read instead of thrown. */
  health: async () => (await api.get<DataEnvelope<SystemHealth>>('/superadmin/health', { validateStatus: (status) => status === 200 || status === 503 })).data.data,
  auditLogs: async (params: ListParams = {}) => (await api.get<Paginated<AuditLog>>('/superadmin/audit-logs', { params: toQuery(params) })).data,
  settings: async <T,>(group: 'general' | 'security') => (await api.get<DataEnvelope<T>>(`/superadmin/settings/${group}`)).data.data,
  saveSettings: async <T,>(group: 'general' | 'security', input: T) => (await api.put<DataEnvelope<T>>(`/superadmin/settings/${group}`, input)).data.data,
}
