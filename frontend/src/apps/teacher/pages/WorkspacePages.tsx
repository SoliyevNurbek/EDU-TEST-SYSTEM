import { useQuery } from '@tanstack/react-query'
import { Activity, BookOpen, ClipboardCheck, FileText, Layers, TrendingUp, Users } from 'lucide-react'
import { toast } from 'sonner'
import { useState } from 'react'
import { Link } from 'react-router-dom'
import { z } from '@/lib/zod'
import { PercentBars } from '@/components/charts/Charts'
import { errorMessage } from '@/components/forms/serverErrors'
import { Button } from '@/components/ui/button'
import { pdfReports } from '@/features/imports/api'
import { CrudPage } from '@/components/shared/CrudPage'
import { MonitoringView, RankingTable, ResultsView } from '@/components/shared/ResultsView'
import { EmptyState, ErrorState, LoadingBlock, PageHeader, StatCard } from '@/components/shared/states'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Select } from '@/components/ui/input'
import { Table, Td, Th } from '@/components/ui/misc'
import { categoriesApi, teacherApi, teacherOptions, teacherTestsApi } from '@/features/tests/api'
import { formatDateTime, formatNumber, formatPercent } from '@/lib/utils'
import type { QuestionCategory } from '@/types/api'

export function TeacherDashboardPage() {
  const query = useQuery({ queryKey: ['teacher', 'dashboard'], queryFn: teacherApi.dashboard })
  const data = query.data

  if (query.error) return <ErrorState error={query.error} onRetry={() => query.refetch()} />

  return (
    <div className="space-y-6">
      <PageHeader title="Boshqaruv paneli" description="Fanlaringiz, testlaringiz va natijalar bo‘yicha qisqacha." />
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-6">
        <StatCard label="Fanlar" value={formatNumber(data?.subjects)} icon={BookOpen} loading={query.isLoading} />
        <StatCard label="Guruhlar" value={formatNumber(data?.groups)} icon={Users} loading={query.isLoading} />
        <StatCard label="Savollar" value={formatNumber(data?.questions)} icon={Layers} loading={query.isLoading} />
        <StatCard label="Testlar" value={formatNumber(data?.tests.total)} hint={`${formatNumber(data?.tests.published)} e’lon qilingan · ${formatNumber(data?.tests.draft)} qoralama`} icon={ClipboardCheck} loading={query.isLoading} />
        <StatCard label="Hozir topshirmoqda" value={formatNumber(data?.active_attempts)} icon={Activity} loading={query.isLoading} />
        <StatCard label="O‘rtacha natija" value={formatPercent(data?.average_percentage)} hint={`${formatNumber(data?.results)} ta natija`} icon={TrendingUp} loading={query.isLoading} />
      </div>
      <div className="grid gap-4 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader>
            <CardTitle>So‘nggi natijalar</CardTitle>
          </CardHeader>
          <CardContent className="space-y-2">
            {query.isLoading && <LoadingBlock rows={4} className="p-0" />}
            {data?.recent_results.length === 0 && <p className="text-sm text-muted-foreground">Hali natijalar yo‘q.</p>}
            {data?.recent_results.map((result) => (
              <div key={result.id} className="flex items-center justify-between gap-2 rounded-lg p-2 text-sm hover:bg-muted/40">
                <div className="min-w-0">
                  <p className="truncate font-medium">{result.student?.name}</p>
                  <p className="truncate text-xs text-muted-foreground">
                    {result.test?.title} · {formatDateTime(result.submitted_at)}
                  </p>
                </div>
                <span className="font-semibold tabular-nums">{formatPercent(result.percentage)}</span>
              </div>
            ))}
          </CardContent>
        </Card>
        <Card>
          <CardHeader>
            <CardTitle>Rejalashtirilgan testlar</CardTitle>
          </CardHeader>
          <CardContent className="space-y-2">
            {data?.upcoming_tests.length === 0 && <p className="text-sm text-muted-foreground">Rejalashtirilgan test yo‘q.</p>}
            {data?.upcoming_tests.map((test) => (
              <Link key={test.id} to={`/teacher/tests/${test.id}`} className="block rounded-lg p-2 text-sm hover:bg-accent">
                <p className="font-medium">{test.title}</p>
                <p className="text-xs text-muted-foreground">{formatDateTime(test.starts_at)}</p>
              </Link>
            ))}
          </CardContent>
        </Card>
      </div>
    </div>
  )
}

