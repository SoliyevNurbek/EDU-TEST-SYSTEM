import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Activity, BookOpen, ClipboardCheck, FileText, GraduationCap, Printer, TrendingUp, UserCog, Users } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { toast } from 'sonner'
import { z } from '@/lib/zod'
import { CountBars, DailyTrendChart, PercentBars } from '@/components/charts/Charts'
import { Field } from '@/components/forms/Field'
import { applyServerErrors, errorMessage } from '@/components/forms/serverErrors'
import { AuditLogPage } from '@/components/shared/AuditLogTable'
import { ConfirmAction } from '@/components/shared/ConfirmAction'
import { MonitoringView, RankingTable, ResultsView } from '@/components/shared/ResultsView'
import { EmptyState, ErrorState, LoadingBlock, PageHeader, StatCard } from '@/components/shared/states'
import { AnnouncementButton } from '@/components/shared/Notifications'
import { UsageCard } from '@/components/shared/UsageCard'
import { DataTable } from '@/components/tables/DataTable'
import { pdfReports } from '@/features/imports/api'
import { StatusBadge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox, Input, Select } from '@/components/ui/input'
import { Skeleton } from '@/components/ui/misc'
import { adminOptions, enrollmentsApi } from '@/features/academics/api'
import { adminApi } from '@/features/results/api'
import { studentsApi } from '@/features/students/api'
import { adminTestsApi, testTypeLabel } from '@/features/tests/api'
import { useListParams } from '@/hooks/useListParams'
import { formatDate, formatDateTime, formatNumber, formatPercent } from '@/lib/utils'
import type { EduTest, TestStatus } from '@/types/api'

export function AdminDashboardPage() {
  const query = useQuery({ queryKey: ['admin', 'dashboard'], queryFn: adminApi.dashboard })
  const data = query.data

  if (query.error) return <ErrorState error={query.error} onRetry={() => query.refetch()} />

  return (
    <div className="space-y-6">
      <PageHeader
        title="Boshqaruv paneli"
        actions={<AnnouncementButton area="admin" />}
        description={data?.subscription ? `Tarif: ${data.subscription.plan?.name ?? '—'}${data.subscription.ends_at ? ` · ${formatDate(data.subscription.ends_at)} gacha` : ''}` : 'Faol obuna yo‘q'}
      />
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="Talabalar" value={formatNumber(data?.students)} icon={GraduationCap} loading={query.isLoading} />
        <StatCard label="O‘qituvchilar" value={formatNumber(data?.teachers)} icon={UserCog} loading={query.isLoading} />
        <StatCard label="Guruhlar" value={formatNumber(data?.groups)} icon={Users} loading={query.isLoading} />
        <StatCard label="Fanlar" value={formatNumber(data?.subjects)} icon={BookOpen} loading={query.isLoading} />
        <StatCard label="Testlar" value={formatNumber(data?.tests.total)} hint={`${formatNumber(data?.tests.published)} tasi e’lon qilingan`} icon={ClipboardCheck} loading={query.isLoading} />
        <StatCard label="Hozir topshirmoqda" value={formatNumber(data?.active_attempts)} icon={Activity} loading={query.isLoading} />
        <StatCard label="30 kunlik natijalar" value={formatNumber(data?.results_30_days)} icon={TrendingUp} loading={query.isLoading} />
        <StatCard label="O‘rtacha (30 kun)" value={formatPercent(data?.average_percentage_30_days)} loading={query.isLoading} />
      </div>
      {data?.usage && <UsageCard usage={data.usage} />}
      <Card>
        <CardHeader>
          <CardTitle>Kunlik natijalar</CardTitle>
        </CardHeader>
        <CardContent>{query.isLoading ? <Skeleton className="h-60" /> : <DailyTrendChart data={data?.daily ?? []} />}</CardContent>
      </Card>
    </div>
  )
}

