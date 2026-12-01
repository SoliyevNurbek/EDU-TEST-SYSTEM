import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation } from '@tanstack/react-query'
import { Clock, GraduationCap, KeyRound, LockKeyhole, SearchX, ShieldAlert } from 'lucide-react'
import { useState } from 'react'
import type * as React from 'react'
import { useForm } from 'react-hook-form'
import { Link, Outlet, useNavigate, useSearchParams } from 'react-router-dom'
import { toast } from 'sonner'
import { z } from '@/lib/zod'
import { useAuth } from '@/app/providers/AuthProvider'
import { Field } from '@/components/forms/Field'
import { applyServerErrors } from '@/components/forms/serverErrors'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox, Input } from '@/components/ui/input'
import { authApi, loginSchema, type LoginInput, passwordSchema, roleHome } from '@/features/auth/api'
import { env } from '@/lib/env'

export function AuthLayout() {
  return (
    <div className="flex min-h-dvh flex-col items-center justify-center bg-[radial-gradient(ellipse_at_top,var(--accent),transparent_60%)] p-4">
      <Link to="/" className="mb-6 flex items-center gap-2.5">
        <span className="flex size-10 items-center justify-center rounded-xl bg-primary text-primary-foreground">
          <GraduationCap className="size-5" />
        </span>
        <span className="text-lg font-semibold">{env.appName}</span>
      </Link>
      <div className="w-full max-w-md">
        <Outlet />
      </div>
    </div>
  )
}

/** Only same-origin relative paths are accepted as a post-login redirect. */
function safeRedirect(value: string | null): string | null {
  return value && value.startsWith('/') && !value.startsWith('//') ? value : null
}

export function LoginPage() {
  const { login } = useAuth()
  const navigate = useNavigate()
  const [searchParams] = useSearchParams()
  const form = useForm<LoginInput>({ resolver: zodResolver(loginSchema), defaultValues: { login: '', password: '', remember: false } })

  const submit = useMutation({
    mutationFn: login,
    onSuccess: (user) => {
      const redirect = safeRedirect(searchParams.get('redirect'))
      const home = user.role ? roleHome[user.role] : '/auth/unauthorized'
      navigate(redirect && user.role && redirect.startsWith(home) ? redirect : home, { replace: true })
    },
    onError: (error) => applyServerErrors(form, error),
  })

  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-xl">Tizimga kirish</CardTitle>
        <CardDescription>Email yoki student raqamingiz va parolingizni kiriting.</CardDescription>
      </CardHeader>
      <CardContent>
        <form className="space-y-4" onSubmit={form.handleSubmit((values) => submit.mutate(values))} noValidate>
          <Field label="Email yoki student raqami" htmlFor="login" error={form.formState.errors.login?.message}>
            <Input id="login" autoComplete="username" autoFocus aria-invalid={Boolean(form.formState.errors.login)} {...form.register('login')} />
          </Field>
          <Field label="Parol" htmlFor="password" error={form.formState.errors.password?.message}>
            <Input id="password" type="password" autoComplete="current-password" aria-invalid={Boolean(form.formState.errors.password)} {...form.register('password')} />
          </Field>
          <div className="flex items-center justify-between text-sm">
            <label className="flex items-center gap-2">
              <Checkbox {...form.register('remember')} /> Eslab qolish
            </label>
            <Link to="/auth/forgot-password" className="text-primary hover:underline">
              Parolni unutdingizmi?
            </Link>
          </div>
          <Button type="submit" className="w-full" size="lg" loading={submit.isPending}>
            Kirish
          </Button>
        </form>
      </CardContent>
    </Card>
  )
}

