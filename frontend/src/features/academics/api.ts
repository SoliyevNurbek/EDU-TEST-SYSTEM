import type { Option } from '@/components/forms/FormFields'
import { api, type ListParams, toQuery } from '@/services/api/client'
import { resource } from '@/services/api/resource'
import type { AcademicYear, Direction, Group, RawPaginated, Subject } from '@/types/api'

export const directionsApi = resource<Direction, never>('/admin/directions')
export const subjectsApi = resource<Subject, never>('/admin/subjects')
export const groupsApi = resource<Group, never>('/admin/groups')
export const academicYearsApi = resource<AcademicYear, never>('/admin/academic-years')

export interface Enrollment {
  id: number
  status: string
  student: { id: number; name: string; student_number: string | null } | null
  group: { id: number; name: string } | null
  academic_year: { id: number; name: string } | null
  created_at: string
}

export const enrollmentsApi = {
  list: async (params: ListParams = {}) => (await api.get<RawPaginated<Enrollment>>('/admin/enrollments', { params: toQuery(params) })).data,
  enroll: async (groupId: number, studentIds: number[]) =>
    (await api.post<{ data: { enrolled: number } }>('/admin/enrollments', { group_id: groupId, student_ids: studentIds })).data.data,
  withdraw: async (id: number) => api.delete(`/admin/enrollments/${id}`),
}

/** Option loaders shared by admin forms and filters. */
export const adminOptions = {
  subjects: { key: ['options', 'subjects'], fn: async (): Promise<Option[]> => (await subjectsApi.all()).map((s) => ({ value: s.id, label: `${s.name} (${s.code})` })) },
  directions: { key: ['options', 'directions'], fn: async (): Promise<Option[]> => (await directionsApi.all()).map((d) => ({ value: d.id, label: d.name })) },
  groups: { key: ['options', 'groups'], fn: async (): Promise<Option[]> => (await groupsApi.all()).map((g) => ({ value: g.id, label: g.name })) },
  academicYears: { key: ['options', 'academic-years'], fn: async (): Promise<Option[]> => (await academicYearsApi.all()).map((y) => ({ value: y.id, label: y.name })) },
}
