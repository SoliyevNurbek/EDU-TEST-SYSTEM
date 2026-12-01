import { useQuery } from '@tanstack/react-query'
import { Download } from 'lucide-react'
import type * as React from 'react'
import { toast } from 'sonner'
import { errorMessage } from '@/components/forms/serverErrors'
import type { Option } from '@/components/forms/FormFields'
import { PageHeader } from '@/components/shared/states'
import { DataTable } from '@/components/tables/DataTable'
import { StatusBadge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Select } from '@/components/ui/input'
import { useListParams } from '@/hooks/useListParams'
import type { ListParams } from '@/services/api/client'
import { formatDateTime, formatDuration, formatPercent } from '@/lib/utils'
import type { Attempt, Paginated, RankingRow, Result } from '@/types/api'

function OptionFilter({ label, value, onChange, source }: { label: string; value: string; onChange: (value: string) => void; source: { key: unknown[]; fn: () => Promise<Option[]> } }) {
  const query = useQuery({ queryKey: source.key, queryFn: source.fn, staleTime: 60_000 })

  return (
    <Select value={value} onChange={(event) => onChange(event.target.value)} className="sm:w-44" aria-label={label}>
      <option value="">{label}: barchasi</option>
      {query.data?.map((option) => (
        <option key={option.value} value={option.value}>
          {option.label}
        </option>
      ))}
    </Select>
  )
}

/** Paginated results table with filters and CSV export (admin and teacher). */
export function ResultsView({
  queryKey,
  fetcher,
  exporter,
  filters,
  title = 'Natijalar',
}: {
  queryKey: string
  fetcher: (params: ListParams) => Promise<Paginated<Result>>
  exporter: (params: ListParams) => Promise<void>
  filters: Array<{ key: string; label: string; source: { key: unknown[]; fn: () => Promise<Option[]> } }>
  title?: string
}) {
  const list = useListParams({ sort: '-created_at' })
  const query = useQuery({ queryKey: [queryKey, list.params], queryFn: () => fetcher(list.params) })

  return (
    <div>
      <PageHeader
        title={title}
        description="Server tomonidan baholangan natijalar."
        actions={
          <Button variant="outline" onClick={() => exporter({ filter: list.params.filter, sort: list.params.sort }).catch((error) => toast.error(errorMessage(error)))}>
            <Download /> Excel (CSV)
          </Button>
        }
      />
      <DataTable<Result>
        data={query.data}
        isLoading={query.isLoading}
        error={query.error}
        onRetry={() => query.refetch()}
        list={list}
        toolbar={filters.map((filter) => (
          <OptionFilter key={filter.key} label={filter.label} value={list.filterValue(filter.key)} onChange={(value) => list.setFilter(filter.key, value)} source={filter.source} />
        ))}
        columns={[
          { key: 'student', header: 'Talaba', cell: (row) => <span className="font-medium">{row.student?.name}</span> },
          { key: 'test', header: 'Test', cell: (row) => row.test?.title },
          { key: 'percentage', header: 'Natija', sortKey: 'percentage', cell: (row) => <span className="tabular-nums">{formatPercent(row.percentage)}</span> },
          { key: 'answers', header: 'To‘g‘ri / Xato / Bo‘sh', cell: (row) => `${row.correct_answers} / ${row.incorrect_answers} / ${row.unanswered_answers}`, hideOnMobile: true },
          { key: 'time', header: 'Vaqt', cell: (row) => formatDuration(row.elapsed_seconds), hideOnMobile: true },
          { key: 'passed', header: 'Holat', cell: (row) => (row.passed === null ? '—' : <StatusBadge status={row.passed ? 'passed' : 'failed'} />) },
          { key: 'date', header: 'Sana', sortKey: 'created_at', cell: (row) => formatDateTime(row.submitted_at), hideOnMobile: true },
        ]}
      />
    </div>
  )
}

/** Attempts currently in progress, refreshed every 15 s. */
export function MonitoringView({ queryKey, fetcher, title }: { queryKey: string; fetcher: (params: ListParams) => Promise<Paginated<Attempt>>; title: string }) {
  const list = useListParams({ sort: '-started_at' })
  const query = useQuery({ queryKey: [queryKey, list.params], queryFn: () => fetcher(list.params), refetchInterval: 15_000 })

  return (
    <div>
      <PageHeader title={title} description="Hozir test topshirayotgan talabalar. Ro‘yxat har 15 soniyada yangilanadi." />
      <DataTable<Attempt>
        data={query.data}
        isLoading={query.isLoading}
        error={query.error}
        onRetry={() => query.refetch()}
        emptyTitle="Hozir hech kim test topshirmayapti"
        columns={[
          { key: 'student', header: 'Talaba', cell: (row) => <span className="font-medium">{row.student?.name}</span> },
          { key: 'test', header: 'Test', cell: (row) => row.test?.title },
          { key: 'progress', header: 'Javoblar', cell: (row) => `${row.answered_count ?? 0} / ${row.question_total}` },
          { key: 'left', header: 'Qolgan vaqt', cell: (row) => <span className="tabular-nums">{formatDuration(row.remaining_seconds)}</span> },
          { key: 'activity', header: 'Oxirgi faollik', cell: (row) => formatDateTime(row.last_activity_at), hideOnMobile: true },
        ]}
      />
    </div>
  )
}

export function RankingTable({ rows, highlightId, footer }: { rows: RankingRow[]; highlightId?: number; footer?: React.ReactNode }) {
  return (
    <div className="divide-y rounded-xl border bg-card">
      {rows.map((row) => (
        <div key={row.student_id} className={`flex items-center gap-3 p-3 sm:p-4 ${row.student_id === highlightId ? 'bg-primary/8' : ''}`}>
          <span
            className={`flex size-9 shrink-0 items-center justify-center rounded-full text-sm font-semibold ${
              row.rank === 1 ? 'bg-amber-400/25 text-amber-600' : row.rank === 2 ? 'bg-slate-400/25 text-slate-500' : row.rank === 3 ? 'bg-orange-400/25 text-orange-600' : 'bg-muted text-muted-foreground'
            }`}
          >
            {row.rank}
          </span>
          <div className="min-w-0 flex-1">
            <p className="truncate font-medium">
              {row.name}
              {row.student_id === highlightId && <span className="ml-2 text-xs text-primary">(siz)</span>}
            </p>
            <p className="text-xs text-muted-foreground">
              {row.group ?? 'Guruhsiz'} · {row.tests_taken} ta test
            </p>
          </div>
          <span className="text-lg font-semibold tabular-nums">{formatPercent(row.average_percentage)}</span>
        </div>
      ))}
      {footer}
    </div>
  )
}
