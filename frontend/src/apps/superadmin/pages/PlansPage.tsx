import { z } from '@/lib/zod'
import { CrudPage } from '@/components/shared/CrudPage'
import { Badge } from '@/components/ui/badge'
import { plansApi } from '@/features/institutions/api'
import { formatNumber } from '@/lib/utils'
import { type Plan, planFeatureLabel } from '@/types/api'

const optionalInt = z.string().check(z.regex(/^\d*$/, 'Butun son kiriting'))

const schema = z.object({
  name: z.string().check(z.trim(), z.minLength(2, 'Nomini kiriting')),
  code: z.string().check(z.trim(), z.regex(/^[a-z0-9_-]{2,64}$/i, 'Lotin harflari, raqam, - va _')),
  price: z.string().check(z.regex(/^\d+(\.\d{1,2})?$/, 'Narxni kiriting')),
  currency: z.string().check(z.length(3, '3 harfli kod, masalan UZS')),
  billing_period: z.enum(['monthly', 'yearly']),
  max_students: optionalInt,
  max_teachers: optionalInt,
  max_groups: optionalInt,
  max_tests: optionalInt,
  storage_limit_mb: optionalInt,
  features: z.array(z.string()),
  is_active: z.boolean(),
})
type Values = z.infer<typeof schema>

const limit = (value: string) => (value === '' ? null : Number(value))

export default function PlansPage() {
  return (
    <CrudPage<Plan, Values>
      title="Tarif rejalari"
      description="Tashkilotlarga taklif qilinadigan obuna rejalari va cheklovlar."
      entityLabel="Tarif"
      queryKey="plans"
      resource={plansApi}
      defaultSort="price"
      deleteDescription="Obunalari bor tarifni o‘chirib bo‘lmaydi — uni nofaol qiling."
      columns={[
        { key: 'name', header: 'Nomi', sortKey: 'name', cell: (row) => <span className="font-medium">{row.name}</span> },
        { key: 'price', header: 'Narx', sortKey: 'price', cell: (row) => `${formatNumber(row.price)} ${row.currency} / ${row.billing_period === 'monthly' ? 'oy' : 'yil'}` },
        { key: 'limits', header: 'Cheklovlar', cell: (row) => `${row.max_students ?? '∞'} talaba · ${row.max_teachers ?? '∞'} o‘qituvchi · ${row.max_groups ?? '∞'} guruh · ${row.storage_limit_mb ?? '∞'} MB`, hideOnMobile: true },
        { key: 'features', header: 'Imkoniyatlar', cell: (row) => row.features.map((feature) => planFeatureLabel[feature]).join(', ') || '—', hideOnMobile: true },
        { key: 'subs', header: 'Obunalar', cell: (row) => row.subscriptions_count ?? 0 },
        { key: 'active', header: 'Holat', cell: (row) => (row.is_active ? <Badge variant="success">Faol</Badge> : <Badge variant="outline">Nofaol</Badge>) },
      ]}
      schema={schema}
      emptyValues={{ name: '', code: '', price: '0', currency: 'UZS', billing_period: 'monthly', max_students: '', max_teachers: '', max_groups: '', max_tests: '', storage_limit_mb: '', features: [], is_active: true }}
      toValues={(row) => ({
        name: row.name,
        code: row.code,
        price: String(row.price),
        currency: row.currency,
        billing_period: row.billing_period,
        max_students: row.max_students?.toString() ?? '',
        max_teachers: row.max_teachers?.toString() ?? '',
        max_groups: row.max_groups?.toString() ?? '',
        max_tests: row.max_tests?.toString() ?? '',
        storage_limit_mb: row.storage_limit_mb?.toString() ?? '',
        features: row.features,
        is_active: row.is_active,
      })}
      toPayload={(values) => ({
        ...values,
        price: Number(values.price),
        currency: values.currency.toUpperCase(),
        max_students: limit(values.max_students),
        max_teachers: limit(values.max_teachers),
        max_groups: limit(values.max_groups),
        max_tests: limit(values.max_tests),
        storage_limit_mb: limit(values.storage_limit_mb),
      })}
      fields={[
        { name: 'name', label: 'Nomi' },
        { name: 'code', label: 'Kod' },
        { name: 'price', label: 'Narx', type: 'number' },
        { name: 'currency', label: 'Valyuta' },
        { name: 'billing_period', label: 'Davr', type: 'select', options: [{ value: 'monthly', label: 'Oylik' }, { value: 'yearly', label: 'Yillik' }] },
        { name: 'max_students', label: 'Maks. talabalar', type: 'number', hint: 'Bo‘sh — cheklovsiz' },
        { name: 'max_teachers', label: 'Maks. o‘qituvchilar', type: 'number', hint: 'Bo‘sh — cheklovsiz' },
        { name: 'max_groups', label: 'Maks. guruhlar', type: 'number', hint: 'Bo‘sh — cheklovsiz' },
        { name: 'max_tests', label: 'Maks. testlar', type: 'number', hint: 'Bo‘sh — cheklovsiz' },
        { name: 'storage_limit_mb', label: 'Xotira (MB)', type: 'number', hint: 'Savol rasmlari uchun; bo‘sh — cheklovsiz' },
        { name: 'features', label: 'Imkoniyatlar', type: 'multiselect', options: Object.entries(planFeatureLabel).map(([value, label]) => ({ value, label })) },
        { name: 'is_active', label: 'Faol', type: 'checkbox' },
      ]}
    />
  )
}
