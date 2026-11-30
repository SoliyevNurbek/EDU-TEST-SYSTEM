import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Badge } from '@/components/ui/badge'
import { Progress } from '@/components/ui/misc'
import { formatDate } from '@/lib/utils'
import { type PlanUsage, planFeatureLabel } from '@/types/api'

const labels: Record<keyof PlanUsage['limits'], string> = {
  students: 'Talabalar',
  teachers: 'O‘qituvchilar',
  groups: 'Guruhlar',
  tests: 'Testlar',
  storage_mb: 'Xotira (MB)',
}

/** Subscription usage against plan limits (real numbers from the API). */
export function UsageCard({ usage }: { usage: PlanUsage }) {
  if (!usage.plan) {
    return (
      <Card className="border-destructive/40">
        <CardContent className="p-5 text-sm">
          <p className="font-medium text-destructive">Faol obuna yo‘q</p>
          <p className="text-muted-foreground">Yangi talaba, o‘qituvchi, guruh va test qo‘shib bo‘lmaydi. Platforma administratoriga murojaat qiling.</p>
        </CardContent>
      </Card>
    )
  }

  return (
    <Card>
      <CardHeader className="flex-row flex-wrap items-center justify-between gap-2">
        <CardTitle>Tarif: {usage.plan.name}</CardTitle>
        <span className="text-xs text-muted-foreground">{usage.ends_at ? `${formatDate(usage.ends_at)} gacha` : 'Muddatsiz'}</span>
      </CardHeader>
      <CardContent className="space-y-4">
        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
          {(Object.keys(labels) as Array<keyof PlanUsage['limits']>).map((key) => {
            const { used, limit } = usage.limits[key]
            const ratio = limit ? (used / limit) * 100 : 0

            return (
              <div key={key} className="space-y-1.5">
                <div className="flex justify-between text-xs">
                  <span className="text-muted-foreground">{labels[key]}</span>
                  <span className={ratio >= 100 ? 'font-medium text-destructive' : ''}>
                    {used} / {limit ?? '∞'}
                  </span>
                </div>
                <Progress value={limit ? ratio : 0} />
              </div>
            )
          })}
        </div>
        <div className="flex flex-wrap gap-1.5">
          {usage.features.length === 0 && <span className="text-xs text-muted-foreground">Qo‘shimcha imkoniyatlar yo‘q</span>}
          {usage.features.map((feature) => (
            <Badge key={feature} variant="secondary">
              {planFeatureLabel[feature]}
            </Badge>
          ))}
        </div>
      </CardContent>
    </Card>
  )
}
