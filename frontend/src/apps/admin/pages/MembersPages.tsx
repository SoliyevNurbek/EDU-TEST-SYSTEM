import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BookOpen, Download, FileText, Trash2, Upload } from 'lucide-react'
import { useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { z } from '@/lib/zod'
import { errorMessage } from '@/components/forms/serverErrors'
import { CrudPage } from '@/components/shared/CrudPage'
import { ErrorState, LoadingBlock, PageHeader, StatCard } from '@/components/shared/states'
import { StatusBadge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Select } from '@/components/ui/input'
import { Table, Td, Th } from '@/components/ui/misc'
import { adminOptions } from '@/features/academics/api'
import { studentsApi, teachersApi } from '@/features/students/api'
import { formatDateTime, formatPercent } from '@/lib/utils'
import type { User } from '@/types/api'
import { ImportDialog } from '@/components/shared/ImportPanel'
import { pdfReports } from '@/features/imports/api'

const memberSchema = z.object({
  name: z.string().check(z.trim(), z.minLength(2, 'F.I.Sh. kiriting')),
  email: z.pipe(z.string().check(z.trim()), z.email('Noto‘g‘ri email')),
  student_number: z.string().check(z.maxLength(64)),
  phone: z.string().check(z.maxLength(32)),
  status: z.enum(['active', 'disabled']),
  password: z.string().check(z.refine((value) => value === '' || value.length >= 8, 'Kamida 8 ta belgi')),
  group_id: z.string(),
})
type MemberValues = z.infer<typeof memberSchema>

const toMemberValues = (row: User): MemberValues => ({
  name: row.name,
  email: row.email,
  student_number: row.student_number ?? '',
  phone: row.phone ?? '',
  status: row.status,
  password: '',
  group_id: row.groups?.[0]?.id ? String(row.groups[0].id) : '',
})

const emptyMember: MemberValues = { name: '', email: '', student_number: '', phone: '', status: 'active', password: '', group_id: '' }

export function StudentsPage() {
  const navigate = useNavigate()
  const [importOpen, setImportOpen] = useState(false)

  return (
    <>
      <CrudPage<User, MemberValues>
        title="Talabalar"
        description="Talabalar hisoblari va guruhlari. Talaba email yoki student raqami bilan kiradi."
        entityLabel="Talaba"
        queryKey="students"
        resource={studentsApi}
        defaultSort="name"
        onRowClick={(row) => navigate(`/admin/students/${row.id}`)}
        deleteDescription="Test tarixi bor talaba o‘chirilmaydi — hisobi o‘chirib qo‘yiladi, natijalar saqlanadi."
        headerActions={
          <>
            <Button variant="outline" onClick={() => studentsApi.export().catch((error) => toast.error(errorMessage(error)))}>
              <Download /> Eksport
            </Button>
            <Button variant="outline" onClick={() => setImportOpen(true)}>
              <Upload /> Import
            </Button>
          </>
        }
        filters={[
          { key: 'group_id', label: 'Guruh', optionsQuery: adminOptions.groups },
          { key: 'status', label: 'Holat', options: [{ value: 'active', label: 'Faol' }, { value: 'disabled', label: 'O‘chirilgan' }] },
        ]}
        columns={[
          { key: 'name', header: 'F.I.Sh.', sortKey: 'name', cell: (row) => <span className="font-medium">{row.name}</span> },
          { key: 'number', header: 'Student raqami', sortKey: 'student_number', cell: (row) => <span className="font-mono text-xs">{row.student_number}</span> },
          { key: 'group', header: 'Guruh', cell: (row) => row.groups?.map((group) => group.name).join(', ') || '—' },
          { key: 'email', header: 'Email', cell: (row) => row.email, hideOnMobile: true },
          { key: 'login', header: 'Oxirgi kirish', sortKey: 'last_login_at', cell: (row) => formatDateTime(row.last_login_at), hideOnMobile: true },
          { key: 'status', header: 'Holat', cell: (row) => <StatusBadge status={row.status} /> },
        ]}
        schema={memberSchema}
        emptyValues={emptyMember}
        toValues={toMemberValues}
        toPayload={(values) => ({ ...values, phone: values.phone || null, password: values.password || undefined, group_id: values.group_id ? Number(values.group_id) : null })}
        fields={[
          { name: 'name', label: 'F.I.Sh.' },
          { name: 'student_number', label: 'Student raqami' },
          { name: 'email', label: 'Email', type: 'email' },
          { name: 'phone', label: 'Telefon' },
          { name: 'group_id', label: 'Guruh', type: 'select', optionsQuery: adminOptions.groups },
          { name: 'status', label: 'Holat', type: 'select', options: [{ value: 'active', label: 'Faol' }, { value: 'disabled', label: 'O‘chirilgan' }] },
          { name: 'password', label: 'Parol', type: 'password', hint: 'Yangi talaba uchun majburiy; tahrirlashda bo‘sh qoldirsangiz o‘zgarmaydi' },
        ]}
      />
      <ImportDialog open={importOpen} onOpenChange={setImportOpen} area="admin" type="students" invalidate={['students', 'enrollments']} />
    </>
  )
}

export function StudentDetailPage() {
  const id = Number(useParams().id)
  const query = useQuery({ queryKey: ['students', 'detail', id], queryFn: () => studentsApi.detail(id) })

  if (query.isLoading) return <LoadingBlock rows={6} />
  if (query.error || !query.data) return <ErrorState error={query.error} onRetry={() => query.refetch()} />

  const { data: student, results, summary } = query.data

  return (
    <div className="space-y-6">
      <PageHeader title={student.name} description={`${student.student_number ?? ''} · ${student.email}`} actions={
          <>
            <StatusBadge status={student.status} />
            <Button variant="outline" onClick={() => pdfReports.student(student.id, student.name).catch((error) => toast.error(errorMessage(error)))}>
              <FileText /> PDF
            </Button>
          </>
        }
      />
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="Guruh" value={student.groups?.map((group) => group.name).join(', ') || '—'} />
        <StatCard label="Topshirilgan testlar" value={summary.tests_taken} />
        <StatCard label="O‘rtacha natija" value={formatPercent(summary.average_percentage)} />
        <StatCard label="Oxirgi kirish" value={<span className="text-base">{formatDateTime(student.last_login_at)}</span>} />
      </div>
      <Card>
        <CardHeader>
          <CardTitle>So‘nggi natijalar</CardTitle>
        </CardHeader>
        {results.length === 0 ? (
          <CardContent className="text-sm text-muted-foreground">Hali test topshirilmagan.</CardContent>
        ) : (
          <Table>
            <thead className="border-y bg-muted/40">
              <tr>
                <Th>Test</Th>
                <Th className="text-right">Natija</Th>
                <Th className="text-right">To‘g‘ri</Th>
                <Th>Holat</Th>
                <Th>Sana</Th>
              </tr>
            </thead>
            <tbody className="divide-y">
              {results.map((result) => (
                <tr key={result.id}>
                  <Td>{result.test?.title}</Td>
                  <Td className="text-right tabular-nums">{formatPercent(result.percentage)}</Td>
                  <Td className="text-right tabular-nums">{result.correct_answers}</Td>
                  <Td>{result.passed !== null && <StatusBadge status={result.passed ? 'passed' : 'failed'} />}</Td>
                  <Td>{formatDateTime(result.submitted_at)}</Td>
                </tr>
              ))}
            </tbody>
          </Table>
        )}
      </Card>
      <Button asChild variant="outline">
        <Link to="/admin/students">Orqaga</Link>
      </Button>
    </div>
  )
}

function AssignmentsDialog({ teacher, onClose }: { teacher: User | null; onClose: () => void }) {
  const queryClient = useQueryClient()
  const subjects = useQuery({ queryKey: adminOptions.subjects.key, queryFn: adminOptions.subjects.fn, enabled: Boolean(teacher) })
  const groups = useQuery({ queryKey: adminOptions.groups.key, queryFn: adminOptions.groups.fn, enabled: Boolean(teacher) })
  const [current, setCurrent] = useState<User | null>(null)
  const [subjectId, setSubjectId] = useState('')
  const [groupId, setGroupId] = useState('')
  const shown = current?.id === teacher?.id ? current : teacher

  const assign = useMutation({
    mutationFn: () => teachersApi.assign(teacher!.id, { subject_id: Number(subjectId), group_id: groupId ? Number(groupId) : null }),
    onSuccess: (updated) => {
      setCurrent(updated)
      setSubjectId('')
      setGroupId('')
      toast.success('Biriktirildi')
      void queryClient.invalidateQueries({ queryKey: ['teachers'] })
    },
    onError: (error) => toast.error(errorMessage(error)),
  })

  const unassign = useMutation({
    mutationFn: (assignmentId: number) => teachersApi.unassign(teacher!.id, assignmentId),
    onSuccess: (updated) => {
      setCurrent(updated)
      void queryClient.invalidateQueries({ queryKey: ['teachers'] })
    },
    onError: (error) => toast.error(errorMessage(error)),
  })

  return (
    <Dialog open={Boolean(teacher)} onOpenChange={(open) => !open && onClose()}>
      <DialogContent title="Fan va guruhlarga biriktirish" description={teacher?.name}>
        <div className="space-y-4">
          <ul className="divide-y rounded-lg border">
            {(shown?.assignments ?? []).length === 0 && <li className="p-3 text-sm text-muted-foreground">Biriktirilmagan.</li>}
            {shown?.assignments?.map((assignment) => (
              <li key={assignment.id} className="flex items-center justify-between gap-2 p-3 text-sm">
                <span>
                  <span className="font-medium">{assignment.subject?.name}</span>
                  <span className="text-muted-foreground"> · {assignment.group?.name ?? 'barcha guruhlar'}</span>
                </span>
                <Button variant="ghost" size="sm" onClick={() => unassign.mutate(assignment.id)} aria-label="Olib tashlash">
                  <Trash2 className="text-destructive" />
                </Button>
              </li>
            ))}
          </ul>
          <div className="grid gap-2 sm:grid-cols-2">
            <Select value={subjectId} onChange={(event) => setSubjectId(event.target.value)} aria-label="Fan">
              <option value="">Fanni tanlang</option>
              {subjects.data?.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </Select>
            <Select value={groupId} onChange={(event) => setGroupId(event.target.value)} aria-label="Guruh">
              <option value="">Barcha guruhlar</option>
              {groups.data?.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </Select>
          </div>
          <Button className="w-full" disabled={!subjectId} loading={assign.isPending} onClick={() => assign.mutate()}>
            Biriktirish
          </Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}

export function TeachersPage() {
  const [assigning, setAssigning] = useState<User | null>(null)
  const [importOpen, setImportOpen] = useState(false)

  return (
    <>
      <CrudPage<User, MemberValues>
        title="O‘qituvchilar"
        description="O‘qituvchilar faqat biriktirilgan fanlari bo‘yicha savol va test yarata oladi."
        entityLabel="O‘qituvchi"
        queryKey="teachers"
        resource={teachersApi}
        defaultSort="name"
        deleteDescription="Biriktirilgan fan yoki testlari bor o‘qituvchi o‘chirilmaydi — hisobi o‘chirib qo‘yiladi."
        filters={[{ key: 'subject_id', label: 'Fan', optionsQuery: adminOptions.subjects }]}
        headerActions={
          <Button variant="outline" onClick={() => setImportOpen(true)}>
            <Upload /> Import
          </Button>
        }
        extraActions={(row) => (
          <Button variant="ghost" size="sm" onClick={() => setAssigning(row)}>
            <BookOpen /> Fanlar
          </Button>
        )}
        columns={[
          { key: 'name', header: 'F.I.Sh.', sortKey: 'name', cell: (row) => <span className="font-medium">{row.name}</span> },
          { key: 'email', header: 'Email', cell: (row) => row.email },
          { key: 'subjects', header: 'Fanlar', cell: (row) => [...new Set(row.assignments?.map((a) => a.subject?.name).filter(Boolean))].join(', ') || '—' },
          { key: 'status', header: 'Holat', cell: (row) => <StatusBadge status={row.status} /> },
        ]}
        schema={memberSchema}
        emptyValues={emptyMember}
        toValues={toMemberValues}
        toPayload={(values) => ({ name: values.name, email: values.email, phone: values.phone || null, status: values.status, password: values.password || undefined })}
        fields={[
          { name: 'name', label: 'F.I.Sh.' },
          { name: 'email', label: 'Email', type: 'email' },
          { name: 'phone', label: 'Telefon' },
          { name: 'status', label: 'Holat', type: 'select', options: [{ value: 'active', label: 'Faol' }, { value: 'disabled', label: 'O‘chirilgan' }] },
          { name: 'password', label: 'Parol', type: 'password', hint: 'Yangi o‘qituvchi uchun majburiy' },
        ]}
      />
      <AssignmentsDialog teacher={assigning} onClose={() => setAssigning(null)} />
      <ImportDialog open={importOpen} onOpenChange={setImportOpen} area="admin" type="teachers" invalidate={['teachers']} />
    </>
  )
}
