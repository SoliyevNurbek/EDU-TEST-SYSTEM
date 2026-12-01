import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ImageIcon, ImagePlus, Pencil, Plus, Trash2, Upload } from 'lucide-react'
import { useState } from 'react'
import { useFieldArray, useForm } from 'react-hook-form'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { z } from '@/lib/zod'
import { Field } from '@/components/forms/Field'
import { applyServerErrors, errorMessage } from '@/components/forms/serverErrors'
import { ConfirmAction } from '@/components/shared/ConfirmAction'
import { ImportDialog } from '@/components/shared/ImportPanel'
import { ErrorState, LoadingBlock, PageHeader } from '@/components/shared/states'
import { DataTable } from '@/components/tables/DataTable'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Checkbox, Input, Select, Textarea } from '@/components/ui/input'
import { categoriesApi, difficultyLabel, questionsApi, questionTypeLabel, teacherOptions } from '@/features/tests/api'
import { useListParams } from '@/hooks/useListParams'
import type { Question } from '@/types/api'

export function QuestionBankPage() {
  const [importOpen, setImportOpen] = useState(false)
  const list = useListParams({ sort: '-created_at' })
  const queryClient = useQueryClient()
  const navigate = useNavigate()
  const subjects = useQuery({ queryKey: teacherOptions.subjects.key, queryFn: teacherOptions.subjects.fn })
  const query = useQuery({ queryKey: ['questions', list.params], queryFn: () => questionsApi.list(list.params) })

  return (
    <div>
      <PageHeader
        title="Savollar banki"
        description="Savolni tahrirlash avval topshirilgan testlarga ta’sir qilmaydi."
        actions={
          <>
            <Button variant="outline" onClick={() => setImportOpen(true)}>
              <Upload /> Excel import
            </Button>
            <Button asChild>
              <Link to="/teacher/questions/new">
                <Plus /> Yangi savol
              </Link>
            </Button>
          </>
        }
      />
      <DataTable<Question>
        list={list}
        searchPlaceholder="Savol matni bo‘yicha…"
        data={query.data}
        isLoading={query.isLoading}
        error={query.error}
        onRetry={() => query.refetch()}
        onRowClick={(row) => navigate(`/teacher/questions/${row.id}`)}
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
            <Select value={list.filterValue('difficulty')} onChange={(event) => list.setFilter('difficulty', event.target.value)} className="sm:w-36" aria-label="Qiyinlik">
              <option value="">Qiyinlik</option>
              {Object.entries(difficultyLabel).map(([value, label]) => (
                <option key={value} value={value}>
                  {label}
                </option>
              ))}
            </Select>
            <Select value={list.filterValue('type')} onChange={(event) => list.setFilter('type', event.target.value)} className="sm:w-44" aria-label="Turi">
              <option value="">Turi</option>
              {Object.entries(questionTypeLabel).map(([value, label]) => (
                <option key={value} value={value}>
                  {label}
                </option>
              ))}
            </Select>
          </>
        }
        columns={[
          { key: 'prompt', header: 'Savol', cell: (row) => <span className="line-clamp-2 max-w-md">{row.has_image && <ImageIcon className="mr-1 inline size-3.5 text-primary" aria-label="Rasmli" />}{row.prompt}</span> },
          { key: 'subject', header: 'Fan', cell: (row) => row.subject?.name },
          { key: 'category', header: 'Kategoriya', cell: (row) => row.category?.name ?? '—', hideOnMobile: true },
          { key: 'type', header: 'Turi', cell: (row) => questionTypeLabel[row.type], hideOnMobile: true },
          { key: 'difficulty', header: 'Qiyinlik', sortKey: 'difficulty', cell: (row) => <Badge variant={row.difficulty === 'hard' ? 'destructive' : row.difficulty === 'easy' ? 'success' : 'secondary'}>{difficultyLabel[row.difficulty]}</Badge> },
          { key: 'points', header: 'Ball', sortKey: 'points', cell: (row) => row.points },
        ]}
        rowActions={(row) => (
          <>
            <Button variant="ghost" size="sm" asChild aria-label="Tahrirlash">
              <Link to={`/teacher/questions/${row.id}`}>
                <Pencil />
              </Link>
            </Button>
            <ConfirmAction
              title="Savolni o‘chirish"
              description={row.prompt.slice(0, 120)}
              confirmLabel="O‘chirish"
              successMessage="Savol o‘chirildi"
              onConfirm={async () => {
                await questionsApi.remove(row.id)
                await queryClient.invalidateQueries({ queryKey: ['questions'] })
              }}
            >
              <Trash2 className="text-destructive" />
            </ConfirmAction>
          </>
        )}
      />
      <ImportDialog open={importOpen} onOpenChange={setImportOpen} area="teacher" type="questions" invalidate={['questions', 'categories']} />
    </div>
  )
}

