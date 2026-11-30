import { api, downloadFile, type ListParams, toQuery } from '@/services/api/client'
import type { AuditLog, DailyPoint, DataEnvelope, Institution, Paginated, PlanUsage, RankingRow, Result } from '@/types/api'

export interface AdminDashboard {
  students: number
  teachers: number
  groups: number
  subjects: number
  tests: { total: number; published: number }
  active_attempts: number
  results_30_days: number
  average_percentage_30_days: number
  daily: DailyPoint[]
  subscription: { status: string; starts_at: string; ends_at: string | null; plan?: { name: string } } | null
  usage: PlanUsage
}

export interface ReportRow {
  id: number
  name: string
  results_count: number
  students_count?: number
  average_percentage: number
}

export interface Reports {
  by_subject: ReportRow[]
  by_group: ReportRow[]
  distribution: Record<'excellent' | 'good' | 'satisfactory' | 'unsatisfactory', number>
  totals: { results: number; average_percentage: number; students_tested: number }
}

export interface InstitutionSettings {
  institution: Institution
  settings: {
    default_test_duration: number
    default_pass_percentage: number
    allow_result_review: boolean
    ranking_visible_to_students: boolean
  }
}

export const adminApi = {
  dashboard: async () => (await api.get<DataEnvelope<AdminDashboard>>('/admin/dashboard')).data.data,
  results: async (params: ListParams = {}) => (await api.get<Paginated<Result>>('/admin/results', { params: toQuery(params) })).data,
  exportResults: (params: ListParams = {}) => downloadFile('/admin/results/export', params, 'results.xlsx'),
  rankings: async (params: { group_id?: number; subject_id?: number; period?: string }) =>
    (await api.get<DataEnvelope<RankingRow[]>>('/admin/rankings', { params })).data.data,
  reports: async () => (await api.get<DataEnvelope<Reports>>('/admin/reports')).data.data,
  auditLogs: async (params: ListParams = {}) => (await api.get<Paginated<AuditLog>>('/admin/audit-logs', { params: toQuery(params) })).data,
  settings: async () => (await api.get<DataEnvelope<InstitutionSettings>>('/admin/settings')).data.data,
  saveSettings: async (input: { institution: Partial<Institution>; settings: InstitutionSettings['settings'] }) =>
    (await api.put<DataEnvelope<InstitutionSettings>>('/admin/settings', input)).data.data,
}