export function MySubjectsPage() {
  const query = useQuery({ queryKey: ['teacher', 'subjects'], queryFn: teacherApi.subjects })

  return (
    <div>
      <PageHeader title="Fanlarim" description="Administrator sizga biriktirgan fanlar." />
      {query.isLoading ? (
        <LoadingBlock />
      ) : query.error ? (
        <ErrorState error={query.error} onRetry={() => query.refetch()} />
      ) : query.data?.length === 0 ? (
        <EmptyState title="Sizga fan biriktirilmagan" description="Administratorga murojaat qiling." />
      ) : (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
          {query.data?.map((subject) => (
            <Card key={subject.id}>
              <CardContent className="space-y-3 p-5">
                <div>
                  <p className="font-semibold">{subject.name}</p>
                  <p className="font-mono text-xs text-muted-foreground">{subject.code}</p>
                </div>
                <p className="text-sm text-muted-foreground">{subject.questions_count ?? 0} ta savol</p>
                <div className="flex gap-3 text-sm">
                  <Link className="text-primary hover:underline" to={`/teacher/questions?f_subject_id=${subject.id}`}>
                    Savollar
                  </Link>
                  <Link className="text-primary hover:underline" to={`/teacher/tests?f_subject_id=${subject.id}`}>
                    Testlar
                  </Link>
                </div>
              </CardContent>
            </Card>
          ))}
        </div>
      )}
    </div>
  )
}

export function MyGroupsPage() {
  const groups = useQuery({ queryKey: ['teacher', 'groups'], queryFn: teacherApi.groups })
  const [groupId, setGroupId] = useState<number | null>(null)
  const students = useQuery({ queryKey: ['teacher', 'group-students', groupId], queryFn: () => teacherApi.groupStudents(groupId!), enabled: groupId !== null })

  return (
    <div className="space-y-4">
      <PageHeader title="Guruhlarim" />
      {groups.isLoading ? (
        <LoadingBlock />
      ) : groups.error ? (
        <ErrorState error={groups.error} onRetry={() => groups.refetch()} />
      ) : groups.data?.length === 0 ? (
        <EmptyState title="Guruhlar yo‘q" />
      ) : (
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          {groups.data?.map((group) => (
            <button key={group.id} onClick={() => setGroupId(group.id)} className={`rounded-xl border bg-card p-4 text-left shadow-sm transition-colors hover:bg-accent ${groupId === group.id ? 'border-primary' : ''}`}>
              <p className="font-semibold">{group.name}</p>
              <p className="text-xs text-muted-foreground">
                {group.direction?.name} · {group.academic_year?.name}
              </p>
              <p className="mt-2 text-sm">{group.enrollments_count ?? 0} talaba</p>
            </button>
          ))}
        </div>
      )}
      {groupId !== null && (
        <Card>
          <CardHeader>
            <CardTitle>Guruh talabalari</CardTitle>
          </CardHeader>
          {students.isLoading ? (
            <LoadingBlock />
          ) : students.data?.length === 0 ? (
            <EmptyState title="Guruhda talaba yo‘q" />
          ) : (
            <Table>
              <thead className="border-y bg-muted/40">
                <tr>
                  <Th>Talaba</Th>
                  <Th>Raqam</Th>
                  <Th className="text-right">Testlar</Th>
                  <Th className="text-right">O‘rtacha</Th>
                </tr>
              </thead>
              <tbody className="divide-y">
                {students.data?.map((student) => (
                  <tr key={student.id}>
                    <Td className="font-medium">{student.name}</Td>
                    <Td className="font-mono text-xs">{student.student_number}</Td>
                    <Td className="text-right tabular-nums">{student.results_count}</Td>
                    <Td className="text-right tabular-nums">{formatPercent(student.average_percentage)}</Td>
                  </tr>
                ))}
              </tbody>
            </Table>
          )}
        </Card>
      )}
    </div>
  )
}

const categorySchema = z.object({ name: z.string().check(z.trim(), z.minLength(1, 'Nomini kiriting'), z.maxLength(255)), subject_id: z.string().check(z.minLength(1, 'Fanni tanlang')) })

export function CategoriesPage() {
  return (
    <CrudPage<QuestionCategory, z.infer<typeof categorySchema>>
      title="Savol kategoriyalari"
      description="Savollarni mavzular bo‘yicha guruhlash."
      entityLabel="Kategoriya"
      queryKey="categories"
      resource={categoriesApi}
      defaultSort="name"
      filters={[{ key: 'subject_id', label: 'Fan', optionsQuery: teacherOptions.subjects }]}
      deleteDescription="Kategoriyadagi savollar o‘chirilmaydi, faqat kategoriyasiz qoladi."
      columns={[
        { key: 'name', header: 'Nomi', sortKey: 'name', cell: (row) => <span className="font-medium">{row.name}</span> },
        { key: 'subject', header: 'Fan', cell: (row) => row.subject?.name },
        { key: 'questions', header: 'Savollar', cell: (row) => row.questions_count ?? 0 },
      ]}
      schema={categorySchema}
      emptyValues={{ name: '', subject_id: '' }}
      toValues={(row) => ({ name: row.name, subject_id: String(row.subject_id) })}
      toPayload={(values) => ({ name: values.name, subject_id: Number(values.subject_id) })}
      fields={[
        { name: 'subject_id', label: 'Fan', type: 'select', optionsQuery: teacherOptions.subjects },
        { name: 'name', label: 'Nomi' },
      ]}
    />
  )
}

export function ActiveTestsPage() {
  return <MonitoringView queryKey="teacher-active" fetcher={teacherApi.activeAttempts} title="Faol testlar" />
}