export function EnrollmentsPage() {
  const list = useListParams({ sort: '-created_at' })
  const queryClient = useQueryClient()
  const groups = useQuery({ queryKey: adminOptions.groups.key, queryFn: adminOptions.groups.fn })
  const enrollments = useQuery({ queryKey: ['enrollments', list.params], queryFn: () => enrollmentsApi.list({ ...list.params, filter: { status: 'active', ...list.params.filter } }) })
  const [groupId, setGroupId] = useState('')
  const [studentSearch, setStudentSearch] = useState('')
  const [selected, setSelected] = useState<number[]>([])
  const candidates = useQuery({ queryKey: ['students', 'enroll-search', studentSearch], queryFn: () => studentsApi.list({ search: studentSearch, per_page: 20 }) })

  const enroll = useMutation({
    mutationFn: () => enrollmentsApi.enroll(Number(groupId), selected),
    onSuccess: (result) => {
      toast.success(`${result.enrolled} ta talaba biriktirildi`)
      setSelected([])
      void queryClient.invalidateQueries({ queryKey: ['enrollments'] })
      void queryClient.invalidateQueries({ queryKey: ['students'] })
    },
    onError: (error) => toast.error(errorMessage(error)),
  })

  const page = enrollments.data
  const tableData = page ? { data: page.data, meta: { current_page: page.current_page, last_page: page.last_page, per_page: page.per_page, total: page.total, from: page.from, to: page.to }, links: { first: null, last: null, prev: null, next: null } } : undefined

  return (
    <div className="space-y-6">
      <PageHeader title="Guruhga biriktirish" description="Talabani guruhga biriktirish uning shu o‘quv yilidagi avvalgi guruhini almashtiradi." />
      <Card>
        <CardContent className="space-y-3 p-5">
          <div className="grid gap-2 sm:grid-cols-2">
            <Select value={groupId} onChange={(event) => setGroupId(event.target.value)} aria-label="Guruh">
              <option value="">Guruhni tanlang</option>
              {groups.data?.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </Select>
            <Input value={studentSearch} onChange={(event) => setStudentSearch(event.target.value)} placeholder="Talabani qidirish…" aria-label="Talabani qidirish" />
          </div>
          <div className="max-h-64 divide-y overflow-y-auto rounded-lg border">
            {candidates.isLoading && <LoadingBlock rows={3} />}
            {candidates.data?.data.map((student) => (
              <label key={student.id} className="flex cursor-pointer items-center gap-3 p-3 text-sm hover:bg-muted/40">
                <Checkbox checked={selected.includes(student.id)} onChange={(event) => setSelected((current) => (event.target.checked ? [...current, student.id] : current.filter((id) => id !== student.id)))} />
                <span className="flex-1">
                  {student.name} <span className="text-muted-foreground">· {student.student_number}</span>
                </span>
                <span className="text-xs text-muted-foreground">{student.groups?.map((group) => group.name).join(', ') || 'guruhsiz'}</span>
              </label>
            ))}
            {candidates.data?.data.length === 0 && <EmptyState title="Talaba topilmadi" className="py-6" />}
          </div>
          <Button disabled={!groupId || selected.length === 0} loading={enroll.isPending} onClick={() => enroll.mutate()}>
            {selected.length} ta talabani biriktirish
          </Button>
        </CardContent>
      </Card>

      <DataTable
        data={tableData}
        isLoading={enrollments.isLoading}
        error={enrollments.error}
        onRetry={() => enrollments.refetch()}
        list={list}
        toolbar={
          <Select value={list.filterValue('group_id')} onChange={(event) => list.setFilter('group_id', event.target.value)} className="sm:w-44" aria-label="Guruh bo‘yicha">
            <option value="">Guruh: barchasi</option>
            {groups.data?.map((option) => (
              <option key={option.value} value={option.value}>
                {option.label}
              </option>
            ))}
          </Select>
        }
        columns={[
          { key: 'student', header: 'Talaba', cell: (row) => <span className="font-medium">{row.student?.name}</span> },
          { key: 'number', header: 'Raqam', cell: (row) => row.student?.student_number ?? '—' },
          { key: 'group', header: 'Guruh', cell: (row) => row.group?.name },
          { key: 'year', header: 'O‘quv yili', cell: (row) => row.academic_year?.name, hideOnMobile: true },
        ]}
        rowActions={(row) => (
          <ConfirmAction
            title="Guruhdan chiqarish"
            description={`${row.student?.name} — ${row.group?.name}`}
            confirmLabel="Chiqarish"
            successMessage="Talaba guruhdan chiqarildi"
            onConfirm={async () => {
              await enrollmentsApi.withdraw(row.id)
              await queryClient.invalidateQueries({ queryKey: ['enrollments'] })
            }}
          >
            Chiqarish
          </ConfirmAction>
        )}
      />
    </div>
  )
}

const nextStatus: Partial<Record<TestStatus, Array<{ status: TestStatus; label: string }>>> = {
  published: [{ status: 'closed', label: 'Yopish' }],
  closed: [
    { status: 'published', label: 'Qayta ochish' },
    { status: 'archived', label: 'Arxivlash' },
  ],
  draft: [{ status: 'archived', label: 'Arxivlash' }],
}

export function AdminTestsPage() {
  const list = useListParams({ sort: '-created_at' })
  const queryClient = useQueryClient()
  const query = useQuery({ queryKey: ['admin-tests', list.params], queryFn: () => adminTestsApi.list(list.params) })

  return (
    <div>
      <PageHeader title="Testlar" description="Tashkilotdagi barcha testlar. Testlarni o‘qituvchilar yaratadi." />
      <DataTable<EduTest>
        data={query.data}
        isLoading={query.isLoading}
        error={query.error}
        onRetry={() => query.refetch()}
        list={list}
        toolbar={
          <Select value={list.filterValue('status')} onChange={(event) => list.setFilter('status', event.target.value)} className="sm:w-44" aria-label="Holat">
            <option value="">Holat: barchasi</option>
            <option value="draft">Qoralama</option>
            <option value="published">E’lon qilingan</option>
            <option value="closed">Yopilgan</option>
            <option value="archived">Arxiv</option>
          </Select>
        }
        columns={[
          { key: 'title', header: 'Test', sortKey: 'title', cell: (row) => <span className="font-medium">{row.title}</span> },
          { key: 'subject', header: 'Fan', cell: (row) => row.subject?.name },
          { key: 'author', header: 'Muallif', cell: (row) => row.author?.name, hideOnMobile: true },
          { key: 'type', header: 'Turi', cell: (row) => testTypeLabel[row.type], hideOnMobile: true },
          { key: 'window', header: 'Muddat', sortKey: 'starts_at', cell: (row) => (row.starts_at ? `${formatDateTime(row.starts_at)} — ${formatDateTime(row.ends_at)}` : 'Cheklanmagan'), hideOnMobile: true },
          { key: 'results', header: 'Natijalar', cell: (row) => row.results_count ?? 0 },
          { key: 'status', header: 'Holat', sortKey: 'status', cell: (row) => <StatusBadge status={row.status} /> },
        ]}
        rowActions={(row) =>
          (nextStatus[row.status] ?? []).map((action) => (
            <ConfirmAction
              key={action.status}
              title={`${action.label}: ${row.title}`}
              variant={action.status === 'published' ? 'default' : 'destructive'}
              confirmLabel={action.label}
              successMessage="Holat o‘zgartirildi"
              onConfirm={async () => {
                await adminTestsApi.setStatus(row.id, action.status)
                await queryClient.invalidateQueries({ queryKey: ['admin-tests'] })
              }}
            >
              {action.label}
            </ConfirmAction>
          ))
        }
      />
    </div>
  )
}

export function AdminMonitoringPage() {
  return <MonitoringView queryKey="admin-monitoring" fetcher={adminTestsApi.monitoring} title="Test monitoringi" />
}

export function AdminResultsPage() {
  return (
    <ResultsView
      queryKey="admin-results"
      fetcher={adminApi.results}
      exporter={adminApi.exportResults}
      filters={[
        { key: 'subject_id', label: 'Fan', source: adminOptions.subjects },
        { key: 'group_id', label: 'Guruh', source: adminOptions.groups },
      ]}
    />
  )
}

export function AdminRankingsPage() {
  const [groupId, setGroupId] = useState('')
  const [subjectId, setSubjectId] = useState('')
  const [period, setPeriod] = useState('all')
  const groups = useQuery({ queryKey: adminOptions.groups.key, queryFn: adminOptions.groups.fn })
  const subjects = useQuery({ queryKey: adminOptions.subjects.key, queryFn: adminOptions.subjects.fn })
  const query = useQuery({
    queryKey: ['admin-rankings', groupId, subjectId, period],
    queryFn: () => adminApi.rankings({ group_id: groupId ? Number(groupId) : undefined, subject_id: subjectId ? Number(subjectId) : undefined, period }),
  })

  return (
    <div className="space-y-4">
      <PageHeader title="Reyting" description="Har bir test bo‘yicha eng yaxshi natija asosida o‘rtacha foiz." />
      <div className="grid gap-2 sm:grid-cols-3">
        <Select value={groupId} onChange={(event) => setGroupId(event.target.value)} aria-label="Guruh">
          <option value="">Butun tashkilot</option>
          {groups.data?.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </Select>
        <Select value={subjectId} onChange={(event) => setSubjectId(event.target.value)} aria-label="Fan">
          <option value="">Barcha fanlar</option>
          {subjects.data?.map((option) => (
            <option key={option.value} value={option.value}>
              {option.label}
            </option>
          ))}
        </Select>
        <Select value={period} onChange={(event) => setPeriod(event.target.value)} aria-label="Davr">
          <option value="all">Barcha vaqt</option>
          <option value="month">Shu oy</option>
          <option value="week">Shu hafta</option>
        </Select>
      </div>
      {query.isLoading ? <LoadingBlock /> : query.error ? <ErrorState error={query.error} onRetry={() => query.refetch()} /> : query.data?.length ? <RankingTable rows={query.data} /> : <EmptyState title="Reyting uchun natijalar yo‘q" />}
    </div>
  )
}

const bandLabel = { excellent: 'A’lo (86+)', good: 'Yaxshi (71–85)', satisfactory: 'Qoniqarli (56–70)', unsatisfactory: 'Qoniqarsiz (<56)' } as const

export function AdminReportsPage() {
  const query = useQuery({ queryKey: ['admin-reports'], queryFn: adminApi.reports })
  if (query.isLoading) return <LoadingBlock rows={8} />
  if (query.error || !query.data) return <ErrorState error={query.error} onRetry={() => query.refetch()} />

  const data = query.data

  return (
    <div className="space-y-6">
      <PageHeader
        title="Hisobotlar"
        description={`Tayyorlangan: ${formatDateTime(new Date().toISOString())}`}
        actions={
          <>
            <Button className="no-print" onClick={() => pdfReports.institution().catch((error) => toast.error(errorMessage(error)))}>
              <FileText /> PDF hisobot
            </Button>
            <Button variant="outline" className="no-print" onClick={() => window.print()}>
              <Printer /> Chop etish
            </Button>
          </>
        }
      />
      <div className="grid grid-cols-3 gap-3">
        <StatCard label="Natijalar" value={formatNumber(data.totals.results)} />
        <StatCard label="O‘rtacha" value={formatPercent(data.totals.average_percentage)} />
        <StatCard label="Test topshirgan talabalar" value={formatNumber(data.totals.students_tested)} />
      </div>
      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>Fanlar bo‘yicha o‘rtacha</CardTitle>
          </CardHeader>
          <CardContent>
            <PercentBars data={data.by_subject.filter((row) => row.results_count > 0).map((row) => ({ label: row.name, value: row.average_percentage }))} />
          </CardContent>
        </Card>
        <Card>
          <CardHeader>
            <CardTitle>Baholar taqsimoti</CardTitle>
          </CardHeader>
          <CardContent>
            <CountBars data={Object.entries(data.distribution).map(([band, value]) => ({ label: bandLabel[band as keyof typeof bandLabel], value }))} />
          </CardContent>
        </Card>
      </div>
      <Card>
        <CardHeader>
          <CardTitle>Guruhlar bo‘yicha</CardTitle>
        </CardHeader>
        <CardContent>
          <div className="divide-y rounded-lg border">
            {data.by_group.length === 0 && <p className="p-3 text-sm text-muted-foreground">Guruhlarda faol talabalar yo‘q.</p>}
            {data.by_group.map((row) => (
              <div key={row.id} className="grid grid-cols-4 gap-2 p-3 text-sm">
                <span className="font-medium">{row.name}</span>
                <span className="text-muted-foreground">{row.students_count} talaba</span>
                <span className="text-muted-foreground">{row.results_count} natija</span>
                <span className="text-right font-semibold tabular-nums">{formatPercent(row.average_percentage)}</span>
              </div>
            ))}
          </div>
        </CardContent>
      </Card>
    </div>
  )
}

export function AdminAuditLogsPage() {
  return <AuditLogPage queryKey="admin-audit" fetcher={adminApi.auditLogs} />
}

const settingsSchema = z.object({
  name: z.string().check(z.trim(), z.minLength(2, 'Nomini kiriting')),
  email: z.union([z.email('Noto‘g‘ri email'), z.literal('')]),
  phone: z.string().check(z.maxLength(32)),
  address: z.string().check(z.maxLength(255)),
  timezone: z.string().check(z.minLength(1)),
  locale: z.enum(['uz', 'ru', 'en']),
  default_test_duration: z.int({ error: 'Son kiriting' }).check(z.gte(1), z.lte(600)),
  default_pass_percentage: z.int({ error: 'Son kiriting' }).check(z.gte(0), z.lte(100)),
  allow_result_review: z.boolean(),
  ranking_visible_to_students: z.boolean(),
})
type SettingsValues = z.infer<typeof settingsSchema>

export function InstitutionSettingsPage() {
  const query = useQuery({ queryKey: ['admin-settings'], queryFn: adminApi.settings })
  const form = useForm<SettingsValues>({
    resolver: zodResolver(settingsSchema),
    values: query.data
      ? {
          name: query.data.institution.name,
          email: query.data.institution.email ?? '',
          phone: query.data.institution.phone ?? '',
          address: query.data.institution.address ?? '',
          timezone: query.data.institution.timezone,
          locale: query.data.institution.locale,
          ...query.data.settings,
        }
      : undefined,
  })
  const save = useMutation({
    mutationFn: (values: SettingsValues) =>
      adminApi.saveSettings({
        institution: { name: values.name, email: values.email || null, phone: values.phone || null, address: values.address || null, timezone: values.timezone, locale: values.locale },
        settings: { default_test_duration: values.default_test_duration, default_pass_percentage: values.default_pass_percentage, allow_result_review: values.allow_result_review, ranking_visible_to_students: values.ranking_visible_to_students },
      }),
    onSuccess: () => toast.success('Sozlamalar saqlandi'),
    onError: (error) => applyServerErrors(form, error, { 'institution.name': 'name', 'institution.email': 'email', 'institution.timezone': 'timezone' }),
  })

  if (query.isLoading) return <LoadingBlock />
  if (query.error) return <ErrorState error={query.error} onRetry={() => query.refetch()} />

  const errors = form.formState.errors

  return (
    <div className="max-w-3xl">
      <PageHeader title="Tashkilot sozlamalari" />
      <form className="space-y-4" onSubmit={form.handleSubmit((values) => save.mutate(values))} noValidate>
        <Card>
          <CardHeader>
            <CardTitle>Profil</CardTitle>
          </CardHeader>
          <CardContent className="grid gap-4 sm:grid-cols-2">
            <Field label="Nomi" htmlFor="name" error={errors.name?.message}>
              <Input id="name" {...form.register('name')} />
            </Field>
            <Field label="Email" htmlFor="email" error={errors.email?.message}>
              <Input id="email" type="email" {...form.register('email')} />
            </Field>
            <Field label="Telefon" htmlFor="phone">
              <Input id="phone" {...form.register('phone')} />
            </Field>
            <Field label="Manzil" htmlFor="address">
              <Input id="address" {...form.register('address')} />
            </Field>
            <Field label="Vaqt mintaqasi" htmlFor="timezone" error={errors.timezone?.message}>
              <Select id="timezone" {...form.register('timezone')}>
                {['Asia/Tashkent', 'Asia/Samarkand', 'UTC', 'Europe/Moscow'].map((zone) => (
                  <option key={zone} value={zone}>
                    {zone}
                  </option>
                ))}
              </Select>
            </Field>
            <Field label="Til" htmlFor="locale">
              <Select id="locale" {...form.register('locale')}>
                <option value="uz">O‘zbekcha</option>
                <option value="ru">Русский</option>
                <option value="en">English</option>
              </Select>
            </Field>
          </CardContent>
        </Card>
        <Card>
          <CardHeader>
            <CardTitle>Test qoidalari</CardTitle>
          </CardHeader>
          <CardContent className="grid gap-4 sm:grid-cols-2">
            <Field label="Standart davomiylik (daqiqa)" htmlFor="default_test_duration" error={errors.default_test_duration?.message}>
              <Input id="default_test_duration" type="number" {...form.register('default_test_duration', { valueAsNumber: true })} />
            </Field>
            <Field label="O‘tish bali (%)" htmlFor="default_pass_percentage" error={errors.default_pass_percentage?.message}>
              <Input id="default_pass_percentage" type="number" {...form.register('default_pass_percentage', { valueAsNumber: true })} />
            </Field>
            <label className="flex items-center gap-2 text-sm">
              <Checkbox {...form.register('allow_result_review')} /> Talabalar javoblar tahlilini ko‘ra oladi
            </label>
            <label className="flex items-center gap-2 text-sm">
              <Checkbox {...form.register('ranking_visible_to_students')} /> Reyting talabalarga ko‘rinadi
            </label>
          </CardContent>
        </Card>
        <Button type="submit" loading={save.isPending}>
          Saqlash
        </Button>
      </form>
    </div>
  )
}
