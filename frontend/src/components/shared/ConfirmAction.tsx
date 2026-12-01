import { useState } from 'react'
import type * as React from 'react'
import { toast } from 'sonner'
import { errorMessage } from '@/components/forms/serverErrors'
import { Button, type ButtonProps } from '@/components/ui/button'
import { Dialog, DialogContent, DialogTrigger } from '@/components/ui/dialog'

/**
 * A button that asks for confirmation, runs an async action and reports the outcome.
 */
export function ConfirmAction({
  title,
  description,
  confirmLabel = 'Tasdiqlash',
  onConfirm,
  successMessage,
  children,
  variant = 'destructive',
  triggerVariant = 'ghost',
  size = 'sm',
}: {
  title: string
  description?: string
  confirmLabel?: string
  onConfirm: () => Promise<unknown>
  successMessage?: string | ((result: unknown) => string | undefined)
  children: React.ReactNode
  variant?: ButtonProps['variant']
  triggerVariant?: ButtonProps['variant']
  size?: ButtonProps['size']
}) {
  const [open, setOpen] = useState(false)
  const [busy, setBusy] = useState(false)

  const run = async () => {
    setBusy(true)
    try {
      const result = await onConfirm()
      const message = typeof successMessage === 'function' ? successMessage(result) : successMessage
      if (message) toast.success(message)
      setOpen(false)
    } catch (error) {
      toast.error(errorMessage(error))
    } finally {
      setBusy(false)
    }
  }

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger asChild>
        <Button variant={triggerVariant} size={size}>
          {children}
        </Button>
      </DialogTrigger>
      <DialogContent title={title} description={description}>
        <div className="flex justify-end gap-2">
          <Button variant="outline" onClick={() => setOpen(false)}>
            Bekor qilish
          </Button>
          <Button variant={variant} loading={busy} onClick={run}>
            {confirmLabel}
          </Button>
        </div>
      </DialogContent>
    </Dialog>
  )
}
