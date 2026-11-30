import { api, downloadFile, type ListParams } from '@/services/api/client'
import { resource } from '@/services/api/resource'
import type { DataEnvelope, Result, User } from '@/types/api'

export interface MemberInput {
  name: string
  email: string
  student_number?: string | null
  phone?: string | null
  status?: 'active' | 'disabled'
  password?: string
  group_id?: number | null
}

export const studentsApi = {
  ...resource<User, MemberInput>('/admin/students'),
  detail: async (id: number) =>
    (await api.get<{ data: User; results: Result[]; summary: { tests_taken: number; average_percentage: number } }>(`/admin/students/${id}`)).data,
  export: (params: ListParams = {}) => downloadFile('/admin/students/export', params, 'students.xlsx'),
}

export const teachersApi = {
  ...resource<User, MemberInput>('/admin/teachers'),
  assign: async (teacherId: number, input: { subject_id: number; group_id?: number | null }) =>
    (await api.post<DataEnvelope<User>>(`/admin/teachers/${teacherId}/assignments`, input)).data.data,
  unassign: async (teacherId: number, assignmentId: number) =>
    (await api.delete<DataEnvelope<User>>(`/admin/teachers/${teacherId}/assignments/${assignmentId}`)).data.data,
}
