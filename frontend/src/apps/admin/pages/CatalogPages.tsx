import { FileText, Upload } from 'lucide-react'
import { useState } from 'react'
import { toast } from 'sonner'
import { z } from '@/lib/zod'
import { errorMessage } from '@/components/forms/serverErrors'
import { ImportDialog } from '@/components/shared/ImportPanel'
import { Button } from '@/components/ui/button'
import { pdfReports } from '@/features/imports/api'
import { CrudPage } from '@/components/shared/CrudPage'
import { Badge } from '@/components/ui/badge'
import { academicYearsApi, adminOptions, directionsApi, groupsApi, subjectsApi } from '@/features/academics/api'
import { formatDate } from '@/lib/utils'
import type { AcademicYear, Direction, Group, Subject } from '@/types/api'

const code = z.string().check(z.trim(), z.minLength(1, 'Kodni kiriting'), z.maxLength(32))
const name = z.string().check(z.trim(), z.minLength(1, 'Nomini kiriting'), z.maxLength(255))

const subjectSchema = z.object({ name, code })

export function SubjectsPage() {
  return (
    <CrudPage<Subject, z.infer<typeof subjectSchema>>
      title="Fanlar"
      description="Tashkilotda o‘qitiladigan fanlar. Savollar banki fanlar bo‘yicha yuritiladi."
      entityLabel="Fan"
      queryKey="subjects"
      resource={subjectsApi}
      defaultSort="name"
      columns={[
        { key: 'name', header: 'Nomi', sortKey: 'name', cell: (row) => <span className="font-medium">{row.name}</span> },
        { key: 'code', header: 'Kod', sortKey: 'code', cell: (row) => <span className="font-mono text-xs">{row.code}</span> },
        { key: 'questions', header: 'Savollar', cell: (row) => row.questions_count ?? 0 },
      ]}
      schema={subjectSchema}
      emptyValues={{ name: '', code: '' }}
      toValues={(row) => ({ name: row.name, code: row.code })}
      toPayload={(values) => values}
      fields={[
        { name: 'name', label: 'Nomi' },
        { name: 'code', label: 'Kod', placeholder: 'MATH' },
      ]}
    />
  )
}

const directionSchema = z.object({ name, code, subject_ids: z.array(z.union([z.string(), z.number()])) })

export function DirectionsPage() {
  return (
    <CrudPage<Direction, z.infer<typeof directionSchema>>
      title="Yo‘nalishlar"
      description="Ta’lim yo‘nalishlari va ularga tegishli fanlar."
      entityLabel="Yo‘nalish"
      queryKey="directions"
      resource={directionsApi}
      defaultSort="name"
      columns={[
        { key: 'name', header: 'Nomi', sortKey: 'name', cell: (row) => <span className="font-medium">{row.name}</span> },
        { key: 'code', header: 'Kod', sortKey: 'code', cell: (row) => <span className="font-mono text-xs">{row.code}</span> },
        {
          key: 'subjects',
          header: 'Fanlar',
          cell: (row) => (
            <div className="flex flex-wrap gap-1">
              {row.subjects?.length ? row.subjects.map((subject) => <Badge key={subject.id} variant="secondary">{subject.name}</Badge>) : '—'}
            </div>
          ),
        },
        { key: 'groups', header: 'Guruhlar', cell: (row) => row.groups_count ?? 0, hideOnMobile: true },
      ]}
      schema={directionSchema}
      emptyValues={{ name: '', code: '', subject_ids: [] }}
      toValues={(row) => ({ name: row.name, code: row.code, subject_ids: row.subjects?.map((subject) => subject.id) ?? [] })}
      toPayload={(values) => ({ ...values, subject_ids: values.subject_ids.map(Number) })}
      fields={[
        { name: 'name', label: 'Nomi' },
        { name: 'code', label: 'Kod' },
        { name: 'subject_ids', label: 'Fanlar', type: 'multiselect', optionsQuery: adminOptions.subjects },
      ]}
    />
  )
}

const yearSchema = z.object({ name, starts_at: z.string().check(z.minLength(1, 'Sanani kiriting')), ends_at: z.string().check(z.minLength(1, 'Sanani kiriting')), is_current: z.boolean() }).check(z.refine((value) => value.ends_at > value.starts_at, { message: 'Tugash sanasi boshlanishdan keyin bo‘lishi kerak', path: ['ends_at'] }))

