import { useCallback, useEffect, useRef, useState } from 'react'
import { studentApi } from '@/features/attempts/api'
import { ApiError } from '@/services/api/client'
import type { Attempt } from '@/types/api'

export type SaveState = 'idle' | 'saving' | 'saved' | 'offline' | 'error'

interface PendingAnswer {
  optionIds: number[]
  key: string
}

const storageKey = (attemptId: number) => `edu-attempt-${attemptId}-pending`

function newKey(): string {
  return typeof crypto !== 'undefined' && 'randomUUID' in crypto ? crypto.randomUUID() : `${Date.now()}-${Math.random().toString(36).slice(2)}`
}

function readPending(attemptId: number): Record<string, PendingAnswer> {
  try {
    return JSON.parse(localStorage.getItem(storageKey(attemptId)) ?? '{}') as Record<string, PendingAnswer>
  } catch {
    return {}
  }
}

function writePending(attemptId: number, pending: Record<string, PendingAnswer>): void {
  try {
    if (Object.keys(pending).length === 0) localStorage.removeItem(storageKey(attemptId))
    else localStorage.setItem(storageKey(attemptId), JSON.stringify(pending))
  } catch {
    // Storage is a recovery aid only; in-memory pending answers still flush.
  }
}

/**
 * Client side of the test session. Answers are applied locally at once and
 * saved to the server one question at a time with an idempotency key; unsaved
 * answers survive reloads and lost connections and are flushed on reconnect.
 * The countdown is anchored to the server's remaining_seconds, never the device clock.
 */
export function useAttemptSession(attempt: Attempt | undefined, onExpire: () => void) {
  const attemptId = attempt?.id ?? 0
  const [answers, setAnswers] = useState<Record<string, number[]>>({})
  const [saveState, setSaveState] = useState<SaveState>('idle')
  const [remaining, setRemaining] = useState(0)
  const pending = useRef<Record<string, PendingAnswer>>({})
  const flushing = useRef(false)
  const anchor = useRef<{ seconds: number; at: number } | null>(null)
  const expired = useRef(false)

  useEffect(() => {
    if (!attempt) return
    pending.current = readPending(attempt.id)
    const restored = Object.fromEntries(Object.entries(pending.current).map(([questionId, value]) => [questionId, value.optionIds]))
    setAnswers({ ...(attempt.answers ?? {}), ...restored })
    anchor.current = { seconds: attempt.remaining_seconds, at: performance.now() }
    setRemaining(attempt.remaining_seconds)
    expired.current = false
  }, [attempt])

  const flush = useCallback(async () => {
    if (!attemptId || flushing.current) return
    flushing.current = true

    try {
      while (Object.keys(pending.current).length > 0) {
        const [questionId, item] = Object.entries(pending.current)[0]
        setSaveState('saving')

        try {
          const saved = await studentApi.saveAnswer(attemptId, Number(questionId), item.optionIds, item.key)
          anchor.current = { seconds: saved.remaining_seconds, at: performance.now() }
          if (pending.current[questionId]?.key === item.key) delete pending.current[questionId]
          writePending(attemptId, pending.current)
        } catch (error) {
          if (error instanceof ApiError && error.status === 0) {
            setSaveState('offline')

            return
          }
          if (error instanceof ApiError && error.status === 422) {
            // Attempt is closed (submitted or time is over); unsaved answers can no longer be stored.
            pending.current = {}
            writePending(attemptId, pending.current)
            setSaveState('error')
            onExpire()

            return
          }
          setSaveState('error')
          window.setTimeout(() => void flush(), 3000)

          return
        }
      }
      setSaveState('saved')
    } finally {
      flushing.current = false
    }
  }, [attemptId, onExpire])

  const choose = useCallback(
    (questionId: number, optionIds: number[]) => {
      setAnswers((current) => ({ ...current, [questionId]: optionIds }))
      pending.current[String(questionId)] = { optionIds, key: newKey() }
      writePending(attemptId, pending.current)
      void flush()
    },
    [attemptId, flush],
  )

  useEffect(() => {
    if (!attemptId) return
    void flush()
    const onOnline = () => void flush()
    window.addEventListener('online', onOnline)

    return () => window.removeEventListener('online', onOnline)
  }, [attemptId, flush])

  useEffect(() => {
    if (!attempt || attempt.status !== 'in_progress') return
    const tick = window.setInterval(() => {
      if (!anchor.current) return
      const left = Math.max(0, Math.round(anchor.current.seconds - (performance.now() - anchor.current.at) / 1000))
      setRemaining(left)
      if (left === 0 && !expired.current) {
        expired.current = true
        onExpire()
      }
    }, 500)

    return () => window.clearInterval(tick)
  }, [attempt, onExpire])

  return {
    answers,
    choose,
    saveState,
    remaining,
    hasPending: () => Object.keys(pending.current).length > 0,
    flush,
  }
}
