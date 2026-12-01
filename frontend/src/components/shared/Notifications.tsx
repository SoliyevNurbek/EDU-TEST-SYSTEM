import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Bell, CalendarClock, CheckCircle2, Megaphone, PlayCircle, TimerReset } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { Link } from 'react-router-dom'
import { toast } from 'sonner'
import { z } from '@/lib/zod'
import { Field } from '@/components/forms/Field'
import { applyServerErrors } from '@/components/forms/serverErrors'
import { EmptyState, ErrorState, LoadingBlock, PageHeader } from '@/components/shared/states'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Input, Select, Textarea } from '@/components/ui/input'
import { notificationsApi } from '@/features/imports/api'
import { formatDateTime, formatPercent } from '@/lib/utils'
import type { AppNotification, Role } from '@/types/api'

export const NOTIFICATIONS_KEY = ['notifications'] as const

function describe(item: AppNotification): { icon: typeof Bell; title: string; text: string; link?: string } {
  const { data } = item

  switch (data.kind) {
    case 'test_published':
      return { icon: Bell, title: `Yangi test: ${data.title}`, text: `${data.duration_minutes} daqiqa${data.ends_at ? ` · ${formatDateTime(data.ends_at)} gacha` : ''}`, link: '/student/tests' }
    case 'test_upcoming':
      return { icon: CalendarClock, title: `Test yaqinlashmoqda: ${data.title}`, text: `Boshlanishi: ${formatDateTime(data.starts_at)}`, link: '/student/tests' }
    case 'test_opened':
      return { icon: PlayCircle, title: `Test ochildi: ${data.title}`, text: `${data.duration_minutes} daqiqa`, link: '/student/tests' }
    case 'test_deadline':
      return { icon: TimerReset, title: `Muddat tugamoqda: ${data.title}`, text: `${formatDateTime(data.ends_at)} gacha topshiring`, link: '/student/tests' }
    case 'result_ready':
      return { icon: CheckCircle2, title: `Natija tayyor: ${data.title}`, text: data.percentage !== null && data.percentage !== undefined ? `Natija: ${formatPercent(data.percentage)}` : 'Natija baholandi', link: data.result_id ? `/student/results/${data.result_id}` : undefined }
    default:
      return { icon: Megaphone, title: data.title ?? 'E’lon', text: `${data.body ?? ''}${data.sender ? ` — ${data.sender}` : ''}` }
  }
}

/** In-app notifications for every role, from GET /notifications. */
export function NotificationsPage() {
  const queryClient = useQueryClient()
  const query = useQuery({ queryKey: NOTIFICATIONS_KEY, queryFn: notificationsApi.list })
  const markRead = useMutation({ mutationFn: () => notificationsApi.markRead(), onSuccess: () => queryClient.invalidateQueries({ queryKey: NOTIFICATIONS_KEY }) })

  return (
    <div className="mx-auto max-w-2xl space-y-4">
      <PageHeader
        title="Bildirishnomalar"
        actions={
          (query.data?.unread_count ?? 0) > 0 && (
            <Button variant="outline" size="sm" loading={markRead.isPending} onClick={() => markRead.mutate()}>
              Hammasini o‘qilgan deb belgilash
            </Button>
          )
        }
      />
      {query.isLoading ? (
        <LoadingBlock />
      ) : query.error ? (
        <ErrorState error={query.error} onRetry={() => query.refetch()} />
      ) : query.data?.data.length === 0 ? (
        <EmptyState icon={Bell} title="Bildirishnomalar yo‘q" />
      ) : (
        <div className="divide-y rounded-xl border bg-card">
          {query.data?.data.map((item) => {
            const view = describe(item)
            const body = (
              <>
                <view.icon className={`mt-0.5 size-4 shrink-0 ${item.read_at ? 'text-muted-foreground' : 'text-primary'}`} />
                <div className="min-w-0">
                  <p className="text-sm font-medium">{view.title}</p>
                  <p className="whitespace-pre-wrap text-xs text-muted-foreground">
                    {view.text} · {formatDateTime(item.created_at)}
                  </p>
                </div>
              </>
            )
            const className = `flex gap-3 p-4 ${item.read_at ? '' : 'bg-primary/5'}`

            return view.link ? (
              <Link key={item.id} to={view.link} className={`${className} hover:bg-accent`}>
                {body}
              </Link>
            ) : (
              <div key={item.id} className={className}>
                {body}
              </div>
            )
          })}
        </div>
      )}
    </div>
  )
}

export function NotificationBell({ role }: { role: Role }) {
  const query = useQuery({ queryKey: NOTIFICATIONS_KEY, queryFn: notificationsApi.list, refetchInterval: 60_000 })
  const unread = query.data?.unread_count ?? 0

  return (
    <Button variant="ghost" size="icon-sm" asChild>
      <Link to={`/${role}/notifications`} aria-label={`Bildirishnomalar${unread ? `, ${unread} ta o‘qilmagan` : ''}`} className="relative">
        <Bell />
        {unread > 0 && <span className="absolute -right-0.5 -top-0.5 flex min-w-4 items-center justify-center rounded-full bg-destructive px-1 text-[10px] font-semibold text-destructive-foreground">{unread > 99 ? '99+' : unread}</span>}
      </Link>
    </Button>
  )
}

const announcementSchema = z.object({
  title: z.string().check(z.trim(), z.minLength(2, 'Sarlavha kiriting'), z.maxLength(150)),
  body: z.string().check(z.trim(), z.minLength(2, 'Matn kiriting'), z.maxLength(2000)),
  role: z.string(),
})

/** Announcement to institution members (admin) or platform-wide (superadmin). */
export function AnnouncementButton({ area }: { area: 'superadmin' | 'admin' }) {
  const [open, setOpen] = useState(false)
  const form = useForm<z.infer<typeof announcementSchema>>({ resolver: zodResolver(announcementSchema), defaultValues: { title: '', body: '', role: '' } })
  const send = useMutation({
    mutationFn: (values: z.infer<typeof announcementSchema>) => notificationsApi.announce(area, { ...values, role: values.role || null }),
    onSuccess: (result) => {
      toast.success(`E’lon ${result.recipients} kishiga yuborildi`)
      form.reset()
      setOpen(false)
    },
    onError: (error) => applyServerErrors(form, error),
  })

  return (
    <>
      <Button variant="outline" onClick={() => setOpen(true)}>
        <Megaphone /> E’lon yuborish
      </Button>
      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title="E’lon yuborish" description={area === 'admin' ? 'Tashkilotingiz foydalanuvchilariga' : 'Barcha tashkilotlar foydalanuvchilariga'}>
          <form className="space-y-4" onSubmit={form.handleSubmit((values) => send.mutate(values))} noValidate>
            <Field label="Sarlavha" htmlFor="announcement-title" error={form.formState.errors.title?.message}>
              <Input id="announcement-title" {...form.register('title')} />
            </Field>
            <Field label="Matn" htmlFor="announcement-body" error={form.formState.errors.body?.message}>
              <Textarea id="announcement-body" {...form.register('body')} />
            </Field>
            <Field label="Kimga" htmlFor="announcement-role">
              <Select id="announcement-role" {...form.register('role')}>
                <option value="">Hammaga</option>
                {area === 'superadmin' && <option value="admin">Administratorlarga</option>}
                <option value="teacher">O‘qituvchilarga</option>
                <option value="student">Talabalarga</option>
              </Select>
            </Field>
            <div className="flex justify-end">
              <Button type="submit" loading={send.isPending}>
                Yuborish
              </Button>
            </div>
          </form>
        </DialogContent>
      </Dialog>
    </>
  )
}