export function AcademicYearsPage() {
  return (
    <CrudPage<AcademicYear, z.infer<typeof yearSchema>>
      title="O‘quv yillari"
      entityLabel="O‘quv yili"
      queryKey="academic-years"
      resource={academicYearsApi}
      defaultSort="-starts_at"
      columns={[
        { key: 'name', header: 'Nomi', sortKey: 'name', cell: (row) => <span className="font-medium">{row.name}</span> },
        { key: 'period', header: 'Davr', sortKey: 'starts_at', cell: (row) => `${formatDate(row.starts_at)} — ${formatDate(row.ends_at)}` },
        { key: 'current', header: 'Joriy', cell: (row) => (row.is_current ? <Badge variant="success">Joriy</Badge> : '—') },
        { key: 'groups', header: 'Guruhlar', cell: (row) => row.groups_count ?? 0 },
      ]}
      schema={yearSchema}
      emptyValues={{ name: '', starts_at: '', ends_at: '', is_current: false }}
      toValues={(row) => ({ name: row.name, starts_at: row.starts_at.slice(0, 10), ends_at: row.ends_at.slice(0, 10), is_current: row.is_current })}
      toPayload={(values) => values}
      fields={[
        { name: 'name', label: 'Nomi', placeholder: '2026-2027', className: 'sm:col-span-2' },
        { name: 'starts_at', label: 'Boshlanish', type: 'date' },
        { name: 'ends_at', label: 'Tugash', type: 'date' },
        { name: 'is_current', label: 'Joriy o‘quv yili', type: 'checkbox' },
      ]}
    />
  )
}

const groupSchema = z.object({
  name,
  direction_id: z.string().check(z.minLength(1, 'Yo‘nalishni tanlang')),
  academic_year_id: z.string().check(z.minLength(1, 'O‘quv yilini tanlang')),
})

export function GroupsPage() {
  const [importOpen, setImportOpen] = useState(false)

  return (
    <>
    <CrudPage<Group, z.infer<typeof groupSchema>>
      title="Guruhlar"
      entityLabel="Guruh"
      queryKey="groups"
      resource={groupsApi}
      defaultSort="name"
      deleteDescription="Faol talabalari bor guruhni o‘chirib bo‘lmaydi."
      headerActions={
        <Button variant="outline" onClick={() => setImportOpen(true)}>
          <Upload /> Import
        </Button>
      }
      extraActions={(row) => (
        <Button variant="ghost" size="sm" onClick={() => pdfReports.group(row.id, row.name).catch((error) => toast.error(errorMessage(error)))} aria-label="Guruh hisoboti (PDF)">
          <FileText />
        </Button>
      )}
      filters={[
        { key: 'direction_id', label: 'Yo‘nalish', optionsQuery: adminOptions.directions },
        { key: 'academic_year_id', label: 'O‘quv yili', optionsQuery: adminOptions.academicYears },
      ]}
      columns={[
        { key: 'name', header: 'Nomi', sortKey: 'name', cell: (row) => <span className="font-medium">{row.name}</span> },
        { key: 'direction', header: 'Yo‘nalish', cell: (row) => row.direction?.name ?? '—' },
        { key: 'year', header: 'O‘quv yili', cell: (row) => row.academic_year?.name ?? '—' },
        { key: 'students', header: 'Talabalar', cell: (row) => row.enrollments_count ?? 0 },
      ]}
      schema={groupSchema}
      emptyValues={{ name: '', direction_id: '', academic_year_id: '' }}
      toValues={(row) => ({ name: row.name, direction_id: String(row.direction_id), academic_year_id: String(row.academic_year_id) })}
      toPayload={(values) => ({ name: values.name, direction_id: Number(values.direction_id), academic_year_id: Number(values.academic_year_id) })}
      fields={[
        { name: 'name', label: 'Nomi', placeholder: 'M-101', className: 'sm:col-span-2' },
        { name: 'direction_id', label: 'Yo‘nalish', type: 'select', optionsQuery: adminOptions.directions },
        { name: 'academic_year_id', label: 'O‘quv yili', type: 'select', optionsQuery: adminOptions.academicYears },
      ]}
    />
    <ImportDialog open={importOpen} onOpenChange={setImportOpen} area="admin" type="groups" invalidate={['groups', 'options']} />
    </>
  )
}
