import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery } from '@tanstack/react-query'
import { CheckCircle2, RefreshCw, XCircle } from 'lucide-react'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { toast } from 'sonner'
import { z } from '@/lib/zod'
import { DailyTrendChart } from '@/components/charts/Charts'
import { AuditLogPage } from '@/components/shared/AuditLogTable'
import { Field } from '@/components/forms/Field'
import { applyServerErrors } from '@/components/forms/serverErrors'
import { ErrorState, LoadingBlock, PageHeader, StatCard } from '@/components/shared/states'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox, Input, Select, Textarea } from '@/components/ui/input'
import { Table, Td, Th } from '@/components/ui/misc'
import { platformApi } from '@/features/institutions/api'
import { formatDateTime, formatNumber } from '@/lib/utils'

export function AnalyticsPage() {
  const [days, setDays] = useState(30)
  const query = useQuery({ queryKey: ['superadmin', 'analytics', days], queryFn: () => platformApi.analytics(days) })
  const total = query.data?.daily.reduce((sum, point) => sum + point.results, 0) ?? 0

  return (
    <div className="space-y-6">
      <PageHeader
        title="Global analitika"
        actions={
          <Select value={days} onChange={(event) => setDays(Number(event.target.value))} className="w-36" aria-label="Davr">
            <option value={7}>7 kun</option>
            <option value={30}>30 kun</option>
            <option value={90}>90 kun</option>
            <option value={180}>180 kun</option>
          </Select>
        }
      />
      {query.error ? (
        <ErrorState error={query.error} onRetry={() => query.refetch()} />
      ) : (
        <>
          <div className="grid grid-cols-2 gap-3 lg:grid-cols-3">
            <StatCard label="Natijalar" value={formatNumber(total)} loading={query.isLoading} />
            <StatCard label="Faol kunlar" value={formatNumber(query.data?.daily.length)} loading={query.isLoading} />
            <StatCard label="Faol tashkilotlar" value={formatNumber(query.data?.by_institution.filter((row) => row.results_count > 0).length)} loading={query.isLoading} />
          </div>
          <Card>
            <CardHeader>
              <CardTitle>Kunlik natijalar</CardTitle>
            </CardHeader>
            <CardContent>{query.isLoading ? <LoadingBlock /> : <DailyTrendChart data={query.data?.daily ?? []} height={280} />}</CardContent>
          </Card>
          <Card>
            <CardHeader>
              <CardTitle>Eng faol tashkilotlar</CardTitle>
            </CardHeader>
            <Table>
              <thead className="border-y bg-muted/40">
                <tr>
                  <Th>Tashkilot</Th>
                  <Th className="text-right">Foydalanuvchilar</Th>
                  <Th className="text-right">Natijalar</Th>
                </tr>
              </thead>
              <tbody className="divide-y">
                {query.data?.by_institution.map((row) => (
                  <tr key={row.id}>
                    <Td>{row.name}</Td>
                    <Td className="text-right tabular-nums">{formatNumber(row.users_count)}</Td>
                    <Td className="text-right tabular-nums">{formatNumber(row.results_count)}</Td>
                  </tr>
                ))}
              </tbody>
            </Table>
          </Card>
        </>
      )}
    </div>
  )
}

export function HealthPage() {
  const query = useQuery({ queryKey: ['superadmin', 'health'], queryFn: platformApi.health, refetchInterval: 30_000 })
  const data = query.data

  return (
    <div className="space-y-6">
      <PageHeader
        title="Tizim holati"
        description={data ? `Oxirgi tekshiruv: ${formatDateTime(data.checked_at)} · har 30 soniyada yangilanadi` : undefined}
        actions={
          <Button variant="outline" onClick={() => query.refetch()} loading={query.isFetching}>
            <RefreshCw /> Tekshirish
          </Button>
        }
      />
      {query.isLoading ? (
        <LoadingBlock />
      ) : query.error || !data ? (
        <ErrorState error={query.error} onRetry={() => query.refetch()} />
      ) : (
        <>
          <Card className={data.status === 'ok' ? 'border-success/40' : 'border-destructive/40'}>
            <CardContent className="flex items-center gap-3 p-5">
              {data.status === 'ok' ? <CheckCircle2 className="size-6 text-success" /> : <XCircle className="size-6 text-destructive" />}
              <p className="font-medium">{data.status === 'ok' ? 'Barcha xizmatlar ishlayapti' : 'Ayrim xizmatlarda muammo bor'}</p>
            </CardContent>
          </Card>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {Object.entries(data.checks).map(([name, check]) => (
              <StatCard key={name} label={name === 'database' ? 'Ma’lumotlar bazasi' : name === 'cache' ? 'Kesh' : name} value={check.ok ? 'OK' : 'Xato'} hint={`${check.latency_ms} ms${check.error ? ` · ${check.error}` : ''}`} />
            ))}
            <StatCard label="Navbatdagi vazifalar" value={data.queue.pending_jobs ?? '—'} hint={`Ulanish: ${data.queue.connection}`} />
            <StatCard label="Xato bergan vazifalar" value={data.queue.failed_jobs ?? '—'} />
          </div>
          <Card>
            <CardHeader>
              <CardTitle>Muhit</CardTitle>
            </CardHeader>
            <CardContent className="flex flex-wrap gap-2">
              {Object.entries(data.runtime).map(([key, value]) => (
                <Badge key={key} variant="outline" className="font-mono">
                  {key}: {value}
                </Badge>
              ))}
            </CardContent>
          </Card>
        </>
      )}
    </div>
  )
}

