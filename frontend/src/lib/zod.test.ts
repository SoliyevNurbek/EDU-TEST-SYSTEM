import { z } from '@/lib/zod'

describe('zod/mini setup', () => {
  it('trims before validating an email and keeps custom messages', () => {
    const email = z.pipe(z.string().check(z.trim()), z.email('Noto‘g‘ri email'))

    expect(email.parse('  a@b.uz ')).toBe('a@b.uz')
    expect(email.safeParse('not-an-email').error?.issues[0].message).toBe('Noto‘g‘ri email')
  })

  it('uses the schema error for every number issue, as classic zod did', () => {
    const points = z.int({ error: 'Son kiriting' }).check(z.gte(1), z.lte(100))

    expect([Number.NaN, 2.5, 101].map((value) => points.safeParse(value).error?.issues[0].message)).toEqual(['Son kiriting', 'Son kiriting', 'Son kiriting'])
    expect(points.parse(100)).toBe(100)
  })

  it('falls back to Uzbek default messages instead of English', () => {
    const message = z.string().check(z.maxLength(3)).safeParse('abcd').error?.issues[0].message ?? ''

    expect(message).not.toMatch(/Too big|Invalid input/)
    expect(message).toContain('3')
  })

  it('runs object-level refinements after field checks', () => {
    const range = z
      .object({ starts_at: z.string().check(z.minLength(1)), ends_at: z.string().check(z.minLength(1)) })
      .check(z.refine((value) => value.ends_at > value.starts_at, { message: 'Tugash keyin bo‘lsin', path: ['ends_at'] }))

    const issue = range.safeParse({ starts_at: '2026-09-01', ends_at: '2026-01-01' }).error?.issues[0]
    expect(issue).toMatchObject({ message: 'Tugash keyin bo‘lsin', path: ['ends_at'] })
  })
})