export function TeacherResultsPage() {
  return (
    <ResultsView
      queryKey="teacher-results"
      fetcher={teacherApi.results}
      exporter={teacherApi.exportResults}
      filters={[{ key: 'group_id', label: 'Guruh', source: teacherOptions.groups }]}
    />
  )
}

export function PerformancePage() {
  const [groupId, setGroupId] = useState('')
  const groups = useQuery({ queryKey: teacherOptions.groups.key, queryFn: teacherOptions.groups.fn })
  const query = useQuery({ queryKey: ['teacher', 'performance', groupId], queryFn: () => teacherApi.performance(groupId ? Number(groupId) : undefined) })

  return (
    <div className="space-y-4">
      <PageHeader
        title="Talabalar o‘zlashtirishi"
        actions={
          <Select value={groupId} onChange={(event) => setGroupId(event.target.value)} className="w-48" aria-label="Guruh">
            <option value="">Barcha guruhlar</option>
            {groups.data?.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </Select>
        }
      />
      {query.isLoading ? (
        <LoadingBlock />
      ) : query.error ? (
        <ErrorState error={query.error} onRetry={() => query.refetch()} />
      ) : query.data?.length === 0 ? (
        <EmptyState title="Natijalar yo‘q" />
      ) : (
        <Card>
          <Table>
            <thead className="border-b bg-muted/40">
              <tr>
                <Th>Talaba</Th>
                <Th className="text-right">Testlar</Th>
                <Th className="text-right">O‘rtacha</Th>
                <Th className="text-right">Eng yaxshi</Th>
                <Th className="text-right">Eng past</Th>
              </tr>
            </thead>
            <tbody className="divide-y">
              {query.data?.map((row) => (
                <tr key={row.student_id}>
                  <Td>
                    <span className="font-medium">{row.name}</span> <span className="text-xs text-muted-foreground">{row.student_number}</span>
                  </Td>
                  <Td className="text-right tabular-nums">{row.results_count}</Td>
                  <Td className="text-right font-semibold tabular-nums">{formatPercent(row.average_percentage)}</Td>
                  <Td className="text-right tabular-nums">{formatPercent(row.best_percentage)}</Td>
                  <Td className="text-right tabular-nums">{formatPercent(row.worst_percentage)}</Td>
                </tr>
              ))}
            </tbody>
          </Table>
        </Card>
      )}
    </div>
  )
}

/** Teacher reports: ranking by group/subject plus per-test item analysis. */
export function TeacherReportsPage() {
  const [groupId, setGroupId] = useState('')
  const [testId, setTestId] = useState('')
  const groups = useQuery({ queryKey: teacherOptions.groups.key, queryFn: teacherOptions.groups.fn })
  const tests = useQuery({ queryKey: ['teacher-tests', 'for-reports'], queryFn: () => teacherTestsApi.list({ per_page: 100, sort: '-created_at' }) })
  const ranking = useQuery({ queryKey: ['teacher', 'rankings', groupId], queryFn: () => teacherApi.rankings({ group_id: groupId ? Number(groupId) : undefined }) })
  const analytics = useQuery({ queryKey: ['teacher', 'analytics', testId], queryFn: () => teacherTestsApi.analytics(Number(testId)), enabled: Boolean(testId) })

  return (
    <div className="space-y-6">
      <PageHeader
        title="Hisobotlar"
        actions={
          <Button onClick={() => pdfReports.teacherSummary().catch((error) => toast.error(errorMessage(error)))}>
            <FileText /> Umumiy hisobot (PDF)
          </Button>
        }
      />
      <Card>
        <CardHeader className="flex-row items-center justify-between">
          <CardTitle>Savollar tahlili</CardTitle>
          <Select value={testId} onChange={(event) => setTestId(event.target.value)} className="w-56" aria-label="Test">
            <option value="">Testni tanlang</option>
            {tests.data?.data.map((test) => (
              <option key={test.id} value={test.id}>
                {test.title}
              </option>
            ))}
          </Select>
        </CardHeader>
        <CardContent>
          {!testId ? (
            <p className="text-sm text-muted-foreground">Qaysi savollar qiyin bo‘lganini ko‘rish uchun testni tanlang.</p>
          ) : analytics.isLoading ? (
            <LoadingBlock />
          ) : (
            <PercentBars data={(analytics.data ?? []).map((row, index) => ({ label: `${index + 1}. ${row.prompt.slice(0, 18)}`, value: row.correct_rate }))} />
          )}
        </CardContent>
      </Card>
      <Card>
        <CardHeader className="flex-row items-center justify-between">
          <CardTitle>Reyting</CardTitle>
          <Select value={groupId} onChange={(event) => setGroupId(event.target.value)} className="w-48" aria-label="Guruh">
            <option value="">Tashkilot bo‘yicha</option>
            {groups.data?.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </Select>
        </CardHeader>
        <CardContent>{ranking.isLoading ? <LoadingBlock /> : ranking.data?.length ? <RankingTable rows={ranking.data} /> : <EmptyState title="Natijalar yo‘q" />}</CardContent>
      </Card>
    </div>
  )
}
