import { toQuery } from '@/services/api/client'
import { formatDuration, formatPercent, fromLocalInput, initials, toLocalInput } from './utils'

describe('formatting helpers', () => {
  it('formats countdowns', () => {
    expect(formatDuration(0)).toBe('00:00')
    expect(formatDuration(65)).toBe('01:05')
    expect(formatDuration(3725)).toBe('1:02:05')
    expect(formatDuration(-5)).toBe('00:00')
  })

  it('formats percentages and initials', () => {
    expect(formatPercent(66.666)).toBe('66.7%')
    expect(formatPercent(null)).toBe('—')
    expect(initials('Ali Valiyev Karimovich')).toBe('AV')
  })

  it('round-trips datetime-local values', () => {
    const iso = '2026-12-01T09:30:00.000Z'
    expect(fromLocalInput(toLocalInput(iso))).toBe(iso)
    expect(fromLocalInput('')).toBeNull()
  })
})

describe('toQuery (list contract)', () => {
  it('maps filters to filter[key] and drops empty values', () => {
    expect(toQuery({ search: 'ali', page: 2, sort: '-name', filter: { group_id: 3, status: '' }, all: true })).toEqual({
      search: 'ali',
      page: 2,
      sort: '-name',
      all: 1,
      'filter[group_id]': 3,
    })
  })
})
