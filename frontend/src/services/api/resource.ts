import { api, type ListParams, toQuery } from './client'
import type { DataEnvelope, Paginated } from '@/types/api'

/**
 * Typed helpers for a REST resource under /api/v1 that follows the
 * apiResource convention (index, store, show, update, destroy).
 */
export function resource<T, TInput = Partial<T>>(path: string) {
  return {
    path,
    list: async (params: ListParams = {}) => (await api.get<Paginated<T>>(path, { params: toQuery(params) })).data,
    all: async (params: ListParams = {}) =>
      (await api.get<DataEnvelope<T[]>>(path, { params: toQuery({ ...params, all: true }) })).data.data,
    get: async (id: number | string) => (await api.get<DataEnvelope<T>>(`${path}/${id}`)).data.data,
    create: async (input: TInput) => (await api.post<DataEnvelope<T>>(path, input)).data.data,
    update: async (id: number | string, input: TInput) => (await api.put<DataEnvelope<T>>(`${path}/${id}`, input)).data.data,
    remove: async (id: number | string) => (await api.delete<{ message?: string } | ''>(`${path}/${id}`)).data || null,
  }
}

export type Resource<T, TInput = Partial<T>> = ReturnType<typeof resource<T, TInput>>
