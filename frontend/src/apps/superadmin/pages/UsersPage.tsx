import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ConfirmAction } from '@/components/shared/ConfirmAction'
import { PageHeader } from '@/components/shared/states'
import { DataTable } from '@/components/tables/DataTable'
import { Badge, StatusBadge } from '@/components/ui/badge'
import { Select } from '@/components/ui/input'
import { roleLabel } from '@/features/auth/api'
import { globalUsersApi } from '@/features/institutions/api'
import { useListParams } from '@/hooks/useListParams'
import { formatDateTime } from '@/lib/utils'
import type { User } from '@/types/api'

export default function GlobalUsersPage() {
  const list = useListParams({ sort: 'name' })
  const queryClient = useQueryClient()
  const query = useQuery({ queryKey: ['global-users', list.params], queryFn: () => globalUsersApi.list(list.params) })

  return (
    <div>
      <PageHeader title="Global foydalanuvchilar" description="Barcha tashkilotlar foydalanuvchilari." />
      <DataTable<User>
        list={list}
        searchPlaceholder="Ism, email yoki student raqami…"
        data={query.data}
        isLoading={query.isLoading}
        error={query.error}
        onRetry={() => query.refetch()}
        toolbar={
          <>
            <Select value={list.filterValue('role')} onChange={(event) => list.setFilter('role', event.target.value)} className="sm:w-40" aria-label="Rol">
              <option value="">Rol: barchasi</option>
              {Object.entries(roleLabel).map(([value, label]) => (
                <option key={value} value={value}>
                  {label}
                </option>
              ))}
            </Select>
            <Select value={list.filterValue('status')} onChange={(event) => list.setFilter('status', event.target.value)} className="sm:w-40" aria-label="Holat">
              <option value="">Holat: barchasi</option>
              <option value="active">Faol</option>
              <option value="disabled">O‘chirilgan</option>
            </Select>
          </>
        }
        columns={[
          { key: 'name', header: 'F.I.Sh.', sortKey: 'name', cell: (row) => <span className="font-medium">{row.name}</span> },
          { key: 'email', header: 'Email', sortKey: 'email', cell: (row) => row.email },
          { key: 'role', header: 'Rol', cell: (row) => (row.role ? <Badge variant="secondary">{roleLabel[row.role]}</Badge> : '—') },
          { key: 'institution', header: 'Tashkilot', cell: (row) => row.institution?.name ?? 'Platforma', hideOnMobile: true },
          { key: 'login', header: 'Oxirgi kirish', sortKey: 'last_login_at', cell: (row) => formatDateTime(row.last_login_at), hideOnMobile: true },
          { key: 'status', header: 'Holat', cell: (row) => <StatusBadge status={row.status} /> },
        ]}
        rowActions={(row) => (
          <ConfirmAction
            title={row.status === 'active' ? 'Hisobni o‘chirish' : 'Hisobni faollashtirish'}
            description={`${row.name} (${row.email})`}
            variant={row.status === 'active' ? 'destructive' : 'default'}
            confirmLabel={row.status === 'active' ? 'O‘chirish' : 'Faollashtirish'}
            successMessage="Holat yangilandi"
            onConfirm={async () => {
              await globalUsersApi.setStatus(row.id, row.status === 'active' ? 'disabled' : 'active')
              await queryClient.invalidateQueries({ queryKey: ['global-users'] })
            }}
          >
            {row.status === 'active' ? 'O‘chirish' : 'Faollashtirish'}
          </ConfirmAction>
        )}
      />
    </div>
  )
}
