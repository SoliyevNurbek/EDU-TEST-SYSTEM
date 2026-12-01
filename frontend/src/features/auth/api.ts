import { z } from '@/lib/zod'
import { api, ensureCsrfCookie } from '@/services/api/client'
import type { DataEnvelope, Role, User } from '@/types/api'

export const loginSchema = z.object({
  login: z.string().check(z.trim(), z.minLength(1, 'Email yoki student raqamini kiriting')),
  password: z.string().check(z.minLength(1, 'Parolni kiriting')),
  remember: z.optional(z.boolean()),
})
export type LoginInput = z.infer<typeof loginSchema>

export const passwordSchema = z.object({
    password: z.string().check(z.minLength(8, 'Kamida 8 ta belgi')),
    password_confirmation: z.string(),
  }).check(z.refine((value) => value.password === value.password_confirmation, { message: 'Parollar mos emas', path: ['password_confirmation'] }))

export const authApi = {
  async login(input: LoginInput): Promise<User> {
    await ensureCsrfCookie(true)

    return (await api.post<DataEnvelope<User>>('/auth/login', input)).data.data
  },
  async me(): Promise<User> {
    return (await api.get<DataEnvelope<User>>('/auth/me')).data.data
  },
  async logout(): Promise<void> {
    await api.post('/auth/logout')
  },
  async forgotPassword(email: string): Promise<string> {
    return (await api.post<{ message: string }>('/auth/forgot-password', { email })).data.message
  },
  async resetPassword(input: { token: string; email: string; password: string; password_confirmation: string }): Promise<string> {
    return (await api.post<{ message: string }>('/auth/reset-password', input)).data.message
  },
  async updateProfile(input: { name: string; phone?: string | null }): Promise<User> {
    return (await api.put<DataEnvelope<User>>('/auth/profile', input)).data.data
  },
  async updatePassword(input: { current_password: string; password: string; password_confirmation: string }): Promise<void> {
    await api.put('/auth/password', input)
  },
}

export const roleHome: Record<Role, string> = {
  superadmin: '/superadmin',
  admin: '/admin',
  teacher: '/teacher',
  student: '/student',
}

export const roleLabel: Record<Role, string> = {
  superadmin: 'Superadmin',
  admin: 'Administrator',
  teacher: 'O‘qituvchi',
  student: 'Talaba',
}
