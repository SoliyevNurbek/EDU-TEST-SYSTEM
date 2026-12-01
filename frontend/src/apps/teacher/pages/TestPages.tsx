import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { BarChart3, FileText, Lock, Pencil, Plus, Send, Trash2, X } from 'lucide-react'
import { useState } from 'react'
import { Controller, useForm } from 'react-hook-form'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { z } from '@/lib/zod'
import { PercentBars } from '@/components/charts/Charts'
import { Field } from '@/components/forms/Field'
import { applyServerErrors, errorMessage } from '@/components/forms/serverErrors'
import { ConfirmAction } from '@/components/shared/ConfirmAction'
import { ErrorState, LoadingBlock, PageHeader, StatCard } from '@/components/shared/states'
import { DataTable } from '@/components/tables/DataTable'
import { Badge, StatusBadge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox, Input, Select, Textarea } from '@/components/ui/input'
import { pdfReports } from '@/features/imports/api'
import { difficultyLabel, questionsApi, teacherOptions, teacherTestsApi, testTypeLabel } from '@/features/tests/api'
import { useListParams } from '@/hooks/useListParams'
import { formatDateTime, fromLocalInput, toLocalInput } from '@/lib/utils'
import type { EduTest } from '@/types/api'

export function TeacherTestsPage() {
  const list = useListParams({ sort: '-created_at' })
  const navigate = useNavigate()
  const subjects = useQuery({ queryKey: teacherOptions.subjects.key, queryFn: teacherOptions.subjects.fn })
  const query = useQuery({ queryKey: ['teacher-tests', list.params], queryFn: () => teacherTestsApi.list(list.params) })

  return (
    <div>
      <PageHeader
        title="Testlar"
        description="Test yaratish, rejalashtirish, guruhlarga biriktirish va e’lon qilish."
        actions={
          <Button asChild>
            <Link to="/teacher/tests/new">
              <Plus /> Yangi test
            </Link>
          </Button>
        }
      />
      <DataTable<EduTest>
        list={list}
        data={query.data}
        isLoading={query.isLoading}
        error={query.error}
        onRetry={() => query.refetch()}
        onRowClick={(row) => navigate(`/teacher/tests/${row.id}`)}
        toolbar={
          <>
            <Select value={list.filterValue('subject_id')} onChange={(event) => list.setFilter('subject_id', event.target.value)} className="sm:w-44" aria-label="Fan">
              <option value="">Fan: barchasi</option>
              {subjects.data?.map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </Select>
            <Select value={list.filterValue('status')} onChange={(event) => list.setFilter('status', event.target.value)} className="sm:w-40" aria-label="Holat">
              <option value="">Holat: barchasi</option>
              <option value="draft">Qoralama</option>
              <option value="published">E’lon qilingan</option>
              <option value="closed">Yopilgan</option>
              <option value="archived">Arxiv</option>
            </Select>
          </>
        }
        columns={[
          { key: 'title', header: 'Test', sortKey: 'title', cell: (row) => <span className="font-medium">{row.title}</span> },
          { key: 'subject', header: 'Fan', cell: (row) => row.subject?.name },
          { key: 'type', header: 'Turi', cell: (row) => testTypeLabel[row.type], hideOnMobile: true },
          { key: 'starts', header: 'Boshlanish', sortKey: 'starts_at', cell: (row) => (row.starts_at ? formatDateTime(row.starts_at) : 'Darhol'), hideOnMobile: true },
          { key: 'results', header: 'Natijalar', cell: (row) => row.results_count ?? 0 },
          { key: 'status', header: 'Holat', sortKey: 'status', cell: (row) => <StatusBadge status={row.status} /> },
        ]}
      />
    </div>
  )
}

const testSchema = z.object({
    subject_id: z.string().check(z.minLength(1, 'Fanni tanlang')),
    title: z.string().check(z.trim(), z.minLength(2, 'Test nomini kiriting'), z.maxLength(255)),
    description: z.string().check(z.maxLength(5000)),
    type: z.enum(['weekly', 'monthly', 'midterm', 'final', 'practice']),
    question_count: z.int({ error: 'Son kiriting' }).check(z.gte(1, 'Kamida 1'), z.lte(500)),
    duration_minutes: z.int({ error: 'Son kiriting' }).check(z.gte(1), z.lte(600)),
    attempt_limit: z.int({ error: 'Son kiriting' }).check(z.gte(1), z.lte(20)),
    pass_percentage: z.int({ error: 'Son kiriting' }).check(z.gte(0), z.lte(100)),
    starts_at: z.string(),
    ends_at: z.string(),
    randomize_questions: z.boolean(),
    randomize_options: z.boolean(),
    show_results: z.boolean(),
    question_ids: z.array(z.number()),
  }).check(z.refine((value) => !value.starts_at || !value.ends_at || value.ends_at > value.starts_at, { message: 'Tugash vaqti boshlanishdan keyin bo‘lishi kerak', path: ['ends_at'] }))
type TestValues = z.infer<typeof testSchema>

const blankTest: TestValues = {
  subject_id: '',
  title: '',
  description: '',
  type: 'weekly',
  question_count: 10,
  duration_minutes: 30,
  attempt_limit: 1,
  pass_percentage: 60,
  starts_at: '',
  ends_at: '',
  randomize_questions: true,
  randomize_options: true,
  show_results: true,
  question_ids: [],
}

function QuestionPicker({ subjectId, value, onChange }: { subjectId: string; value: number[]; onChange: (ids: number[]) => void }) {
  const [search, setSearch] = useState('')
  const query = useQuery({
    queryKey: ['questions', 'picker', subjectId, search],
    queryFn: () => questionsApi.list({ search, per_page: 50, filter: { subject_id: subjectId } }),
    enabled: Boolean(subjectId),
  })

  if (!subjectId) return <p className="text-sm text-muted-foreground">Avval fanni tanlang.</p>

  const toggle = (id: number) => onChange(value.includes(id) ? value.filter((item) => item !== id) : [...value, id])

  return (
    <div className="space-y-2">
      <div className="flex flex-col gap-2 sm:flex-row sm:items-center">
        <Input value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Savollarni qidirish…" aria-label="Savollarni qidirish" />
        <span className="shrink-0 text-sm text-muted-foreground">Tanlangan: {value.length}</span>
        {value.length > 0 && (
          <Button type="button" variant="ghost" size="sm" onClick={() => onChange([])}>
            <X /> Tozalash
          </Button>
        )}
      </div>
      <div className="max-h-72 divide-y overflow-y-auto rounded-lg border">
        {query.isLoading && <LoadingBlock rows={3} />}
        {query.data?.data.length === 0 && <p className="p-3 text-sm text-muted-foreground">Bu fanda savollar yo‘q. Avval savollar bankiga savol qo‘shing.</p>}
        {query.data?.data.map((question) => (
          <label key={question.id} className="flex cursor-pointer items-start gap-3 p-3 text-sm hover:bg-muted/40">
            <Checkbox className="mt-0.5" checked={value.includes(question.id)} onChange={() => toggle(question.id)} />
            <span className="flex-1">{question.prompt}</span>
            <Badge variant="outline">{difficultyLabel[question.difficulty]}</Badge>
          </label>
        ))}
      </div>
      <p className="text-xs text-muted-foreground">Savol tanlanmasa, har bir talabaga fan bankidan “Savollar soni” miqdorida tasodifiy savollar beriladi.</p>
    </div>
  )
}

export function TestBuilderPage() {
  const params = useParams()
  const id = params.id ? Number(params.id) : null
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const subjects = useQuery({ queryKey: teacherOptions.subjects.key, queryFn: teacherOptions.subjects.fn })
  const existing = useQuery({ queryKey: ['teacher-tests', 'one', id], queryFn: () => teacherTestsApi.get(id!), enabled: id !== null })

  const form = useForm<TestValues>({
    resolver: zodResolver(testSchema),
    defaultValues: blankTest,
    values: existing.data
      ? {
          subject_id: String(existing.data.subject_id),
          title: existing.data.title,
          description: existing.data.description ?? '',
          type: existing.data.type,
          question_count: existing.data.question_count,
          duration_minutes: existing.data.duration_minutes,
          attempt_limit: existing.data.attempt_limit,
          pass_percentage: existing.data.pass_percentage,
          starts_at: toLocalInput(existing.data.starts_at),
          ends_at: toLocalInput(existing.data.ends_at),
          randomize_questions: existing.data.randomize_questions,
          randomize_options: existing.data.randomize_options,
          show_results: existing.data.show_results,
          question_ids: existing.data.question_ids ?? [],
        }
      : undefined,
  })
  const subjectId = form.watch('subject_id')
  const selectedCount = form.watch('question_ids').length

  const save = useMutation({
    mutationFn: (values: TestValues) => {
      const payload = { ...values, subject_id: Number(values.subject_id), description: values.description || null, starts_at: fromLocalInput(values.starts_at), ends_at: fromLocalInput(values.ends_at) }

      return id ? teacherTestsApi.update(id, payload) : teacherTestsApi.create(payload)
    },
    onSuccess: (test) => {
      toast.success('Test saqlandi')
      void queryClient.invalidateQueries({ queryKey: ['teacher-tests'] })
      navigate(`/teacher/tests/${test.id}`)
    },
    onError: (error) => applyServerErrors(form, error),
  })

  if (id && existing.isLoading) return <LoadingBlock rows={6} />
  if (id && existing.error) return <ErrorState error={existing.error} onRetry={() => existing.refetch()} />

  const errors = form.formState.errors

  return (
    <div className="mx-auto max-w-4xl">
      <PageHeader title={id ? 'Testni tahrirlash' : 'Yangi test'} description="Test qoralama sifatida saqlanadi; guruhlarga biriktirib e’lon qilganingizdan keyin talabalarga ko‘rinadi." />
      <form className="space-y-4" onSubmit={form.handleSubmit((values) => save.mutate(values))} noValidate>
        <Card>
          <CardHeader>
            <CardTitle>Asosiy</CardTitle>
          </CardHeader>
          <CardContent className="grid gap-4 sm:grid-cols-2">
            <Field label="Nomi" htmlFor="title" error={errors.title?.message} className="space-y-1.5 sm:col-span-2">
              <Input id="title" {...form.register('title')} />
            </Field>
            <Field label="Fan" htmlFor="subject_id" error={errors.subject_id?.message}>
              <Select
                id="subject_id"
                {...form.register('subject_id', {
                  onChange: () => form.setValue('question_ids', []),
                })}
              >
                <option value="">Tanlang</option>
                {subjects.data?.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </Select>
            </Field>
            <Field label="Turi" htmlFor="type">
              <Select id="type" {...form.register('type')}>
                {Object.entries(testTypeLabel).map(([value, label]) => (
                  <option key={value} value={value}>
                    {label}
                  </option>
                ))}
              </Select>
            </Field>
            <Field label="Tavsif" htmlFor="description" className="space-y-1.5 sm:col-span-2">
              <Textarea id="description" {...form.register('description')} />
            </Field>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Qoidalar va jadval</CardTitle>
          </CardHeader>
          <CardContent className="grid gap-4 sm:grid-cols-4">
            <Field label="Savollar soni" htmlFor="question_count" error={errors.question_count?.message} hint={selectedCount ? 'Tanlangan savollar soniga teng bo‘ladi' : undefined}>
              <Input id="question_count" type="number" disabled={selectedCount > 0} {...form.register('question_count', { valueAsNumber: true })} />
            </Field>
            <Field label="Davomiylik (daq.)" htmlFor="duration_minutes" error={errors.duration_minutes?.message}>
              <Input id="duration_minutes" type="number" {...form.register('duration_minutes', { valueAsNumber: true })} />
            </Field>
            <Field label="Urinishlar" htmlFor="attempt_limit" error={errors.attempt_limit?.message}>
              <Input id="attempt_limit" type="number" {...form.register('attempt_limit', { valueAsNumber: true })} />
            </Field>
            <Field label="O‘tish bali (%)" htmlFor="pass_percentage" error={errors.pass_percentage?.message}>
              <Input id="pass_percentage" type="number" {...form.register('pass_percentage', { valueAsNumber: true })} />
            </Field>
            <Field label="Boshlanish (ixtiyoriy)" htmlFor="starts_at" error={errors.starts_at?.message} className="space-y-1.5 sm:col-span-2">
              <Input id="starts_at" type="datetime-local" {...form.register('starts_at')} />
            </Field>
            <Field label="Tugash (ixtiyoriy)" htmlFor="ends_at" error={errors.ends_at?.message} className="space-y-1.5 sm:col-span-2">
              <Input id="ends_at" type="datetime-local" {...form.register('ends_at')} />
            </Field>
            <label className="flex items-center gap-2 text-sm sm:col-span-2">
              <Checkbox {...form.register('randomize_questions')} /> Savollar tartibini aralashtirish
            </label>
            <label className="flex items-center gap-2 text-sm sm:col-span-2">
              <Checkbox {...form.register('randomize_options')} /> Variantlarni aralashtirish
            </label>
            <label className="flex items-center gap-2 text-sm sm:col-span-4">
              <Checkbox {...form.register('show_results')} /> Topshirgandan keyin talabaga natija tahlilini ko‘rsatish
            </label>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Savollar</CardTitle>
          </CardHeader>
          <CardContent>
            <Controller control={form.control} name="question_ids" render={({ field }) => <QuestionPicker subjectId={subjectId} value={field.value} onChange={field.onChange} />} />
            {errors.question_ids && <p className="mt-2 text-sm text-destructive">{errors.question_ids.message}</p>}
          </CardContent>
        </Card>

        <div className="flex justify-end gap-2">
          <Button type="button" variant="outline" onClick={() => navigate(id ? `/teacher/tests/${id}` : '/teacher/tests')}>
            Bekor qilish
          </Button>
          <Button type="submit" loading={save.isPending}>
            Saqlash
          </Button>
        </div>
      </form>
    </div>
  )
}

export function TestDetailPage() {
  const id = Number(useParams().id)
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const test = useQuery({ queryKey: ['teacher-tests', 'one', id], queryFn: () => teacherTestsApi.get(id) })
  const groups = useQuery({ queryKey: teacherOptions.groups.key, queryFn: teacherOptions.groups.fn })
  const analytics = useQuery({ queryKey: ['teacher', 'analytics', String(id)], queryFn: () => teacherTestsApi.analytics(id), enabled: (test.data?.results_count ?? 0) > 0 })
  const [groupId, setGroupId] = useState('')

  const refresh = (updated: EduTest) => {
    queryClient.setQueryData(['teacher-tests', 'one', id], updated)
    void queryClient.invalidateQueries({ queryKey: ['teacher-tests'] })
  }

  const assign = useMutation({
    mutationFn: () => teacherTestsApi.assign(id, { group_ids: [Number(groupId)] }),
    onSuccess: (updated) => {
      setGroupId('')
      toast.success('Guruh biriktirildi')
      refresh(updated)
    },
    onError: (error) => toast.error(errorMessage(error)),
  })
  const unassign = useMutation({ mutationFn: (assignmentId: number) => teacherTestsApi.unassign(id, assignmentId), onSuccess: refresh, onError: (error) => toast.error(errorMessage(error)) })

  if (test.isLoading) return <LoadingBlock rows={6} />
  if (test.error || !test.data) return <ErrorState error={test.error} onRetry={() => test.refetch()} />

  const data = test.data
  const editable = (data.attempts_count ?? 0) === 0

  return (
    <div className="space-y-6">
      <PageHeader
        title={data.title}
        description={`${data.subject?.name ?? ''} · ${testTypeLabel[data.type]} · ${data.duration_minutes} daqiqa`}
        actions={
          <>
            <StatusBadge status={data.status} />
            <Button variant="outline" onClick={() => pdfReports.test(id, data.title).catch((error) => toast.error(errorMessage(error)))}>
              <FileText /> PDF
            </Button>
            {editable && (
              <Button variant="outline" asChild>
                <Link to={`/teacher/tests/${id}/edit`}>
                  <Pencil /> Tahrirlash
                </Link>
              </Button>
            )}
            {(data.status === 'draft' || data.status === 'closed') && (
              <ConfirmAction
                title="Testni e’lon qilish"
                description="Biriktirilgan talabalar testni ko‘radi va bildirishnoma oladi."
                variant="default"
                triggerVariant="default"
                size="default"
                confirmLabel="E’lon qilish"
                successMessage="Test e’lon qilindi"
                onConfirm={async () => refresh(await teacherTestsApi.publish(id))}
              >
                <Send /> E’lon qilish
              </ConfirmAction>
            )}
            {data.status === 'published' && (
              <ConfirmAction title="Testni yopish" description="Yangi urinishlar boshlanmaydi." confirmLabel="Yopish" triggerVariant="outline" size="default" successMessage="Test yopildi" onConfirm={async () => refresh(await teacherTestsApi.close(id))}>
                <Lock /> Yopish
              </ConfirmAction>
            )}
            <ConfirmAction
              title="Testni o‘chirish"
              description="Urinishlari bor test o‘chirilmaydi, arxivlanadi."
              confirmLabel="O‘chirish"
              triggerVariant="ghost"
              size="default"
              successMessage={(result) => (result && typeof result === 'object' && 'message' in result ? String(result.message) : 'Test o‘chirildi')}
              onConfirm={async () => {
                const result = await teacherTestsApi.remove(id)
                await queryClient.invalidateQueries({ queryKey: ['teacher-tests'] })
                navigate('/teacher/tests')

                return result
              }}
            >
              <Trash2 className="text-destructive" />
            </ConfirmAction>
          </>
        }
      />

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="Savollar" value={data.question_ids?.length ? `${data.question_ids.length} (tanlangan)` : `${data.question_count} (tasodifiy)`} />
        <StatCard label="Muddat" value={<span className="text-sm">{data.starts_at ? `${formatDateTime(data.starts_at)} — ${formatDateTime(data.ends_at)}` : 'Cheklanmagan'}</span>} />
        <StatCard label="Urinishlar" value={data.attempts_count ?? 0} hint={`Limit: ${data.attempt_limit} ta / talaba`} />
        <StatCard label="Natijalar" value={data.results_count ?? 0} hint={`O‘tish bali ${data.pass_percentage}%`} />
      </div>

      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle>Biriktirilgan guruhlar va talabalar</CardTitle>
          </CardHeader>
          <CardContent className="space-y-3">
            <div className="flex gap-2">
              <Select value={groupId} onChange={(event) => setGroupId(event.target.value)} aria-label="Guruh">
                <option value="">Guruhni tanlang</option>
                {groups.data
                  ?.filter((option) => !data.assignments?.some((assignment) => assignment.group?.id === Number(option.value)))
                  .map((option) => (
                    <option key={option.value} value={option.value}>
                      {option.label}
                    </option>
                  ))}
              </Select>
              <Button disabled={!groupId} loading={assign.isPending} onClick={() => assign.mutate()}>
                Biriktirish
              </Button>
            </div>
            <ul className="divide-y rounded-lg border">
              {(data.assignments ?? []).length === 0 && <li className="p-3 text-sm text-muted-foreground">Hali hech kimga biriktirilmagan.</li>}
              {data.assignments?.map((assignment) => (
                <li key={assignment.id} className="flex items-center justify-between p-3 text-sm">
                  <span>{assignment.group ? `Guruh: ${assignment.group.name}` : `Talaba: ${assignment.student?.name}`}</span>
                  <Button variant="ghost" size="sm" onClick={() => unassign.mutate(assignment.id)} aria-label="Olib tashlash">
                    <X />
                  </Button>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <BarChart3 className="size-4" /> Savollar bo‘yicha to‘g‘ri javoblar
            </CardTitle>
          </CardHeader>
          <CardContent>
            {(data.results_count ?? 0) === 0 ? (
              <p className="text-sm text-muted-foreground">Natijalar paydo bo‘lgach, har bir savol qanchalik qiyin bo‘lgani ko‘rinadi.</p>
            ) : analytics.isLoading ? (
              <LoadingBlock rows={3} />
            ) : (
              <PercentBars data={(analytics.data ?? []).map((row, index) => ({ label: `${index + 1}. ${row.prompt.slice(0, 16)}`, value: row.correct_rate }))} />
            )}
          </CardContent>
        </Card>
      </div>
      <Button variant="outline" asChild>
        <Link to={`/teacher/results?f_test_id=${id}`}>Ushbu test natijalari</Link>
      </Button>
    </div>
  )
}
