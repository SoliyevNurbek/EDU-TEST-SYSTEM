import { useCallback, useEffect, useMemo, useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import type { ListParams } from '@/services/api/client'

/**
 * List state (search, sort, page, filters) kept in the URL so lists are
 * shareable and survive reloads. Search input is debounced.
 */
export function useListParams(defaults: { sort?: string; perPage?: number } = {}) {
  const [searchParams, setSearchParams] = useSearchParams()
  const [searchInput, setSearchInput] = useState(searchParams.get('search') ?? '')

  const params: ListParams = useMemo(() => {
    const filter: Record<string, string> = {}
    searchParams.forEach((value, key) => {
      const match = key.match(/^f_(.+)$/)
      if (match) filter[match[1]] = value
    })

    return {
      search: searchParams.get('search') ?? undefined,
      sort: searchParams.get('sort') ?? defaults.sort,
      page: Number(searchParams.get('page') ?? 1),
      per_page: defaults.perPage ?? 15,
      filter,
    }
  }, [searchParams, defaults.sort, defaults.perPage])

  const update = useCallback(
    (changes: Record<string, string | number | null | undefined>, resetPage = true) => {
      setSearchParams(
        (current) => {
          const next = new URLSearchParams(current)
          for (const [key, value] of Object.entries(changes)) {
            if (value === null || value === undefined || value === '') next.delete(key)
            else next.set(key, String(value))
          }
          if (resetPage && !('page' in changes)) next.delete('page')

          return next
        },
        { replace: true },
      )
    },
    [setSearchParams],
  )

  useEffect(() => {
    const handle = window.setTimeout(() => {
      if ((searchParams.get('search') ?? '') !== searchInput) update({ search: searchInput })
    }, 350)

    return () => window.clearTimeout(handle)
  }, [searchInput, searchParams, update])

  return {
    params,
    searchInput,
    setSearchInput,
    setPage: (page: number) => update({ page }, false),
    setSort: (sort: string) => update({ sort }),
    setFilter: (key: string, value: string | number | null | undefined) => update({ [`f_${key}`]: value }),
    filterValue: (key: string) => searchParams.get(`f_${key}`) ?? '',
  }
}

export type ListState = ReturnType<typeof useListParams>
