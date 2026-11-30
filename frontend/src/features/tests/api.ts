import type { Option } from '@/components/forms/FormFields'
import { api, downloadFile, type ListParams, toQuery } from '@/services/api/client'
import { resource } from '@/services/api/resource'
import type { Attempt, CatalogItem, DataEnvelope, EduTest, Group, Paginated, Question, QuestionCategory, RankingRow, Result, Subject, TestStatus } from '@/types/api'

export interface TestInput {
  subject_id: number
  title: string
  description?: string | null
  type: EduTest['type']
  question_count: number
  duration_minutes: number
  attempt_limit: number
  pass_percentage: number
  starts_at?: string | null
  ends_at?: string | null
  randomize_questions: boolean
  randomize_options: boolean
  show_results: boolean
  question_ids?: number[]
}

export interface QuestionInput {
  subject_id: number
  category_id?: number | null
  prompt: string
  type: Question['type']
  difficulty: Question['difficulty']
  points: number
  explanation?: string | null
  options: Array<{ text: string; is_correct: boolean }>
}

export const teacherTestsApi = {
  ...resource<EduTest, TestInput>('/teacher/tests'),
  publish: async (id: number) => (await api.post<DataEnvelope<EduTest>>(`/teacher/tests/${id}/publish`)).data.data,
  close: async (id: number) => (await api.post<DataEnvelope<EduTest>>(`/teacher/tests/${id}/close`)).data.data,
  assign: async (id: number, input: { group_ids?: number[]; student_ids?: number[] }) =>
    (await api.post<DataEnvelope<EduTest>>(`/teacher/tests/${id}/assignments`, input)).data.data,
  unassign: async (id: number, assignmentId: number) => (await api.delete<DataEnvelope<EduTest>>(`/teacher/tests/${id}/assignments/${assignmentId}`)).data.data,
  analytics: async (id: number) =>
    (await api.get<DataEnvelope<Array<{ question_id: number; prompt: string; seen: number; answered: number; correct: number; correct_rate: number }>>>(`/teacher/tests/${id}/analytics`)).data.data,
}

export const questionsApi = {
  ...resource<Question, QuestionInput>('/teacher/questions'),
  uploadImage: async (id: number, file: File) => {
    const body = new FormData()
    body.append('image', file)

    return (await api.post<DataEnvelope<Question>>(`/teacher/questions/${id}/image`, body)).data.data
  },
  removeImage: async (id: number) => (await api.delete<DataEnvelope<Question>>(`/teacher/questions/${id}/image`)).data.data,
}
export const categoriesApi = resource<QuestionCategory, never>('/teacher/question-categories')

export interface TeacherDashboard {
  subjects: number
  groups: number
  questions: number
  tests: { total: number; published: number; draft: number }
  active_attempts: number
  results: number
  average_percentage: number
  recent_results: Result[]
  upcoming_tests: Array<Pick<EduTest, 'id' | 'title' | 'starts_at' | 'ends_at'>>
}

export interface PerformanceRow {
  student_id: number
  name: string
  student_number: string | null
  results_count: number
  average_percentage: number
  best_percentage: number
  worst_percentage: number
}

export const teacherApi = {
  dashboard: async () => (await api.get<DataEnvelope<TeacherDashboard>>('/teacher/dashboard')).data.data,
  subjects: async () => (await api.get<DataEnvelope<Subject[]>>('/teacher/subjects')).data.data,
  groups: async () => (await api.get<DataEnvelope<Group[]>>('/teacher/groups')).data.data,
  groupStudents: async (groupId: number) =>
    (await api.get<DataEnvelope<Array<{ id: number; name: string; student_number: string | null; results_count: number; average_percentage: number }>>>(`/teacher/groups/${groupId}/students`)).data.data,
  activeAttempts: async (params: ListParams = {}) => (await api.get<Paginated<Attempt>>('/teacher/active-attempts', { params: toQuery(params) })).data,
  results: async (params: ListParams = {}) => (await api.get<Paginated<Result>>('/teacher/results', { params: toQuery(params) })).data,
  exportResults: (params: ListParams = {}) => downloadFile('/teacher/results/export', params, 'results.xlsx'),
  performance: async (groupId?: number) => (await api.get<DataEnvelope<PerformanceRow[]>>('/teacher/performance', { params: { group_id: groupId || undefined } })).data.data,
  rankings: async (params: { group_id?: number; subject_id?: number }) => (await api.get<DataEnvelope<RankingRow[]>>('/teacher/rankings', { params })).data.data,
}

export const teacherOptions = {
  subjects: { key: ['teacher-options', 'subjects'], fn: async (): Promise<Option[]> => (await teacherApi.subjects()).map((s) => ({ value: s.id, label: s.name })) },
  groups: { key: ['teacher-options', 'groups'], fn: async (): Promise<Option[]> => (await teacherApi.groups()).map((g) => ({ value: g.id, label: g.name })) },
  categories: {
    key: ['teacher-options', 'categories'],
    fn: async (): Promise<Option[]> => (await categoriesApi.all()).map((c: CatalogItem) => ({ value: c.id, label: c.name })),
  },
}

export const adminTestsApi = {
  list: async (params: ListParams = {}) => (await api.get<Paginated<EduTest>>('/admin/tests', { params: toQuery(params) })).data,
  get: async (id: number) => (await api.get<DataEnvelope<EduTest>>(`/admin/tests/${id}`)).data.data,
  setStatus: async (id: number, status: TestStatus) => (await api.patch<DataEnvelope<EduTest>>(`/admin/tests/${id}/status`, { status })).data.data,
  monitoring: async (params: ListParams = {}) => (await api.get<Paginated<Attempt>>('/admin/monitoring', { params: toQuery(params) })).data,
}

export const testTypeLabel: Record<EduTest['type'], string> = {
  weekly: 'Haftalik',
  monthly: 'Oylik',
  midterm: 'Oraliq',
  final: 'Yakuniy',
  practice: 'Mashq',
}

export const questionTypeLabel: Record<Question['type'], string> = {
  single_choice: 'Bitta javob',
  multiple_choice: 'Bir nechta javob',
  true_false: 'To‘g‘ri / Noto‘g‘ri',
}

export const difficultyLabel: Record<Question['difficulty'], string> = { easy: 'Oson', medium: 'O‘rta', hard: 'Qiyin' }
