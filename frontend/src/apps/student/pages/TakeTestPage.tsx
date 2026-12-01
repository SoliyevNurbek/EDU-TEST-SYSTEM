import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { AlertTriangle, CheckCircle2, ChevronLeft, ChevronRight, Clock, CloudOff, Loader2 } from 'lucide-react'
import { useCallback, useEffect, useRef, useState } from 'react'
import { Navigate, useNavigate, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { errorMessage } from '@/components/forms/serverErrors'
import { ErrorState, LoadingBlock } from '@/components/shared/states'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Progress } from '@/components/ui/misc'
import { studentApi } from '@/features/attempts/api'
import { cn, formatDuration } from '@/lib/utils'
import { type SaveState, useAttemptSession } from '../hooks/useAttemptSession'

function SaveIndicator({ state }: { state: SaveState }) {
  if (state === 'saving')
    return (
      <span className="flex items-center gap-1 text-xs text-muted-foreground">
        <Loader2 className="size-3 animate-spin" /> Saqlanmoqda
      </span>
    )
  if (state === 'offline')
    return (
      <span className="flex items-center gap-1 text-xs text-warning">
        <CloudOff className="size-3" /> Aloqa yo‘q — javoblar qurilmada saqlandi
      </span>
    )
  if (state === 'error')
    return (
      <span className="flex items-center gap-1 text-xs text-destructive">
        <AlertTriangle className="size-3" /> Saqlanmadi, qayta urinilmoqda
      </span>
    )
  if (state === 'saved')
    return (
      <span className="flex items-center gap-1 text-xs text-success">
        <CheckCircle2 className="size-3" /> Saqlandi
      </span>
    )

  return null
}

