import { useQuery } from '@tanstack/react-query'
import { Activity, Building2, ClipboardCheck, CreditCard, GraduationCap, UserCog } from 'lucide-react'
import { Link } from 'react-router-dom'
import { DailyTrendChart } from '@/components/charts/Charts'
import { AnnouncementButton } from '@/components/shared/Notifications'
import { ErrorState, PageHeader, StatCard } from '@/components/shared/states'
import { StatusBadge } from '@/components/ui/badge'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Skeleton } from '@/components/ui/misc'
import { platformApi } from '@/features/institutions/api'
import { formatDate, formatNumber } from '@/lib/utils'

export default function SuperadminDashboardPage() {
  const dashboard = useQuery({ queryKey: ['superadmin', 'dashboard'], queryFn: platformApi.dashboard })
  const analytics = useQuery({ queryKey: ['superadmin', 'analytics', 30], queryFn: () => platformApi.analytics(30) })
  const data = dashboard.data

  if (dashboard.error) return <ErrorState error={dashboard.error} onRetry={() => dashboard.refetch()} />

  return (
    <div className="space-y-6">
      <PageHeader title="Platforma boshqaruvi" description="Barcha tashkilotlar bo‘yicha real vaqtdagi ko‘rsatkichlar." actions={<AnnouncementButton area="superadmin" />} />
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-6">
        <StatCard label="Tashkilotlar" value={formatNumber(data?.institutions.total)} hint={`${formatNumber(data?.institutions.active)} faol`} icon={Building2} loading={dashboard.isLoading} />
        <StatCard label="Talabalar" value={formatNumber(data?.users.student)} icon={GraduationCap} loading={dashboard.isLoading} />
        <StatCard label="O‘qituvchilar" value={formatNumber(data?.users.teacher)} icon={UserCog} loading={dashboard.isLoading} />
        <StatCard label="Faol obunalar" value={formatNumber(data?.subscriptions.active)} hint={`${formatNumber(data?.subscriptions.expiring_30_days)} tasi 30 kunda tugaydi`} icon={CreditCard} loading={dashboard.isLoading} />
        <StatCard label="Testlar" value={formatNumber(data?.tests)} icon={ClipboardCheck} loading={dashboard.isLoading} />
        <StatCard label="Hozir test topshirmoqda" value={formatNumber(data?.active_attempts)} hint={`Bugun ${formatNumber(data?.attempts_today)} ta urinish`} icon={Activity} loading={dashboard.isLoading} />
      </div>
      <div className="grid gap-4 lg:grid-cols-3">
        <Card className="lg:col-span-2">
          <CardHeader>
            <CardTitle>So‘nggi 30 kun natijalari</CardTitle>
          </CardHeader>
          <CardContent>{analytics.isLoading ? <Skeleton className="h-60" /> : <DailyTrendChart data={analytics.data?.daily ?? []} />}</CardContent>
        </Card>
        <Card>
          <CardHeader>
            <CardTitle>Yangi tashkilotlar</CardTitle>
          </CardHeader>
          <CardContent className="space-y-3">
            {dashboard.isLoading && <Skeleton className="h-40" />}
            {data?.recent_institutions.length === 0 && <p className="text-sm text-muted-foreground">Hali tashkilot qo‘shilmagan.</p>}
            {data?.recent_institutions.map((institution) => (
              <Link key={institution.id} to={`/superadmin/institutions/${institution.id}`} className="flex items-center justify-between gap-2 rounded-lg p-2 hover:bg-accent">
                <div className="min-w-0">
                  <p className="truncate text-sm font-medium">{institution.name}</p>
                  <p className="text-xs text-muted-foreground">
                    {institution.code} · {formatDate(institution.created_at)}
                  </p>
                </div>
                <StatusBadge status={institution.status} />
              </Link>
            ))}
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
