import type * as React from 'react'
import type { FieldValues, Path, UseFormReturn } from 'react-hook-form'
import { toast } from 'sonner'
import { Label } from '@/components/ui/input'
import { ApiError } from '@/services/api/client'

export function Field({
  label,
  htmlFor,
  error,
  hint,
  children,
  className,
}: {
  label: string
  htmlFor?: string
  error?: string
  hint?: string
  children: React.ReactNode
  className?: string
}) {
  return (
    <div className={className ?? 'space-y-1.5'}>
      <Label htmlFor={htmlFor}>{label}</Label>
      {children}
      {error ? (
        <p className="text-xs text-destructive" role="alert">
          {error}
        </p>
      ) : hint ? (
        <p className="text-xs text-muted-foreground">{hint}</p>
      ) : null}
    </div>
  )
}

/**
 * Maps a 422 response onto react-hook-form fields (dot keys like "admin.email"
 * are kept); anything else is shown as a toast.
 */
export function applyServerErrors<T extends FieldValues>(form: UseFormReturn<T>, error: unknown, aliases: Record<string, string> = {}): void {
  if (error instanceof ApiError && error.isValidation) {
    const known = Object.keys(form.getValues())
    let matched = false

    for (const [serverKey, messages] of Object.entries(error.errors)) {
      const key = aliases[serverKey] ?? serverKey
      const root = key.split('.')[0]
      if (known.includes(root)) {
        form.setError(key as Path<T>, { type: 'server', message: messages[0] })
        matched = true
      }
    }

    if (!matched) toast.error(error.firstError())

    return
  }

  toast.error(error instanceof Error ? error.message : 'Saqlab bo‘lmadi.')
}

export function errorMessage(error: unknown): string {
  if (error instanceof ApiError) return error.firstError()

  return error instanceof Error ? error.message : 'Xatolik yuz berdi.'
}
