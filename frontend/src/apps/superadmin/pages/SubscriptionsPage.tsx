import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { ConfirmAction } from '@/components/shared/ConfirmAction'
import { PageHeader } from '@/components/shared/states'
import { DataTable } from '@/components/tables/DataTable'
import { StatusBadge } from '@/components/ui/badge'
import { Select } from '@/components/ui/input'
import { subscriptionsApi } from '@/features/institutions/api'
import { useListParams } from '@/hooks/useListParams'
import { formatDate } from '@/lib/utils'
import type { Subscription } from '@/types/api'

export default function SubscriptionsPage() {
  const list = useListParams({ sort: '-starts_at' })
  const queryClient = useQueryClient()
  const query = useQuery({ queryKey: ['subscriptions', list.params], queryFn: () => subscriptionsApi.list(list.params) })

  return (
    <div>
      <PageHeader title="Obunalar" description="Yangi obuna tashkilot sahifasidan faollashtiriladi." />
      <DataTable<Subscription>
        data={query.data}
        isLoading={query.isLoading}
        error={query.error}
        onRetry={() => query.refetch()}
        list={list}
        toolbar={
          <Select value={list.filterValue('status')} onChange={(event) => list.setFilter('status', event.target.value)} className="sm:w-44" aria-label="Holat">
            <option value="">Holat: barchasi</option>
            <option value="active">Faol</option>
            <option value="cancelled">Bekor qilingan</option>
            <option value="expired">Muddati tugagan</option>
          </Select>
        }
        columns={[
          { key: 'institution', header: 'Tashkilot', cell: (row) => <Link className="font-medium hover:underline" to={`/superadmin/institutions/${row.institution_id}`}>{row.institution?.name ?? `#${row.institution_id}`}</Link> },
          { key: 'plan', header: 'Tarif', cell: (row) => row.plan?.name ?? '—' },
          { key: 'starts', header: 'Boshlangan', sortKey: 'starts_at', cell: (row) => formatDate(row.starts_at) },
          { key: 'ends', header: 'Tugaydi', sortKey: 'ends_at', cell: (row) => (row.ends_at ? formatDate(row.ends_at) : 'Muddatsiz') },
          { key: 'status', header: 'Holat', sortKey: 'status', cell: (row) => <StatusBadge status={row.status} /> },
        ]}
        rowActions={(row) =>
          row.status === 'active' ? (
            <ConfirmAction
              title="Obunani bekor qilish"
              description={`${row.institution?.name ?? ''} — ${row.plan?.name ?? ''}`}
              confirmLabel="Bekor qilish"
              successMessage="Obuna bekor qilindi"
              onConfirm={async () => {
                await subscriptionsApi.update(row.id, { status: 'cancelled' })
                await queryClient.invalidateQueries({ queryKey: ['subscriptions'] })
              }}
            >
              Bekor qilish
            </ConfirmAction>
          ) : null
        }
      />
    </div>
  )
}