export function SuperadminAuditLogsPage() {
  return <AuditLogPage queryKey="superadmin-audit" fetcher={platformApi.auditLogs} showInstitution />
}

const generalSchema = z.object({
  platform_name: z.string().check(z.trim(), z.minLength(2, 'Nomini kiriting')),
  support_email: z.union([z.email('Noto‘g‘ri email'), z.literal('')]),
  default_locale: z.enum(['uz', 'ru', 'en']),
  maintenance_message: z.string().check(z.maxLength(500)),
})

export function PlatformSettingsPage() {
  const query = useQuery({ queryKey: ['platform-settings', 'general'], queryFn: () => platformApi.settings<Record<string, unknown>>('general') })
  const form = useForm<z.infer<typeof generalSchema>>({
    resolver: zodResolver(generalSchema),
    values: query.data
      ? {
          platform_name: String(query.data.platform_name ?? ''),
          support_email: String(query.data.support_email ?? ''),
          default_locale: (query.data.default_locale as 'uz') ?? 'uz',
          maintenance_message: String(query.data.maintenance_message ?? ''),
        }
      : undefined,
  })
  const save = useMutation({
    mutationFn: (values: z.infer<typeof generalSchema>) =>
      platformApi.saveSettings('general', { ...values, support_email: values.support_email || null, maintenance_message: values.maintenance_message || null }),
    onSuccess: () => toast.success('Sozlamalar saqlandi'),
    onError: (error) => applyServerErrors(form, error),
  })

  if (query.isLoading) return <LoadingBlock />
  if (query.error) return <ErrorState error={query.error} onRetry={() => query.refetch()} />

  return (
    <div className="max-w-2xl">
      <PageHeader title="Platforma sozlamalari" />
      <Card>
        <CardContent className="p-5">
          <form className="grid gap-4" onSubmit={form.handleSubmit((values) => save.mutate(values))} noValidate>
            <Field label="Platforma nomi" htmlFor="platform_name" error={form.formState.errors.platform_name?.message}>
              <Input id="platform_name" {...form.register('platform_name')} />
            </Field>
            <Field label="Yordam email" htmlFor="support_email" error={form.formState.errors.support_email?.message}>
              <Input id="support_email" type="email" {...form.register('support_email')} />
            </Field>
            <Field label="Standart til" htmlFor="default_locale">
              <Select id="default_locale" {...form.register('default_locale')}>
                <option value="uz">O‘zbekcha</option>
                <option value="ru">Русский</option>
                <option value="en">English</option>
              </Select>
            </Field>
            <Field label="Texnik ishlar xabari" htmlFor="maintenance_message" error={form.formState.errors.maintenance_message?.message}>
              <Textarea id="maintenance_message" {...form.register('maintenance_message')} />
            </Field>
            <div>
              <Button type="submit" loading={save.isPending}>
                Saqlash
              </Button>
            </div>
          </form>
        </CardContent>
      </Card>
    </div>
  )
}

const securitySchema = z.object({
  password_min_length: z.int({ error: 'Son kiriting' }).check(z.gte(8), z.lte(64)),
  session_lifetime_minutes: z.int({ error: 'Son kiriting' }).check(z.gte(5), z.lte(1440)),
  max_login_attempts: z.int({ error: 'Son kiriting' }).check(z.gte(3), z.lte(20)),
  require_strong_passwords: z.boolean(),
})
type SecurityValues = z.infer<typeof securitySchema>

export function SecuritySettingsPage() {
  const query = useQuery({ queryKey: ['platform-settings', 'security'], queryFn: () => platformApi.settings<SecurityValues>('security') })
  const form = useForm<SecurityValues>({ resolver: zodResolver(securitySchema), values: query.data })
  const save = useMutation({
    mutationFn: (values: SecurityValues) => platformApi.saveSettings('security', values),
    onSuccess: () => toast.success('Xavfsizlik sozlamalari saqlandi'),
    onError: (error) => applyServerErrors(form, error),
  })

  if (query.isLoading) return <LoadingBlock />
  if (query.error) return <ErrorState error={query.error} onRetry={() => query.refetch()} />

  return (
    <div className="max-w-2xl">
      <PageHeader title="Xavfsizlik sozlamalari" description="Parol siyosati va sessiya chegaralari." />
      <Card>
        <CardContent className="p-5">
          <form className="grid gap-4 sm:grid-cols-2" onSubmit={form.handleSubmit((values) => save.mutate(values))} noValidate>
            <Field label="Parolning minimal uzunligi" htmlFor="password_min_length" error={form.formState.errors.password_min_length?.message}>
              <Input id="password_min_length" type="number" {...form.register('password_min_length', { valueAsNumber: true })} />
            </Field>
            <Field label="Sessiya muddati (daqiqa)" htmlFor="session_lifetime_minutes" error={form.formState.errors.session_lifetime_minutes?.message}>
              <Input id="session_lifetime_minutes" type="number" {...form.register('session_lifetime_minutes', { valueAsNumber: true })} />
            </Field>
            <Field label="Kirish urinishlari chegarasi" htmlFor="max_login_attempts" error={form.formState.errors.max_login_attempts?.message}>
              <Input id="max_login_attempts" type="number" {...form.register('max_login_attempts', { valueAsNumber: true })} />
            </Field>
            <label className="flex items-center gap-2 self-end pb-2 text-sm">
              <Checkbox {...form.register('require_strong_passwords')} /> Murakkab parol talab qilinsin
            </label>
            <div className="sm:col-span-2">
              <Button type="submit" loading={save.isPending}>
                Saqlash
              </Button>
            </div>
          </form>
        </CardContent>
      </Card>
    </div>
  )
}