const questionSchema = z.object({
    subject_id: z.string().check(z.minLength(1, 'Fanni tanlang')),
    category_id: z.string(),
    prompt: z.string().check(z.trim(), z.minLength(3, 'Savol matnini kiriting'), z.maxLength(5000)),
    type: z.enum(['single_choice', 'multiple_choice', 'true_false']),
    difficulty: z.enum(['easy', 'medium', 'hard']),
    points: z.int({ error: 'Son kiriting' }).check(z.gte(1), z.lte(100)),
    explanation: z.string().check(z.maxLength(5000)),
    options: z.array(z.object({ text: z.string().check(z.trim(), z.minLength(1, 'Variant matnini kiriting'), z.maxLength(1000)), is_correct: z.boolean() })).check(z.minLength(2, 'Kamida 2 ta variant'), z.maxLength(10)),
  }).check(z.superRefine((value, ctx) => {
    const correct = value.options.filter((option) => option.is_correct).length
    if (correct === 0) ctx.addIssue({ code: 'custom', path: ['options'], message: 'Kamida bitta to‘g‘ri javobni belgilang' })
    if (value.type !== 'multiple_choice' && correct > 1) ctx.addIssue({ code: 'custom', path: ['options'], message: 'Bu turda faqat bitta to‘g‘ri javob bo‘ladi' })
    if (value.type === 'true_false' && value.options.length !== 2) ctx.addIssue({ code: 'custom', path: ['options'], message: 'To‘g‘ri/Noto‘g‘ri savolida aynan 2 ta variant bo‘ladi' })
  }))
type QuestionValues = z.infer<typeof questionSchema>

const blank: QuestionValues = {
  subject_id: '',
  category_id: '',
  prompt: '',
  type: 'single_choice',
  difficulty: 'medium',
  points: 1,
  explanation: '',
  options: [
    { text: '', is_correct: true },
    { text: '', is_correct: false },
    { text: '', is_correct: false },
    { text: '', is_correct: false },
  ],
}

