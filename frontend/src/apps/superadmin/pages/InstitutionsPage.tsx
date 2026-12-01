import { useNavigate } from 'react-router-dom'
import { z } from '@/lib/zod'
import { CrudPage } from '@/components/shared/CrudPage'
import { StatusBadge } from '@/components/ui/badge'
import { institutionsApi } from '@/features/institutions/api'
import { formatDate } from '@/lib/utils'
import type { Institution } from '@/types/api'

const schema = z.object({
  name: z.string().check(z.trim(), z.minLength(2, 'Nomini kiriting')),
  code: z.string().check(z.trim(), z.regex(/^[A-Za-z0-9_-]{2,32}$/, 'Faqat lotin harflari, raqam, - va _ (2–32)')),
  email: z.union([z.email('Noto‘g‘ri email'), z.literal('')]),
  phone: z.string().check(z.maxLength(32)),
  address: z.string().check(z.maxLength(255)),
  status: z.enum(['active', 'suspended']),
  admin_name: z.string(),
  admin_email: z.string(),
  admin_password: z.string(),
})
type Values = z.infer<typeof schema>

export default function InstitutionsPage() {
  const navigate = useNavigate()

  return (
    <CrudPage<Institution, Values>
      title="Tashkilotlar"
      description="Platformadagi o‘quv muassasalari. Yangi tashkilot birinchi administratori bilan yaratiladi."
      entityLabel="Tashkilot"
      queryKey="institutions"
      resource={institutionsApi}
      defaultSort="name"
      onRowClick={(row) => navigate(`/superadmin/institutions/${row.id}`)}
      filters={[{ key: 'status', label: 'Holat', options: [{ value: 'active', label: 'Faol' }, { value: 'suspended', label: 'To‘xtatilgan' }] }]}
      errorAliases={{ 'admin.name': 'admin_name', 'admin.email': 'admin_email', 'admin.password': 'admin_password' }}
      deleteDescription="Tashkilot to‘xtatiladi va arxivlanadi. Uning foydalanuvchilari tizimga kira olmaydi."
      columns={[
        { key: 'name', header: 'Nomi', sortKey: 'name', cell: (row) => <span className="font-medium">{row.name}</span> },
        { key: 'code', header: 'Kod', sortKey: 'code', cell: (row) => <span className="font-mono text-xs">{row.code}</span> },
        { key: 'users', header: 'Foydalanuvchilar', cell: (row) => row.users_count ?? 0 },
        { key: 'plan', header: 'Tarif', cell: (row) => row.active_subscription?.plan?.name ?? '—', hideOnMobile: true },
        { key: 'status', header: 'Holat', sortKey: 'status', cell: (row) => <StatusBadge status={row.status} /> },
        { key: 'created', header: 'Yaratilgan', sortKey: 'created_at', cell: (row) => formatDate(row.created_at), hideOnMobile: true },
      ]}
      schema={schema}
      emptyValues={{ name: '', code: '', email: '', phone: '', address: '', status: 'active', admin_name: '', admin_email: '', admin_password: '' }}
      toValues={(row) => ({ name: row.name, code: row.code, email: row.email ?? '', phone: row.phone ?? '', address: row.address ?? '', status: row.status, admin_name: '', admin_email: '', admin_password: '' })}
      toPayload={(values, mode) => ({
        name: values.name,
        code: values.code,
        email: values.email || null,
        phone: values.phone || null,
        address: values.address || null,
        status: values.status,
        ...(mode === 'create' ? { admin: { name: values.admin_name, email: values.admin_email, password: values.admin_password } } : {}),
      })}
      fields={[
        { name: 'name', label: 'Nomi' },
        { name: 'code', label: 'Kod', hint: 'Masalan: TOSHKENT-LITSEY' },
        { name: 'email', label: 'Email', type: 'email' },
        { name: 'phone', label: 'Telefon' },
        { name: 'address', label: 'Manzil', className: 'sm:col-span-2' },
        { name: 'status', label: 'Holat', type: 'select', editOnly: true, options: [{ value: 'active', label: 'Faol' }, { value: 'suspended', label: 'To‘xtatilgan' }] },
        { name: 'admin_name', label: 'Administrator F.I.Sh.', createOnly: true },
        { name: 'admin_email', label: 'Administrator email', type: 'email', createOnly: true },
        { name: 'admin_password', label: 'Administrator paroli', type: 'password', createOnly: true, hint: 'Kamida 8 ta belgi' },
      ]}
    />
  )
}
