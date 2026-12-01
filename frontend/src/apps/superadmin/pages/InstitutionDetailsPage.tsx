import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowLeft, BadgeCheck, Globe, Star, Trash2 } from 'lucide-react'
import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { toast } from 'sonner'
import { errorMessage } from '@/components/forms/serverErrors'
import { ConfirmAction } from '@/components/shared/ConfirmAction'
import { ErrorState, LoadingBlock, PageHeader, StatCard } from '@/components/shared/states'
import { UsageCard } from '@/components/shared/UsageCard'
import { Badge, StatusBadge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox, Input, Select } from '@/components/ui/input'
import { institutionsApi, plansApi, subscriptionsApi } from '@/features/institutions/api'
import { formatDate, formatNumber } from '@/lib/utils'

export default function InstitutionDetailsPage() {
  const id = Number(useParams().id)
  const queryClient = useQueryClient()
  const detail = useQuery({ queryKey: ['institutions', id], queryFn: () => institutionsApi.detail(id) })
  const institution = { ...detail, data: detail.data?.data }
  const plans = useQuery({ queryKey: ['plans', 'active'], queryFn: () => plansApi.list({ filter: { is_active: 1 }, per_page: 100 }) })
  const [domain, setDomain] = useState('')
  const [primary, setPrimary] = useState(false)
  const [planId, setPlanId] = useState('')
  const [startsAt, setStartsAt] = useState(() => new Date().toISOString().slice(0, 10))
  const [endsAt, setEndsAt] = useState('')

  const refresh = () => queryClient.invalidateQueries({ queryKey: ['institutions'] })

  const addDomain = useMutation({
    mutationFn: () => institutionsApi.domains.add(id, { domain: domain.trim(), is_primary: primary }),
    onSuccess: () => {
      toast.success('Domen qo‘shildi')
      setDomain('')
      setPrimary(false)
      void refresh()
    },
    onError: (error) => toast.error(errorMessage(error)),
  })

  const updateDomain = useMutation({
    mutationFn: (input: { domainId: number; is_primary?: boolean; verified?: boolean }) => institutionsApi.domains.update(id, input.domainId, input),
    onSuccess: () => void refresh(),
    onError: (error) => toast.error(errorMessage(error)),
  })

  const subscribe = useMutation({
    mutationFn: () => subscriptionsApi.create({ institution_id: id, subscription_plan_id: Number(planId), starts_at: startsAt, ends_at: endsAt || null }),
    onSuccess: () => {
      toast.success('Obuna faollashtirildi')
      setPlanId('')
      void refresh()
      void queryClient.invalidateQueries({ queryKey: ['subscriptions'] })
    },
    onError: (error) => toast.error(errorMessage(error)),
  })

  if (detail.isLoading) return <LoadingBlock rows={8} />
  if (detail.error || !institution.data) return <ErrorState error={detail.error} onRetry={() => detail.refetch()} />

  const data = institution.data
  const subscription = data.active_subscription

  return (
    <div className="space-y-6">
      <Button asChild variant="ghost" size="sm" className="-ml-2">
        <Link to="/superadmin/institutions">
          <ArrowLeft /> Tashkilotlar
        </Link>
      </Button>
      <PageHeader title={data.name} description={`${data.code} · ${data.email ?? 'email ko‘rsatilmagan'} · ${data.timezone}`} actions={<StatusBadge status={data.status} />} />

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="Foydalanuvchilar" value={formatNumber(data.users_count)} />
        <StatCard label="Tarif" value={subscription?.plan?.name ?? '—'} />
        <StatCard label="Obuna boshlangan" value={formatDate(subscription?.starts_at)} />
        <StatCard label="Obuna tugaydi" value={subscription ? (subscription.ends_at ? formatDate(subscription.ends_at) : 'Muddatsiz') : '—'} />
      </div>

      {detail.data?.usage && <UsageCard usage={detail.data.usage} />}

      <div className="grid gap-4 lg:grid-cols-2">
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center gap-2">
              <Globe className="size-4" /> Domenlar
            </CardTitle>
          </CardHeader>
          <CardContent className="space-y-4">
            <form
              className="flex flex-col gap-2 sm:flex-row sm:items-center"
              onSubmit={(event) => {
                event.preventDefault()
                if (domain.trim()) addDomain.mutate()
              }}
            >
              <Input value={domain} onChange={(event) => setDomain(event.target.value)} placeholder="maktab.edutest.uz" aria-label="Domen" />
              <label className="flex shrink-0 items-center gap-2 text-sm">
                <Checkbox checked={primary} onChange={(event) => setPrimary(event.target.checked)} /> Asosiy
              </label>
              <Button type="submit" loading={addDomain.isPending} disabled={!domain.trim()}>
                Qo‘shish
              </Button>
            </form>
            <ul className="divide-y rounded-lg border">
              {(data.domains ?? []).length === 0 && <li className="p-3 text-sm text-muted-foreground">Domen biriktirilmagan.</li>}
              {data.domains?.map((item) => (
                <li key={item.id} className="flex flex-wrap items-center justify-between gap-2 p-3">
                  <div className="flex items-center gap-2">
                    <span className="font-mono text-sm">{item.domain}</span>
                    {item.is_primary && <Badge>Asosiy</Badge>}
                    {item.verified_at ? <Badge variant="success">Tasdiqlangan</Badge> : <Badge variant="outline">Tasdiqlanmagan</Badge>}
                  </div>
                  <div className="flex gap-1">
                    {!item.is_primary && (
                      <Button variant="ghost" size="sm" onClick={() => updateDomain.mutate({ domainId: item.id, is_primary: true })} aria-label="Asosiy qilish">
                        <Star />
                      </Button>
                    )}
                    <Button variant="ghost" size="sm" onClick={() => updateDomain.mutate({ domainId: item.id, verified: !item.verified_at })} aria-label="Tasdiqlash holatini almashtirish">
                      <BadgeCheck />
                    </Button>
                    <ConfirmAction title="Domenni o‘chirish" description={item.domain} confirmLabel="O‘chirish" successMessage="Domen o‘chirildi" onConfirm={async () => {
                      await institutionsApi.domains.remove(id, item.id)
                      await refresh()
                    }}>
                      <Trash2 className="text-destructive" />
                    </ConfirmAction>
                  </div>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>Obunani boshqarish</CardTitle>
          </CardHeader>
          <CardContent>
            <form
              className="grid gap-3 sm:grid-cols-2"
              onSubmit={(event) => {
                event.preventDefault()
                subscribe.mutate()
              }}
            >
              <Select value={planId} onChange={(event) => setPlanId(event.target.value)} aria-label="Tarif" className="sm:col-span-2" required>
                <option value="">Tarifni tanlang</option>
                {plans.data?.data.map((plan) => (
                  <option key={plan.id} value={plan.id}>
                    {plan.name} — {formatNumber(plan.price)} {plan.currency}/{plan.billing_period === 'monthly' ? 'oy' : 'yil'}
                  </option>
                ))}
              </Select>
              <label className="space-y-1 text-sm">
                <span>Boshlanish</span>
                <Input type="date" value={startsAt} onChange={(event) => setStartsAt(event.target.value)} required />
              </label>
              <label className="space-y-1 text-sm">
                <span>Tugash (ixtiyoriy)</span>
                <Input type="date" value={endsAt} onChange={(event) => setEndsAt(event.target.value)} />
              </label>
              <p className="text-xs text-muted-foreground sm:col-span-2">Yangi obuna oldingi faol obunani bekor qiladi.</p>
              <Button type="submit" className="sm:col-span-2" loading={subscribe.isPending} disabled={!planId}>
                Obunani faollashtirish
              </Button>
            </form>
          </CardContent>
        </Card>
      </div>
    </div>
  )
}