export function ForgotPasswordPage() {
  const [sent, setSent] = useState<string | null>(null)
  const form = useForm<{ email: string }>({ resolver: zodResolver(z.object({ email: z.email('To‘g‘ri email kiriting') })), defaultValues: { email: '' } })
  const submit = useMutation({ mutationFn: (values: { email: string }) => authApi.forgotPassword(values.email), onSuccess: setSent, onError: (error) => applyServerErrors(form, error) })

  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-xl">Parolni tiklash</CardTitle>
        <CardDescription>Hisobingizga bog‘langan emailni kiriting — tiklash havolasini yuboramiz.</CardDescription>
      </CardHeader>
      <CardContent>
        {sent ? (
          <div className="space-y-4">
            <p className="rounded-lg bg-success/10 p-3 text-sm">Agar bunday hisob mavjud bo‘lsa, tiklash havolasi emailingizga yuborildi.</p>
            <Button asChild variant="outline" className="w-full">
              <Link to="/auth/login">Kirish sahifasiga qaytish</Link>
            </Button>
          </div>
        ) : (
          <form className="space-y-4" onSubmit={form.handleSubmit((values) => submit.mutate(values))} noValidate>
            <Field label="Email" htmlFor="email" error={form.formState.errors.email?.message}>
              <Input id="email" type="email" autoComplete="email" {...form.register('email')} />
            </Field>
            <Button type="submit" className="w-full" loading={submit.isPending}>
              Havola yuborish
            </Button>
            <Link to="/auth/login" className="block text-center text-sm text-primary hover:underline">
              Orqaga
            </Link>
          </form>
        )}
      </CardContent>
    </Card>
  )
}

export function ResetPasswordPage() {
  const [searchParams] = useSearchParams()
  const navigate = useNavigate()
  const token = searchParams.get('token') ?? ''
  const email = searchParams.get('email') ?? ''
  const form = useForm<z.infer<typeof passwordSchema>>({ resolver: zodResolver(passwordSchema), defaultValues: { password: '', password_confirmation: '' } })
  const submit = useMutation({
    mutationFn: (values: z.infer<typeof passwordSchema>) => authApi.resetPassword({ token, email, ...values }),
    onSuccess: () => {
      toast.success('Parol yangilandi. Endi tizimga kiring.')
      navigate('/auth/login', { replace: true })
    },
    onError: (error) => applyServerErrors(form, error),
  })

  if (!token || !email) {
    return <StatusCard icon={KeyRound} title="Havola yaroqsiz" description="Parolni tiklash havolasi to‘liq emas yoki eskirgan." />
  }

  return (
    <Card>
      <CardHeader>
        <CardTitle className="text-xl">Yangi parol</CardTitle>
        <CardDescription>{email} uchun yangi parol o‘rnating.</CardDescription>
      </CardHeader>
      <CardContent>
        <form className="space-y-4" onSubmit={form.handleSubmit((values) => submit.mutate(values))} noValidate>
          <Field label="Yangi parol" htmlFor="password" error={form.formState.errors.password?.message}>
            <Input id="password" type="password" autoComplete="new-password" {...form.register('password')} />
          </Field>
          <Field label="Parolni takrorlang" htmlFor="password_confirmation" error={form.formState.errors.password_confirmation?.message}>
            <Input id="password_confirmation" type="password" autoComplete="new-password" {...form.register('password_confirmation')} />
          </Field>
          <Button type="submit" className="w-full" loading={submit.isPending}>
            Saqlash
          </Button>
        </form>
      </CardContent>
    </Card>
  )
}

function StatusCard({ icon: Icon, title, description, action }: { icon: React.ComponentType<{ className?: string }>; title: string; description: string; action?: React.ReactNode }) {
  return (
    <Card>
      <CardContent className="flex flex-col items-center gap-4 p-8 text-center">
        <span className="rounded-full bg-primary/10 p-3 text-primary">
          <Icon className="size-6" />
        </span>
        <div className="space-y-1">
          <h1 className="text-lg font-semibold">{title}</h1>
          <p className="text-sm text-muted-foreground">{description}</p>
        </div>
        {action ?? (
          <Button asChild>
            <Link to="/auth/login">Kirish sahifasiga</Link>
          </Button>
        )}
      </CardContent>
    </Card>
  )
}

export function SessionExpiredPage() {
  return <StatusCard icon={Clock} title="Sessiya tugadi" description="Xavfsizlik uchun tizimdan chiqarildingiz. Davom etish uchun qayta kiring." />
}

export function UnauthorizedPage() {
  const { user } = useAuth()

  return (
    <StatusCard
      icon={ShieldAlert}
      title="Ruxsat yo‘q"
      description="Bu bo‘limga kirish huquqingiz yo‘q."
      action={
        <Button asChild>
          <Link to={user?.role ? roleHome[user.role] : '/auth/login'}>{user ? 'Mening panelim' : 'Kirish'}</Link>
        </Button>
      }
    />
  )
}

