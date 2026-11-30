import { api, downloadFile } from '@/services/api/client'
import type { AppNotification, DataEnvelope, ImportReport, RawPaginated } from '@/types/api'

export type ImportArea = 'admin' | 'teacher'
export type ImportType = 'students' | 'teachers' | 'groups' | 'questions'

export const importTypeLabel: Record<ImportType, string> = {
  students: 'Talabalar',
  teachers: 'O‘qituvchilar',
  groups: 'Guruhlar',
  questions: 'Savollar',
}

export const importsApi = {
  template: (area: ImportArea, type: ImportType) => downloadFile(`/${area}/imports/${type}/template`, {}, `${type}-template.xlsx`),
  start: async (area: ImportArea, type: ImportType, file: File) => {
    const body = new FormData()
    body.append('file', file)

    return (await api.post<DataEnvelope<ImportReport>>(`/${area}/imports/${type}`, body)).data.data
  },
  status: async (area: ImportArea, id: number) => (await api.get<DataEnvelope<ImportReport>>(`/${area}/imports/${id}`)).data.data,
}

export const notificationsApi = {
  list: async () => (await api.get<RawPaginated<AppNotification> & { unread_count: number }>('/notifications')).data,
  markRead: async (ids?: string[]) => api.post('/notifications/read', ids ? { ids } : {}),
  announce: async (area: 'superadmin' | 'admin', input: { title: string; body: string; role?: string | null; institution_id?: number | null }) =>
    (await api.post<DataEnvelope<{ recipients: number }>>(`/${area}/announcements`, input)).data.data,
}

/** Server-generated PDF reports. */
export const pdfReports = {
  institution: () => downloadFile('/admin/reports/institution.pdf', {}, 'tashkilot-hisoboti.pdf'),
  group: (id: number, name: string) => downloadFile(`/admin/reports/groups/${id}.pdf`, {}, `guruh-${name}.pdf`),
  student: (id: number, name: string) => downloadFile(`/admin/reports/students/${id}.pdf`, {}, `talaba-${name}.pdf`),
  teacherSummary: () => downloadFile('/teacher/reports/summary.pdf', {}, 'oqituvchi-hisoboti.pdf'),
  test: (id: number, title: string) => downloadFile(`/teacher/tests/${id}/report.pdf`, {}, `test-${title}.pdf`),
}
