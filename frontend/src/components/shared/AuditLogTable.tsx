import { useQuery } from '@tanstack/react-query'
import { PageHeader } from '@/components/shared/states'
import { DataTable } from '@/components/tables/DataTable'
import { Badge } from '@/components/ui/badge'
import { useListParams } from '@/hooks/useListParams'
import type { ListParams } from '@/services/api/client'
import { formatDateTime } from '@/lib/utils'
import type { AuditLog, Paginated } from '@/types/api'

export function AuditLogPage({ queryKey, fetcher, showInstitution = false }: { queryKey: string; fetcher: (params: ListParams) => Promise<Paginated<AuditLog>>; showInstitution?: boolean }) {
  const list = useListParams({ sort: '-created_at', perPage: 25 })
  const query = useQuery({ queryKey: [queryKey, list.params], queryFn: () => fetcher(list.params) })

  return (
    <div>
      <PageHeader title="Audit jurnali" description="Kim, qachon va qanday amal bajarganini kuzatish." />
      <DataTable<AuditLog>
        list={list}
        searchPlaceholder="Amal yoki obyekt bo‘yicha…"
        data={query.data}
        isLoading={query.isLoading}
        error={query.error}
        onRetry={() => query.refetch()}
        columns={[
          { key: 'action', header: 'Amal', cell: (row) => <Badge variant="secondary" className="font-mono">{row.action}</Badge>, sortKey: 'action' },
          { key: 'actor', header: 'Foydalanuvchi', cell: (row) => row.actor?.name ?? 'Tizim' },
          { key: 'entity', header: 'Obyekt', cell: (row) => `${row.entity_type}${row.entity_id ? ` #${row.entity_id}` : ''}` },
          ...(showInstitution ? [{ key: 'institution', header: 'Tashkilot ID', cell: (row: AuditLog) => row.institution_id ?? '—', hideOnMobile: true }] : []),
          { key: 'ip', header: 'IP', cell: (row) => <span className="font-mono text-xs">{row.ip_address ?? '—'}</span>, hideOnMobile: true },
          { key: 'created_at', header: 'Vaqt', cell: (row) => formatDateTime(row.created_at), sortKey: 'created_at' },
        ]}
      />
    </div>
  )
}
