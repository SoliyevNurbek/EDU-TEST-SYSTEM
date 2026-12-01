import { zodResolver } from '@hookform/resolvers/zod'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Trash2 } from 'lucide-react'
import { useState } from 'react'
import type * as React from 'react'
import { type DefaultValues, type FieldValues, useForm } from 'react-hook-form'
import { toast } from 'sonner'
import type { ZodType } from '@/lib/zod'
import { applyServerErrors } from '@/components/forms/serverErrors'
import { type FieldDef, FormFields, type Option } from '@/components/forms/FormFields'
import { ConfirmAction } from '@/components/shared/ConfirmAction'
import { PageHeader } from '@/components/shared/states'
import { type Column, DataTable } from '@/components/tables/DataTable'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent } from '@/components/ui/dialog'
import { Select } from '@/components/ui/input'
import { useListParams } from '@/hooks/useListParams'
import type { Resource } from '@/services/api/resource'

export interface FilterDef {
  key: string
  label: string
  options?: Option[]
  optionsQuery?: { key: unknown[]; fn: () => Promise<Option[]> }
}

export interface CrudConfig<T extends { id: number }, V extends FieldValues> {
  title: string
  description?: string
  entityLabel: string
  queryKey: string
  resource: Resource<T, never>
  columns: Column<T>[]
  fields: FieldDef[]
  /** Client-side validation; rules that depend on create vs. edit are enforced by the API (422). */
  schema: ZodType<V, V>
  emptyValues: V
  toValues: (row: T) => V
  toPayload: (values: V, mode: 'create' | 'edit') => unknown
  /** Maps server error keys (e.g. "admin.email") to form field names. */
  errorAliases?: Record<string, string>
  filters?: FilterDef[]
  defaultSort?: string
  canCreate?: boolean
  canEdit?: boolean
  canDelete?: boolean
  deleteDescription?: string
  extraActions?: (row: T) => React.ReactNode
  headerActions?: React.ReactNode
  onRowClick?: (row: T) => void
}

function FilterSelect({ def, value, onChange }: { def: FilterDef; value: string; onChange: (value: string) => void }) {
  const query = useQuery({ queryKey: def.optionsQuery?.key ?? ['filter', def.key], queryFn: def.optionsQuery?.fn ?? (async () => def.options ?? []), enabled: Boolean(def.optionsQuery), staleTime: 60_000 })
  const options = def.optionsQuery ? (query.data ?? []) : (def.options ?? [])

  return (
    <Select value={value} onChange={(event) => onChange(event.target.value)} aria-label={def.label} className="w-full sm:w-44">
      <option value="">{def.label}: barchasi</option>
      {options.map((option) => (
        <option key={option.value} value={option.value}>
          {option.label}
        </option>
      ))}
    </Select>
  )
}

/**
 * Config-driven list + create/edit dialog + delete for a REST resource.
 * All data comes from the API; validation runs in zod and on the server.
 */
export function CrudPage<T extends { id: number }, V extends FieldValues>(config: CrudConfig<T, V>) {
  const list = useListParams({ sort: config.defaultSort })
  const queryClient = useQueryClient()
  const [editing, setEditing] = useState<T | null>(null)
  const [open, setOpen] = useState(false)
  const mode = editing ? 'edit' : 'create'

  const query = useQuery({ queryKey: [config.queryKey, list.params], queryFn: () => config.resource.list(list.params) })

  const form = useForm<V>({
    resolver: zodResolver(config.schema),
    defaultValues: config.emptyValues as DefaultValues<V>,
  })

  const save = useMutation({
    mutationFn: (values: V) => {
      const payload = config.toPayload(values, mode) as never

      return editing ? config.resource.update(editing.id, payload) : config.resource.create(payload)
    },
    onSuccess: () => {
      toast.success(editing ? `${config.entityLabel} yangilandi` : `${config.entityLabel} qo‘shildi`)
      setOpen(false)
      void queryClient.invalidateQueries({ queryKey: [config.queryKey] })
    },
    onError: (error) => applyServerErrors(form, error, config.errorAliases),
  })

  const openCreate = () => {
    setEditing(null)
    form.reset(config.emptyValues as DefaultValues<V>)
    setOpen(true)
  }

  const openEdit = (row: T) => {
    setEditing(row)
    form.reset(config.toValues(row) as DefaultValues<V>)
    setOpen(true)
  }

  const canCreate = config.canCreate ?? true
  const canEdit = config.canEdit ?? true
  const canDelete = config.canDelete ?? true

  return (
    <div>
      <PageHeader
        title={config.title}
        description={config.description}
        actions={
          <>
            {config.headerActions}
            {canCreate && (
              <Button onClick={openCreate}>
                <Plus /> Qo‘shish
              </Button>
            )}
          </>
        }
      />

      <DataTable
        columns={config.columns}
        data={query.data}
        isLoading={query.isLoading}
        error={query.error}
        onRetry={() => query.refetch()}
        list={list}
        onRowClick={config.onRowClick}
        toolbar={config.filters?.map((def) => (
          <FilterSelect key={def.key} def={def} value={list.filterValue(def.key)} onChange={(value) => list.setFilter(def.key, value)} />
        ))}
        rowActions={
          canEdit || canDelete || config.extraActions
            ? (row) => (
                <>
                  {config.extraActions?.(row)}
                  {canEdit && (
                    <Button variant="ghost" size="sm" onClick={() => openEdit(row)} aria-label="Tahrirlash">
                      <Pencil />
                    </Button>
                  )}
                  {canDelete && (
                    <ConfirmAction
                      title={`${config.entityLabel}ni o‘chirish`}
                      description={config.deleteDescription ?? 'Bu amalni bekor qilib bo‘lmaydi.'}
                      confirmLabel="O‘chirish"
                      onConfirm={async () => {
                        const result = await config.resource.remove(row.id)
                        await queryClient.invalidateQueries({ queryKey: [config.queryKey] })

                        return result
                      }}
                      successMessage={(result) => (result && typeof result === 'object' && 'message' in result ? String(result.message) : `${config.entityLabel} o‘chirildi`)}
                    >
                      <Trash2 className="text-destructive" />
                    </ConfirmAction>
                  )}
                </>
              )
            : undefined
        }
      />

      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent title={editing ? `${config.entityLabel}ni tahrirlash` : `Yangi ${config.entityLabel.toLowerCase()}`} className="sm:max-w-2xl">
          <form onSubmit={form.handleSubmit((values) => save.mutate(values))} className="space-y-5" noValidate>
            <FormFields form={form} fields={config.fields} mode={mode} />
            <div className="flex justify-end gap-2">
              <Button type="button" variant="outline" onClick={() => setOpen(false)}>
                Bekor qilish
              </Button>
              <Button type="submit" loading={save.isPending}>
                Saqlash
              </Button>
            </div>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  )
}