export default function TakeTestPage() {
  const attemptId = Number(useParams().id)
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const attempt = useQuery({ queryKey: ['attempt', attemptId], queryFn: () => studentApi.attempt(attemptId), refetchOnWindowFocus: false, staleTime: Infinity })
  const [index, setIndex] = useState(0)
  const [confirmOpen, setConfirmOpen] = useState(false)
  const submitting = useRef(false)

  const submit = useMutation({
    mutationFn: async () => {
      if (session.hasPending()) await session.flush()

      return studentApi.submit(attemptId)
    },
    onSuccess: (response) => {
      void queryClient.invalidateQueries({ queryKey: ['student'] })
      navigate(`/student/results/${response.data.id}`, { replace: true })
    },
    onError: (error) => {
      submitting.current = false
      toast.error(errorMessage(error))
    },
  })

  const finish = useCallback(() => {
    if (submitting.current) return
    submitting.current = true
    submit.mutate()
  }, [submit])

  const onExpire = useCallback(() => {
    toast.info('Vaqt tugadi. Javoblaringiz topshirilmoqda…')
    finish()
  }, [finish])

  const session = useAttemptSession(attempt.data, onExpire)

  useEffect(() => {
    const warn = (event: BeforeUnloadEvent) => {
      if (session.hasPending()) event.preventDefault()
    }
    window.addEventListener('beforeunload', warn)

    return () => window.removeEventListener('beforeunload', warn)
  }, [session])

  if (attempt.isLoading) return <LoadingBlock rows={6} />
  if (attempt.error || !attempt.data) return <ErrorState error={attempt.error} onRetry={() => attempt.refetch()} />
  if (attempt.data.status !== 'in_progress') return <Navigate to="/student/results" replace />

  const questions = attempt.data.questions ?? []
  const question = questions[index]
  const answeredCount = questions.filter((item) => (session.answers[item.question_id] ?? []).length > 0).length
  const lowTime = session.remaining <= 60

  if (!question) return <ErrorState error={new Error('Savollar topilmadi')} />

  const selected = session.answers[question.question_id] ?? []
  const multiple = question.type === 'multiple_choice'

  const toggle = (optionId: number) => {
    const next = multiple ? (selected.includes(optionId) ? selected.filter((id) => id !== optionId) : [...selected, optionId]) : [optionId]
    session.choose(question.question_id, next)
  }

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-4">
      <div className="sticky top-14 z-20 -mx-4 space-y-2 border-b bg-background/95 px-4 py-3 backdrop-blur sm:mx-0 sm:rounded-xl sm:border">
        <div className="flex items-center justify-between gap-2">
          <p className="truncate font-medium">{attempt.data.test?.title}</p>
          <span className={cn('flex shrink-0 items-center gap-1.5 rounded-full px-3 py-1 font-mono text-sm font-semibold tabular-nums', lowTime ? 'bg-destructive/15 text-destructive' : 'bg-primary/10 text-primary')} aria-live="polite" aria-label="Qolgan vaqt">
            <Clock className="size-4" /> {formatDuration(session.remaining)}
          </span>
        </div>
        <Progress value={(answeredCount / questions.length) * 100} />
        <div className="flex items-center justify-between text-xs text-muted-foreground">
          <span>
            Javob berildi: {answeredCount} / {questions.length}
          </span>
          <SaveIndicator state={session.saveState} />
        </div>
      </div>

      <div className="rounded-xl border bg-card p-4 shadow-sm sm:p-6">
        <p className="mb-1 text-sm text-muted-foreground">
          {index + 1}-savol · {question.points} ball{multiple ? ' · bir nechta javob' : ''}
        </p>
        <h2 className="mb-5 whitespace-pre-wrap text-lg font-medium leading-relaxed">{question.prompt}</h2>
        {question.image_url && <img src={question.image_url} alt="Savolga oid rasm" loading="lazy" className="mb-5 max-h-80 w-full rounded-lg border object-contain" />}
        <div className="space-y-2.5" role={multiple ? 'group' : 'radiogroup'}>
          {question.options.map((option, optionIndex) => {
            const active = selected.includes(option.id)

            return (
              <button
                key={option.id}
                type="button"
                role={multiple ? 'checkbox' : 'radio'}
                aria-checked={active}
                onClick={() => toggle(option.id)}
                className={cn('flex w-full items-start gap-3 rounded-xl border p-4 text-left transition-colors active:scale-[0.995]', active ? 'border-primary bg-primary/8 ring-1 ring-primary' : 'hover:bg-accent')}
              >
                <span className={cn('flex size-7 shrink-0 items-center justify-center rounded-full border text-sm font-semibold', active ? 'border-primary bg-primary text-primary-foreground' : 'text-muted-foreground')}>{String.fromCharCode(65 + optionIndex)}</span>
                <span className="pt-0.5">{option.text}</span>
              </button>
            )
          })}
        </div>
      </div>

      <div className="flex items-center justify-between gap-2">
        <Button variant="outline" size="lg" disabled={index === 0} onClick={() => setIndex(index - 1)}>
          <ChevronLeft /> Oldingi
        </Button>
        {index < questions.length - 1 ? (
          <Button size="lg" onClick={() => setIndex(index + 1)}>
            Keyingi <ChevronRight />
          </Button>
        ) : (
          <Button size="lg" onClick={() => setConfirmOpen(true)}>
            Yakunlash
          </Button>
        )}
      </div>

      <div className="rounded-xl border bg-card p-3">
        <p className="mb-2 text-xs text-muted-foreground">Savollar</p>
        <div className="grid grid-cols-8 gap-1.5 sm:grid-cols-12">
          {questions.map((item, itemIndex) => {
            const answered = (session.answers[item.question_id] ?? []).length > 0

            return (
              <button
                key={item.question_id}
                onClick={() => setIndex(itemIndex)}
                className={cn('aspect-square rounded-lg text-sm font-medium tabular-nums', itemIndex === index ? 'ring-2 ring-primary' : '', answered ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground')}
                aria-label={`${itemIndex + 1}-savol${answered ? ', javob berilgan' : ''}`}
              >
                {itemIndex + 1}
              </button>
            )
          })}
        </div>
      </div>
      <Button variant="secondary" onClick={() => setConfirmOpen(true)} className="w-full">
        Testni yakunlash
      </Button>

      <Dialog open={confirmOpen} onOpenChange={setConfirmOpen}>
        <DialogContent title="Testni yakunlaysizmi?" description={answeredCount < questions.length ? `${questions.length - answeredCount} ta savolga javob berilmagan.` : 'Barcha savollarga javob berdingiz.'}>
          <p className="mb-4 text-sm text-muted-foreground">Yakunlangandan keyin javoblarni o‘zgartirib bo‘lmaydi.</p>
          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={() => setConfirmOpen(false)}>
              Davom etish
            </Button>
            <Button loading={submit.isPending} onClick={finish}>
              Yakunlash
            </Button>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  )
}