export function NotFoundPage() {
  return (
    <div className="flex min-h-dvh items-center justify-center p-4">
      <div className="w-full max-w-md">
        <StatusCard
          icon={SearchX}
          title="Sahifa topilmadi"
          description="Siz qidirgan sahifa mavjud emas yoki ko‘chirilgan."
          action={
            <Button asChild>
              <Link to="/">Bosh sahifa</Link>
            </Button>
          }
        />
      </div>
    </div>
  )
}

export function ProfilePage() {
  const { user, refresh } = useAuth()
  const profile = useForm<{ name: string; phone: string }>({
    resolver: zodResolver(z.object({ name: z.string().check(z.trim(), z.minLength(2, 'Ismni kiriting')), phone: z.string().check(z.maxLength(32)) })),
    values: { name: user?.name ?? '', phone: user?.phone ?? '' },
  })
  const password = useForm<{ current_password: string; password: string; password_confirmation: string }>({
    resolver: zodResolver(
      z.object({ current_password: z.string().check(z.minLength(1, 'Joriy parolni kiriting')), password: z.string().check(z.minLength(8, 'Kamida 8 ta belgi')), password_confirmation: z.string() }).check(z.refine((value) => value.password === value.password_confirmation, { message: 'Parollar mos emas', path: ['password_confirmation'] })),
    ),
    defaultValues: { current_password: '', password: '', password_confirmation: '' },
  })

  const saveProfile = useMutation({
    mutationFn: authApi.updateProfile,
    onSuccess: async () => {
      toast.success('Profil saqlandi')
      await refresh()
    },
    onError: (error) => applyServerErrors(profile, error),
  })
  const savePassword = useMutation({
    mutationFn: authApi.updatePassword,
    onSuccess: () => {
      toast.success('Parol o‘zgartirildi')
      password.reset()
    },
    onError: (error) => applyServerErrors(password, error),
  })

  return (
    <div className="mx-auto max-w-2xl space-y-6">
      <h1 className="text-xl font-semibold sm:text-2xl">Profil</h1>
      <Card>
        <CardHeader>
          <CardTitle>Shaxsiy ma’lumotlar</CardTitle>
          <CardDescription>
            {user?.email}
            {user?.student_number ? ` · ${user.student_number}` : ''}
            {user?.institution ? ` · ${user.institution.name}` : ''}
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form className="grid gap-4 sm:grid-cols-2" onSubmit={profile.handleSubmit((values) => saveProfile.mutate(values))} noValidate>
            <Field label="F.I.Sh." htmlFor="name" error={profile.formState.errors.name?.message}>
              <Input id="name" {...profile.register('name')} />
            </Field>
            <Field label="Telefon" htmlFor="phone" error={profile.formState.errors.phone?.message}>
              <Input id="phone" type="tel" {...profile.register('phone')} />
            </Field>
            <div className="sm:col-span-2">
              <Button type="submit" loading={saveProfile.isPending}>
                Saqlash
              </Button>
            </div>
          </form>
        </CardContent>
      </Card>
      <Card>
        <CardHeader>
          <CardTitle className="flex items-center gap-2">
            <LockKeyhole className="size-4" /> Parolni o‘zgartirish
          </CardTitle>
        </CardHeader>
        <CardContent>
          <form className="grid gap-4" onSubmit={password.handleSubmit((values) => savePassword.mutate(values))} noValidate>
            <Field label="Joriy parol" htmlFor="current_password" error={password.formState.errors.current_password?.message}>
              <Input id="current_password" type="password" autoComplete="current-password" {...password.register('current_password')} />
            </Field>
            <div className="grid gap-4 sm:grid-cols-2">
              <Field label="Yangi parol" htmlFor="new_password" error={password.formState.errors.password?.message}>
                <Input id="new_password" type="password" autoComplete="new-password" {...password.register('password')} />
              </Field>
              <Field label="Takrorlang" htmlFor="password_confirmation" error={password.formState.errors.password_confirmation?.message}>
                <Input id="password_confirmation" type="password" autoComplete="new-password" {...password.register('password_confirmation')} />
              </Field>
            </div>
            <div>
              <Button type="submit" loading={savePassword.isPending}>
                Parolni yangilash
              </Button>
            </div>
          </form>
        </CardContent>
      </Card>
    </div>
  )
}
