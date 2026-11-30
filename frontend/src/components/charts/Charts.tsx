import { useId, useState } from 'react'
import type * as React from 'react'
import { EmptyState } from '@/components/shared/states'
import { cn } from '@/lib/utils'
import type { DailyPoint } from '@/types/api'

/**
 * Dependency-free charts: plain HTML bars and one small SVG area chart.
 * They inherit the theme through CSS variables (--chart-*, --border, --muted…).
 */

const tooltipClass = 'pointer-events-none absolute z-10 -translate-x-1/2 whitespace-nowrap rounded-lg border bg-card px-2.5 py-1.5 text-[13px] text-foreground shadow-sm'

/** Rounded upper bound with 4 evenly spaced integer ticks (0 included). */
function niceTicks(max: number): number[] {
  if (max <= 0) return [0, 1]
  const rawStep = max / 4
  const magnitude = 10 ** Math.floor(Math.log10(rawStep))
  const step = Math.max(1, [1, 2, 5, 10].map((m) => m * magnitude).find((s) => s >= rawStep) ?? magnitude * 10)

  return Array.from({ length: Math.ceil(max / step) + 1 }, (_, index) => index * step)
}

function YAxisLabels({ ticks, height }: { ticks: number[]; height: number }) {
  return (
    <div className="relative w-8 shrink-0 text-right text-xs text-muted-foreground" style={{ height }} aria-hidden>
      {ticks.map((tick, index) => (
        <span key={tick} className="absolute right-1.5 -translate-y-1/2" style={{ top: `${100 - (index / (ticks.length - 1)) * 100}%` }}>
          {tick}
        </span>
      ))}
    </div>
  )
}

function GridLines({ count, vertical = false }: { count: number; vertical?: boolean }) {
  return (
    <div className="pointer-events-none absolute inset-0" aria-hidden>
      {Array.from({ length: count }, (_, index) => {
        const offset = `${(index / (count - 1)) * 100}%`

        return <div key={index} className={cn('absolute border-border', vertical ? 'inset-y-0 border-l' : 'inset-x-0 border-t')} style={vertical ? { left: offset } : { top: offset }} />
      })}
    </div>
  )
}

/** Daily result count (area) — data comes from the dashboard/analytics endpoints. */
export function DailyTrendChart({ data, height = 240 }: { data: DailyPoint[]; height?: number }) {
  const gradientId = useId()
  const [active, setActive] = useState<number | null>(null)

  if (data.length === 0) return <EmptyState title="Bu davrda natijalar yo‘q" className="py-10" />

  const points = data.map((point) => ({ ...point, label: new Date(point.day).toLocaleDateString('uz-UZ', { day: '2-digit', month: 'short' }) }))
  const ticks = niceTicks(Math.max(...points.map((point) => point.results)))
  const top = ticks[ticks.length - 1]
  const plotHeight = height - 24
  const width = 1000
  const x = (index: number) => (points.length === 1 ? width / 2 : (index / (points.length - 1)) * width)
  const y = (value: number) => plotHeight - (value / top) * plotHeight
  const line = points.map((point, index) => `${index === 0 ? 'M' : 'L'}${x(index)},${y(point.results)}`).join(' ')
  const area = `${line} L${x(points.length - 1)},${plotHeight} L${x(0)},${plotHeight} Z`
  const labelEvery = Math.max(1, Math.ceil(points.length / 7))

  const handlePointer = (event: React.PointerEvent<HTMLDivElement>) => {
    const box = event.currentTarget.getBoundingClientRect()
    const ratio = box.width > 0 ? (event.clientX - box.left) / box.width : 0
    setActive(Math.min(points.length - 1, Math.max(0, Math.round(ratio * (points.length - 1)))))
  }

  const current = active === null ? null : points[active]
  const left = (index: number) => `${(x(index) / width) * 100}%`

  return (
    <figure className="flex" style={{ height }} aria-label="Kunlik natijalar grafigi">
      <YAxisLabels ticks={ticks} height={plotHeight} />
      <div className="relative min-w-0 flex-1">
        <div className="relative" style={{ height: plotHeight }} onPointerMove={handlePointer} onPointerLeave={() => setActive(null)}>
          <GridLines count={ticks.length} />
          <svg viewBox={`0 0 ${width} ${plotHeight}`} preserveAspectRatio="none" className="absolute inset-0 size-full overflow-visible" aria-hidden>
            <defs>
              <linearGradient id={gradientId} x1="0" y1="0" x2="0" y2="1">
                <stop offset="0%" stopColor="var(--chart-1)" stopOpacity={0.3} />
                <stop offset="100%" stopColor="var(--chart-1)" stopOpacity={0} />
              </linearGradient>
            </defs>
            <path d={area} fill={`url(#${gradientId})`} />
            <path d={line} fill="none" stroke="var(--chart-1)" strokeWidth={2} strokeLinejoin="round" vectorEffect="non-scaling-stroke" />
          </svg>
          {points.length === 1 && <div className="pointer-events-none absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-[var(--chart-1)]" style={{ left: '50%', top: y(points[0].results) }} />}
          {current && active !== null && (
            <>
              <div className="pointer-events-none absolute inset-y-0 border-l border-muted-foreground/40" style={{ left: left(active) }} />
              <div className="pointer-events-none absolute size-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-card bg-[var(--chart-1)]" style={{ left: left(active), top: y(current.results) }} />
              <div className={tooltipClass} style={{ left: left(active), top: 0 }} role="status">
                <p className="font-medium">{current.label}</p>
                <p>Natijalar: {current.results}</p>
                <p>O‘rtacha: {current.average_percentage}%</p>
              </div>
            </>
          )}
        </div>
        <div className="relative h-6 text-xs text-muted-foreground" aria-hidden>
          {points.map((point, index) =>
            index % labelEvery === 0 ? (
              <span key={point.day} className="absolute top-1.5 -translate-x-1/2 whitespace-nowrap" style={{ left: left(index) }}>
                {point.label}
              </span>
            ) : null,
          )}
        </div>
      </div>
      <table className="sr-only">
        <tbody>
          {points.map((point) => (
            <tr key={point.day}>
              <th>{point.label}</th>
              <td>{point.results}</td>
              <td>{point.average_percentage}%</td>
            </tr>
          ))}
        </tbody>
      </table>
    </figure>
  )
}

