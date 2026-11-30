import { api, type ListParams, toQuery } from '@/services/api/client'
import type { Attempt, DataEnvelope, EduTest, Paginated, RankingRow, Result, ResultBreakdownItem } from '@/types/api'

export interface StudentDashboard {
  available_tests: number
  in_progress: Array<{ id: number; test: string | null; expires_at: string }>
  tests_taken: number
  average_percentage: number
  best_percentage: number
  recent_results: Result[]
  groups: Array<{ id: number; name: string }>
}

export interface SavedAnswer {
  question_id: number
  selected_option_ids: number[]
  saved_at: string | null
  remaining_seconds: number
}

export const studentApi = {
  dashboard: async () => (await api.get<DataEnvelope<StudentDashboard>>('/student/dashboard')).data.data,
  tests: async (params: ListParams = {}) => (await api.get<Paginated<EduTest>>('/student/tests', { params: toQuery(params) })).data,
  /** Starts a new attempt or resumes the one in progress. */
  start: async (testId: number) => (await api.post<DataEnvelope<Attempt>>(`/student/tests/${testId}/attempts`)).data.data,
  attempt: async (attemptId: number) => (await api.get<DataEnvelope<Attempt>>(`/student/attempts/${attemptId}`)).data.data,
  /** Idempotent autosave: the key makes retries after network failures harmless. */
  saveAnswer: async (attemptId: number, questionId: number, optionIds: number[], idempotencyKey: string) =>
    (
      await api.put<DataEnvelope<SavedAnswer>>(
        `/student/attempts/${attemptId}/answers`,
        { question_id: questionId, selected_option_ids: optionIds },
        { headers: { 'Idempotency-Key': idempotencyKey } },
      )
    ).data.data,
  submit: async (attemptId: number) => (await api.post<{ data: Result; show_results: boolean }>(`/student/attempts/${attemptId}/submit`)).data,
  attempts: async (params: ListParams = {}) => (await api.get<Paginated<Attempt>>('/student/attempts', { params: toQuery(params) })).data,
  results: async (params: ListParams = {}) => (await api.get<Paginated<Result>>('/student/results', { params: toQuery(params) })).data,
  result: async (id: number) => (await api.get<{ data: Result; breakdown: ResultBreakdownItem[] | null }>(`/student/results/${id}`)).data,
  rankings: async (group: boolean) =>
    (await api.get<DataEnvelope<{ top: RankingRow[]; me: RankingRow | null; scope: 'group' | 'institution' }>>('/student/rankings', { params: { group: group ? 1 : 0 } })).data.data,
}
