import { useQuery } from '@tanstack/react-query'
import { Controller, type FieldValues, type Path, type UseFormReturn } from 'react-hook-form'
import { Field } from '@/components/forms/Field'
import { Checkbox, Input, Select, Textarea } from '@/components/ui/input'

export interface Option {
  value: string | number
  label: string
}

export interface FieldDef {
  name: string
  label: string
  type?: 'text' | 'email' | 'password' | 'number' | 'date' | 'datetime-local' | 'textarea' | 'select' | 'checkbox' | 'multiselect'
  options?: Option[]
  /** Load options from the API (cached by TanStack Query). */
  optionsQuery?: { key: unknown[]; fn: () => Promise<Option[]> }
  placeholder?: string
  hint?: string
  /** Only shown when creating. */
  createOnly?: boolean
  /** Only shown when editing. */
  editOnly?: boolean
  className?: string
}

function OptionsSource({ def, render }: { def: FieldDef; render: (options: Option[], loading: boolean) => React.ReactNode }) {
  const query = useQuery({ queryKey: def.optionsQuery?.key ?? ['static-options', def.name], queryFn: def.optionsQuery?.fn ?? (async () => def.options ?? []), enabled: Boolean(def.optionsQuery), staleTime: 60_000 })

  return <>{render(def.optionsQuery ? (query.data ?? []) : (def.options ?? []), query.isLoading && Boolean(def.optionsQuery))}</>
}

/**
 * Renders a list of field definitions bound to a react-hook-form instance.
 */
export function FormFields<T extends FieldValues>({ form, fields, mode }: { form: UseFormReturn<T>; fields: FieldDef[]; mode: 'create' | 'edit' }) {
  const visible = fields.filter((def) => !(def.createOnly && mode === 'edit') && !(def.editOnly && mode === 'create'))

  return (
    <div className="grid gap-4 sm:grid-cols-2">
      {visible.map((def) => {
        const name = def.name as Path<T>
        const error = form.formState.errors[def.name]?.message as string | undefined
        const id = `field-${def.name}`
        const span = def.className ?? (def.type === 'textarea' || def.type === 'multiselect' ? 'sm:col-span-2' : '')

        if (def.type === 'checkbox') {
          return (
            <label key={def.name} htmlFor={id} className={`flex items-center gap-2 text-sm ${span}`}>
              <Checkbox id={id} {...form.register(name)} />
              {def.label}
            </label>
          )
        }

        return (
          <Field key={def.name} label={def.label} htmlFor={id} error={error} hint={def.hint} className={`space-y-1.5 ${span}`}>
            {def.type === 'textarea' ? (
              <Textarea id={id} placeholder={def.placeholder} aria-invalid={Boolean(error)} {...form.register(name)} />
            ) : def.type === 'select' ? (
              <OptionsSource
                def={def}
                render={(options, loading) => (
                  <Select id={id} aria-invalid={Boolean(error)} disabled={loading} {...form.register(name)}>
                    <option value="">{loading ? 'Yuklanmoqda…' : 'Tanlang'}</option>
                    {options.map((option) => (
                      <option key={option.value} value={option.value}>
                        {option.label}
                      </option>
                    ))}
                  </Select>
                )}
              />
            ) : def.type === 'multiselect' ? (
              <Controller
                control={form.control}
                name={name}
                render={({ field }) => (
                  <OptionsSource
                    def={def}
                    render={(options) => {
                      const selected: Array<string | number> = Array.isArray(field.value) ? field.value : []
                      const toggle = (value: string | number) =>
                        field.onChange(selected.map(String).includes(String(value)) ? selected.filter((item) => String(item) !== String(value)) : [...selected, value])

                      return options.length === 0 ? (
                        <p className="text-sm text-muted-foreground">Variantlar yo‘q</p>
                      ) : (
                        <div className="flex flex-wrap gap-2">
                          {options.map((option) => {
                            const active = selected.map(String).includes(String(option.value))

                            return (
                              <button
                                key={option.value}
                                type="button"
                                onClick={() => toggle(option.value)}
                                className={`rounded-full border px-3 py-1 text-sm transition-colors ${active ? 'border-primary bg-primary text-primary-foreground' : 'hover:bg-accent'}`}
                                aria-pressed={active}
                              >
                                {option.label}
                              </button>
                            )
                          })}
                        </div>
                      )
                    }}
                  />
                )}
              />
            ) : (
              <Input id={id} type={def.type ?? 'text'} placeholder={def.placeholder} aria-invalid={Boolean(error)} {...form.register(name)} />
            )}
          </Field>
        )
      })}
    </div>
  )
}