export function QuestionEditorPage() {
  const params = useParams()
  const id = params.id ? Number(params.id) : null
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const subjects = useQuery({ queryKey: teacherOptions.subjects.key, queryFn: teacherOptions.subjects.fn })
  const question = useQuery({ queryKey: ['questions', 'one', id], queryFn: () => questionsApi.get(id!), enabled: id !== null })

  const form = useForm<QuestionValues>({
    resolver: zodResolver(questionSchema),
    defaultValues: blank,
    values: question.data
      ? {
          subject_id: String(question.data.subject_id),
          category_id: question.data.category_id ? String(question.data.category_id) : '',
          prompt: question.data.prompt,
          type: question.data.type,
          difficulty: question.data.difficulty,
          points: question.data.points,
          explanation: question.data.explanation ?? '',
          options: (question.data.options ?? []).map((option) => ({ text: option.text, is_correct: option.is_correct })),
        }
      : undefined,
  })
  const options = useFieldArray({ control: form.control, name: 'options' })
  const subjectId = form.watch('subject_id')
  const type = form.watch('type')
  const categories = useQuery({ queryKey: ['categories', 'for-subject', subjectId], queryFn: () => categoriesApi.all({ filter: { subject_id: subjectId } }), enabled: Boolean(subjectId) })

  const save = useMutation({
    mutationFn: (values: QuestionValues) => {
      const payload = { ...values, subject_id: Number(values.subject_id), category_id: values.category_id ? Number(values.category_id) : null, explanation: values.explanation || null }

      return id ? questionsApi.update(id, payload) : questionsApi.create(payload)
    },
    onSuccess: () => {
      toast.success('Savol saqlandi')
      void queryClient.invalidateQueries({ queryKey: ['questions'] })
      navigate('/teacher/questions')
    },
    onError: (error) => applyServerErrors(form, error),
  })

  const setType = (value: QuestionValues['type']) => {
    form.setValue('type', value)
    if (value === 'true_false') {
      options.replace([
        { text: 'To‘g‘ri', is_correct: true },
        { text: 'Noto‘g‘ri', is_correct: false },
      ])
    }
  }

  const markCorrect = (index: number, checked: boolean) => {
    if (type === 'multiple_choice') {
      form.setValue(`options.${index}.is_correct`, checked, { shouldValidate: form.formState.isSubmitted })
    } else {
      form.getValues('options').forEach((_, i) => form.setValue(`options.${i}.is_correct`, i === index, { shouldValidate: form.formState.isSubmitted }))
    }
  }

  if (id && question.isLoading) return <LoadingBlock rows={6} />
  if (id && question.error) return <ErrorState error={question.error} onRetry={() => question.refetch()} />

  const errors = form.formState.errors
  const watchedOptions = form.watch('options')

  return (
    <div className="mx-auto max-w-3xl">
      <PageHeader title={id ? 'Savolni tahrirlash' : 'Yangi savol'} />
      <form onSubmit={form.handleSubmit((values) => save.mutate(values))} className="space-y-4" noValidate>
        <Card>
          <CardContent className="grid gap-4 p-5 sm:grid-cols-2">
            <Field label="Fan" htmlFor="subject_id" error={errors.subject_id?.message}>
              <Select id="subject_id" {...form.register('subject_id')}>
                <option value="">Tanlang</option>
                {subjects.data?.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </Select>
            </Field>
            <Field label="Kategoriya" htmlFor="category_id" error={errors.category_id?.message}>
              <Select id="category_id" {...form.register('category_id')} disabled={!subjectId}>
                <option value="">Kategoriyasiz</option>
                {categories.data?.map((category) => (
                  <option key={category.id} value={category.id}>
                    {category.name}
                  </option>
                ))}
              </Select>
            </Field>
            <Field label="Savol matni" htmlFor="prompt" error={errors.prompt?.message} className="space-y-1.5 sm:col-span-2">
              <Textarea id="prompt" rows={4} {...form.register('prompt')} />
            </Field>
            <Field label="Turi" htmlFor="type">
              <Select id="type" value={type} onChange={(event) => setType(event.target.value as QuestionValues['type'])}>
                {Object.entries(questionTypeLabel).map(([value, label]) => (
                  <option key={value} value={value}>
                    {label}
                  </option>
                ))}
              </Select>
            </Field>
            <div className="grid grid-cols-2 gap-4">
              <Field label="Qiyinlik" htmlFor="difficulty">
                <Select id="difficulty" {...form.register('difficulty')}>
                  {Object.entries(difficultyLabel).map(([value, label]) => (
                    <option key={value} value={value}>
                      {label}
                    </option>
                  ))}
                </Select>
              </Field>
              <Field label="Ball" htmlFor="points" error={errors.points?.message}>
                <Input id="points" type="number" min={1} max={100} {...form.register('points', { valueAsNumber: true })} />
              </Field>
            </div>
          </CardContent>
        </Card>

        <Card>
          <CardContent className="space-y-3 p-5">
            <div className="flex items-center justify-between">
              <p className="font-medium">Javob variantlari</p>
              <p className="text-xs text-muted-foreground">{type === 'multiple_choice' ? 'Bir nechta to‘g‘ri javob mumkin' : 'Bitta to‘g‘ri javobni belgilang'}</p>
            </div>
            {options.fields.map((option, index) => (
              <div key={option.id} className="flex items-start gap-2">
                <label className="mt-2.5 flex items-center" aria-label={`${index + 1}-variant to‘g‘ri`}>
                  <Checkbox checked={watchedOptions[index]?.is_correct ?? false} onChange={(event) => markCorrect(index, event.target.checked)} />
                </label>
                <div className="flex-1 space-y-1">
                  <Input placeholder={`${String.fromCharCode(65 + index)} variant`} aria-invalid={Boolean(errors.options?.[index]?.text)} disabled={type === 'true_false'} {...form.register(`options.${index}.text`)} />
                  {errors.options?.[index]?.text && <p className="text-xs text-destructive">{errors.options[index]?.text?.message}</p>}
                </div>
                {type !== 'true_false' && options.fields.length > 2 && (
                  <Button type="button" variant="ghost" size="icon-sm" onClick={() => options.remove(index)} aria-label="Variantni o‘chirish">
                    <Trash2 />
                  </Button>
                )}
              </div>
            ))}
            {(errors.options?.message || errors.options?.root?.message) && <p className="text-sm text-destructive">{errors.options?.message ?? errors.options?.root?.message}</p>}
            {type !== 'true_false' && options.fields.length < 10 && (
              <Button type="button" variant="outline" size="sm" onClick={() => options.append({ text: '', is_correct: false })}>
                <Plus /> Variant qo‘shish
              </Button>
            )}
          </CardContent>
        </Card>

        <QuestionImage question={question.data} onChange={(updated) => queryClient.setQueryData(['questions', 'one', id], updated)} />

        <Card>
          <CardContent className="p-5">
            <Field label="Izoh (natijada ko‘rsatilmaydi, faqat o‘qituvchi uchun)" htmlFor="explanation">
              <Textarea id="explanation" {...form.register('explanation')} />
            </Field>
          </CardContent>
        </Card>

        <div className="flex justify-end gap-2">
          <Button type="button" variant="outline" onClick={() => navigate('/teacher/questions')}>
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

/**
 * Question image: JPEG/PNG/WebP up to 2 MB. The server validates, re-encodes and
 * stores it privately; the preview is loaded through the authorized image URL.
 */
function QuestionImage({ question, onChange }: { question?: Question; onChange: (question: Question) => void }) {
  const [busy, setBusy] = useState(false)

  if (!question) {
    return (
      <Card>
        <CardContent className="p-5 text-sm text-muted-foreground">Rasm qo‘shish uchun avval savolni saqlang.</CardContent>
      </Card>
    )
  }

  const upload = async (file: File | undefined) => {
    if (!file) return
    if (file.size > 2 * 1024 * 1024) {
      toast.error('Rasm hajmi 2 MB dan oshmasligi kerak')

      return
    }
    setBusy(true)
    try {
      onChange(await questionsApi.uploadImage(question.id, file))
      toast.success('Rasm yuklandi')
    } catch (error) {
      toast.error(errorMessage(error))
    } finally {
      setBusy(false)
    }
  }

  const remove = async () => {
    setBusy(true)
    try {
      onChange(await questionsApi.removeImage(question.id))
      toast.success('Rasm o‘chirildi')
    } catch (error) {
      toast.error(errorMessage(error))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Card>
      <CardContent className="space-y-3 p-5">
        <p className="font-medium">Rasm</p>
        {question.image_url ? (
          <img src={question.image_url} alt="Savol rasmi" className="max-h-72 rounded-lg border object-contain" />
        ) : (
          <p className="text-sm text-muted-foreground">Rasm biriktirilmagan.</p>
        )}
        <div className="flex flex-wrap gap-2">
          <Button type="button" variant="outline" asChild disabled={busy}>
            <label className="cursor-pointer">
              <ImagePlus /> {question.image_url ? 'Almashtirish' : 'Rasm yuklash'}
              <input type="file" accept="image/jpeg,image/png,image/webp" className="sr-only" onChange={(event) => void upload(event.target.files?.[0])} />
            </label>
          </Button>
          {question.image_url && (
            <Button type="button" variant="ghost" onClick={remove} loading={busy}>
              <Trash2 className="text-destructive" /> O‘chirish
            </Button>
          )}
        </div>
        <p className="text-xs text-muted-foreground">JPEG, PNG yoki WebP, 2 MB gacha. Avval topshirilgan testlarda eski rasm saqlanib qoladi.</p>
      </CardContent>
    </Card>
  )
}
