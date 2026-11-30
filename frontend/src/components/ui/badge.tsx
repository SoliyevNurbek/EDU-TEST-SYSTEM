import { cva, type VariantProps } from 'class-variance-authority'
import type * as React from 'react'
import { cn } from '@/lib/utils'

const badgeVariants = cva('inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap', {
  variants: {
    variant: {
      default: 'bg-primary/10 text-primary',
      secondary: 'bg-secondary text-secondary-foreground',
      success: 'bg-success/15 text-success',
      warning: 'bg-warning/20 text-[color-mix(in_oklch,var(--warning)_60%,black)] dark:text-warning',
      destructive: 'bg-destructive/12 text-destructive',
      outline: 'border text-muted-foreground',
    },
  },
  defaultVariants: { variant: 'default' },
})

export interface BadgeProps extends React.HTMLAttributes<HTMLSpanElement>, VariantProps<typeof badgeVariants> {}

export function Badge({ className, variant, ...props }: BadgeProps) {
  return <span className={cn(badgeVariants({ variant }), className)} {...props} />
}

const statusVariant: Record<string, BadgeProps['variant']> = {
  active: 'success',
  published: 'success',
  submitted: 'success',
  passed: 'success',
  in_progress: 'default',
  draft: 'secondary',
  closed: 'outline',
  archived: 'outline',
  cancelled: 'outline',
  expired: 'warning',
  suspended: 'destructive',
  disabled: 'destructive',
  failed: 'destructive',
}

const statusLabel: Record<string, string> = {
  active: 'Faol',
  published: 'E’lon qilingan',
  submitted: 'Topshirilgan',
  in_progress: 'Jarayonda',
  draft: 'Qoralama',
  closed: 'Yopilgan',
  archived: 'Arxiv',
  cancelled: 'Bekor qilingan',
  expired: 'Vaqti tugagan',
  suspended: 'To‘xtatilgan',
  disabled: 'O‘chirilgan',
  passed: 'O‘tdi',
  failed: 'O‘tmadi',
}

export function StatusBadge({ status }: { status: string }) {
  return <Badge variant={statusVariant[status] ?? 'secondary'}>{statusLabel[status] ?? status}</Badge>
}