/** Horizontal bars of a percentage per label (subjects, groups, questions). */
export function PercentBars({ data, height }: { data: Array<{ label: string; value: number }>; height?: number }) {
  if (data.length === 0) return <EmptyState title="Ma’lumot yo‘q" className="py-10" />

  return (
    <ul className="flex flex-col justify-around gap-2.5" style={height ? { minHeight: height } : undefined}>
      {data.map((row, index) => (
        <li key={`${row.label}-${index}`} className="flex items-center gap-3 text-xs" title={`${row.label}: ${row.value}%`}>
          <span className="w-[110px] shrink-0 truncate text-right text-muted-foreground">{row.label}</span>
          <div className="relative h-[18px] flex-1 rounded-r-md bg-muted/60">
            <div className="h-full rounded-r-md bg-[var(--chart-1)] transition-[width] duration-500" style={{ width: `${Math.min(100, Math.max(0, row.value))}%` }} />
          </div>
          <span className="w-10 shrink-0 tabular-nums">{row.value}%</span>
        </li>
      ))}
    </ul>
  )
}

/** Count per category (grade distribution). */
export function CountBars({ data, height = 220 }: { data: Array<{ label: string; value: number }>; height?: number }) {
  const ticks = niceTicks(Math.max(0, ...data.map((row) => row.value)))
  const top = ticks[ticks.length - 1]
  const plotHeight = height - 36

  return (
    <figure className="flex" style={{ height }} aria-label="Natijalar taqsimoti">
      <YAxisLabels ticks={ticks} height={plotHeight} />
      <div className="min-w-0 flex-1">
        <div className="relative flex" style={{ height: plotHeight }}>
          <GridLines count={ticks.length} />
          {data.map((row) => (
            <div key={row.label} className="group relative flex h-full flex-1 items-end justify-center" title={`${row.label}: ${row.value}`}>
              <div className="w-9 rounded-t-md bg-[var(--chart-2)] transition-[height] duration-500" style={{ height: `${(row.value / top) * 100}%` }} />
              <span className="absolute inset-x-0 -translate-y-5 text-center text-xs tabular-nums opacity-0 transition-opacity group-hover:opacity-100" style={{ bottom: `${(row.value / top) * 100}%` }}>
                {row.value}
              </span>
            </div>
          ))}
        </div>
        <div className="flex h-9 text-[11px] leading-tight text-muted-foreground">
          {data.map((row) => (
            <span key={row.label} className="line-clamp-2 flex-1 px-0.5 pt-1.5 text-center">
              {row.label}
            </span>
          ))}
        </div>
      </div>
      <table className="sr-only">
        <tbody>
          {data.map((row) => (
            <tr key={row.label}>
              <th>{row.label}</th>
              <td>{row.value}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </figure>
  )
}
