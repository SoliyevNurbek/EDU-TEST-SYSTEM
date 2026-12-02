import { type ClassValue, clsx } from 'clsx'
import { twMerge } from 'tailwind-merge'

export function cn(...inputs: ClassValue[]): string {
  return twMerge(clsx(inputs))
}

const number = new Intl.NumberFormat('uz-UZ')

// Browsers ship incomplete Uzbek date data (e.g. "2026 M12 1"), so dates are formatted by hand.
const months = ['yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr']

/** "1-dekabr, 2026" in the browser's time zone. */
export function formatDate(value?: string | null): string {
  if (!value) return '—'
  const date = new Date(value)
  return `${date.getDate()}-${months[date.getMonth()]}, ${date.getFullYear()}`
}

/** "1-dekabr, 2026, 14:05" in the browser's time zone. */
export function formatDateTime(value?: string | null): string {
  if (!value) return '—'
  const date = new Date(value)
  return `${formatDate(value)}, ${String(date.getHours()).padStart(2, '0')}:${String(date.getMinutes()).padStart(2, '0')}`
}

/** "1-dek" for compact chart labels. */
export function formatDayShort(value: string): string {
  const date = new Date(value)
  return `${date.getDate()}-${months[date.getMonth()].slice(0, 3)}`
}

export function formatNumber(value?: number | null): string {
  return value === null || value === undefined ? '—' : number.format(value)
}

export function formatPercent(value?: number | null): string {
  return value === null || value === undefined ? '—' : `${Math.round(value * 10) / 10}%`
}

export function formatDuration(totalSeconds: number): string {
  const seconds = Math.max(0, Math.floor(totalSeconds))
  const h = Math.floor(seconds / 3600)
  const m = Math.floor((seconds % 3600) / 60)
  const s = seconds % 60
  const pad = (n: number) => String(n).padStart(2, '0')

  return h > 0 ? `${h}:${pad(m)}:${pad(s)}` : `${pad(m)}:${pad(s)}`
}

/** Converts an ISO string to the value format of <input type="datetime-local">. */
export function toLocalInput(value?: string | null): string {
  if (!value) return ''
  const date = new Date(value)
  const offset = date.getTimezoneOffset() * 60000

  return new Date(date.getTime() - offset).toISOString().slice(0, 16)
}

/** Converts <input type="datetime-local"> back to ISO, or null when empty. */
export function fromLocalInput(value?: string | null): string | null {
  return value ? new Date(value).toISOString() : null
}

export function initials(name?: string | null): string {
  return (name ?? '?')
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('')
}
