import { ArrowDown, ArrowUp, ChevronLeft, ChevronRight, Search } from 'lucide-react'
import type * as React from 'react'
import { EmptyState, ErrorState, LoadingBlock } from '@/components/shared/states'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Table, Td, Th } from '@/components/ui/misc'
import type { ListState } from '@/hooks/useListParams'
import { cn } from '@/lib/utils'
import type { Paginated } from '@/types/api'

export interface Column<T> {
  key: string
  header: string
  cell: (row: T) => React.ReactNode
  sortKey?: string
  className?: string
  /** Hide this column in the mobile card layout. */
  hideOnMobile?: boolean
}

interface DataTableProps<T> {
  columns: Column<T>[]
  data?: Paginated<T> | { data: T[] }
  isLoading: boolean
  error?: unknown
  onRetry?: () => void
  list?: ListState
  searchPlaceholder?: string
  toolbar?: React.ReactNode
  rowActions?: (row: T) => React.ReactNode
  onRowClick?: (row: T) => void
  emptyTitle?: string
  emptyDescription?: string
  rowKey?: (row: T) => string | number
}

/**
 * Server-driven table: search, sort and pagination go to the API through the
 * URL-backed list state. Below the `sm` breakpoint rows render as cards.
 */
export function DataTable<T extends { id?: number | string }>({
  columns,
  data,
  isLoading,
  error,
  onRetry,
  list,
  searchPlaceholder = 'Qidirish…',
  toolbar,
  rowActions,
  onRowClick,
  emptyTitle,
  emptyDescription,
  rowKey = (row) => row.id as number,
}: DataTableProps<T>) {
  const rows = data?.data ?? []
  const meta = data && 'meta' in data ? data.meta : undefined
  const sort = list?.params.sort ?? ''

  const toggleSort = (key: string) => {
    if (!list) return
    list.setSort(sort === key ? `-${key}` : key)
  }

  return (
    <Card className="overflow-hidden">
      {(list || toolbar) && (
        <div className="flex flex-col gap-3 border-b p-3 sm:flex-row sm:items-center">
          {list && (
            <div className="relative w-full sm:max-w-xs">
              <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
              <Input
                value={list.searchInput}
                onChange={(event) => list.setSearchInput(event.target.value)}
                placeholder={searchPlaceholder}
                className="pl-9"
                aria-label="Qidirish"
              />
            </div>
          )}
          {toolbar && <div className="flex flex-1 flex-wrap items-center gap-2 sm:justify-end">{toolbar}</div>}
        </div>
      )}

      {isLoading ? (
        <LoadingBlock />
      ) : error ? (
        <ErrorState error={error} onRetry={onRetry} />
      ) : rows.length === 0 ? (
        <EmptyState title={emptyTitle} description={emptyDescription} />
      ) : (
        <>
          <div className="hidden sm:block">
            <Table>
              <thead className="border-b bg-muted/40">
                <tr>
                  {columns.map((column) => (
                    <Th key={column.key} className={column.className}>
                      {column.sortKey && list ? (
                        <button type="button" className="inline-flex items-center gap-1 uppercase hover:text-foreground" onClick={() => toggleSort(column.sortKey!)}>
                          {column.header}
                          {sort === column.sortKey && <ArrowUp className="size-3" />}
                          {sort === `-${column.sortKey}` && <ArrowDown className="size-3" />}
                        </button>
                      ) : (
                        column.header
                      )}
                    </Th>
                  ))}
                  {rowActions && <Th className="w-0 text-right">Amallar</Th>}
                </tr>
              </thead>
              <tbody className="divide-y">
                {rows.map((row) => (
                  <tr key={rowKey(row)} className={cn('transition-colors hover:bg-muted/40', onRowClick && 'cursor-pointer')} onClick={onRowClick ? () => onRowClick(row) : undefined}>
                    {columns.map((column) => (
                      <Td key={column.key} className={column.className}>
                        {column.cell(row)}
                      </Td>
                    ))}
                    {rowActions && (
                      <Td className="text-right" onClick={(event) => event.stopPropagation()}>
                        <div className="flex justify-end gap-1">{rowActions(row)}</div>
                      </Td>
                    )}
                  </tr>
                ))}
              </tbody>
            </Table>
          </div>

          <ul className="divide-y sm:hidden">
            {rows.map((row) => (
              <li key={rowKey(row)} className={cn('space-y-2 p-4', onRowClick && 'cursor-pointer active:bg-muted/50')} onClick={onRowClick ? () => onRowClick(row) : undefined}>
                {columns
                  .filter((column) => !column.hideOnMobile)
                  .map((column, index) => (
                    <div key={column.key} className={cn('flex items-start justify-between gap-3 text-sm', index === 0 && 'font-medium')}>
                      {index > 0 && <span className="shrink-0 text-muted-foreground">{column.header}</span>}
                      <span className={cn(index > 0 && 'text-right')}>{column.cell(row)}</span>
                    </div>
                  ))}
                {rowActions && (
                  <div className="flex flex-wrap justify-end gap-1 pt-1" onClick={(event) => event.stopPropagation()}>
                    {rowActions(row)}
                  </div>
                )}
              </li>
            ))}
          </ul>
        </>
      )}

      {meta && meta.last_page > 1 && list && (
        <div className="flex items-center justify-between gap-2 border-t p-3 text-sm">
          <span className="text-muted-foreground">
            {meta.from}–{meta.to} / {meta.total}
          </span>
          <div className="flex items-center gap-1">
            <Button variant="outline" size="icon-sm" disabled={meta.current_page <= 1} onClick={() => list.setPage(meta.current_page - 1)} aria-label="Oldingi sahifa">
              <ChevronLeft />
            </Button>
            <span className="px-2 tabular-nums">
              {meta.current_page} / {meta.last_page}
            </span>
            <Button variant="outline" size="icon-sm" disabled={meta.current_page >= meta.last_page} onClick={() => list.setPage(meta.current_page + 1)} aria-label="Keyingi sahifa">
              <ChevronRight />
            </Button>
          </div>
        </div>
      )}
    </Card>
  )
}
