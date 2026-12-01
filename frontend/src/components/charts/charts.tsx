import { useLayoutEffect, useRef, useState, type ReactNode } from 'react'
import { cn } from '@/lib/utils'

/*
 * Small, dependency-free SVG charts. Colour is never the only carrier of meaning: every
 * chart has a text label per item and an accessible name; values are printed.
 */

const TONES = {
  primary: 'var(--primary)',
  intel: 'var(--intel)',
  success: 'var(--success)',
  warning: 'var(--warning)',
  danger: 'var(--danger)',
  muted: 'var(--line-strong)',
} as const
export type ChartTone = keyof typeof TONES

export interface BarItem {
  key: string
  label: ReactNode
  value: number
  display: ReactNode
  tone?: ChartTone
  /** Optional interval (same scale as value), drawn as a whisker */
  low?: number
  high?: number
  sub?: ReactNode
}

/** Horizontal bars: one row per item, label left, value right. */
export function BarList({ items, max, label, className }: { items: BarItem[]; max?: number; label: string; className?: string }) {
  const top = max ?? Math.max(1e-9, ...items.map((i) => Math.max(i.value, i.high ?? 0)))
  return (
    <ul aria-label={label} className={cn('flex flex-col gap-2.5', className)}>
      {items.map((i) => {
        const w = Math.max(0, Math.min(100, (i.value / top) * 100))
        return (
          <li key={i.key}>
            <div className="mb-1 flex items-baseline justify-between gap-3 text-sm">
              <span className="min-w-0 truncate text-ink">{i.label}</span>
              <span className="tabular shrink-0 text-ink-secondary">{i.display}</span>
            </div>
            <div className="relative h-2.5 rounded-full bg-surface-sunken">
              <div className="h-2.5 rounded-full" style={{ width: `${w}%`, background: TONES[i.tone ?? 'primary'] }} />
              {i.low !== undefined && i.high !== undefined ? (
                <div
                  aria-hidden
                  className="absolute top-1/2 h-4 -translate-y-1/2 border-x-2 border-ink-secondary/70"
                  style={{ left: `${(i.low / top) * 100}%`, width: `${Math.max(0.5, ((i.high - i.low) / top) * 100)}%` }}
                >
                  <div className="absolute top-1/2 h-px w-full -translate-y-1/2 bg-ink-secondary/70" />
                </div>
              ) : null}
            </div>
            {i.sub ? <p className="mt-0.5 text-xs text-ink-muted">{i.sub}</p> : null}
          </li>
        )
      })}
    </ul>
  )
}

export interface Segment {
  key: string
  label: string
  value: number
  tone: ChartTone
}

/** One horizontal stacked bar with a legend underneath. */
export function StackedBar({ segments, label, format }: { segments: Segment[]; label: string; format: (v: number, share: number) => string }) {
  const total = segments.reduce((a, s) => a + s.value, 0) || 1
  return (
    <figure>
      <div role="img" aria-label={`${label}: ${segments.map((s) => `${s.label} ${format(s.value, s.value / total)}`).join(', ')}`} className="flex h-6 w-full overflow-hidden rounded-md bg-surface-sunken">
        {segments.filter((s) => s.value > 0).map((s) => (
          <div key={s.key} style={{ width: `${(s.value / total) * 100}%`, background: TONES[s.tone] }} title={`${s.label}: ${format(s.value, s.value / total)}`} />
        ))}
      </div>
      <figcaption className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-sm">
        {segments.map((s) => (
          <span key={s.key} className="inline-flex items-center gap-1.5 text-ink-secondary">
            <span className="size-2.5 rounded-sm" style={{ background: TONES[s.tone] }} aria-hidden />
            {s.label} <span className="tabular text-ink">{format(s.value, s.value / total)}</span>
          </span>
        ))}
      </figcaption>
    </figure>
  )
}

export interface RunPoint {
  x: number
  y: number
  flag?: boolean
  title?: string
}

/** Width of an element in CSS pixels, so SVG text stays at its real size. */
function useWidth<T extends HTMLElement>(fallback = 720) {
  const ref = useRef<T>(null)
  const [w, setW] = useState(fallback)
  useLayoutEffect(() => {
    const el = ref.current
    if (!el) return
    const update = () => setW(Math.max(280, Math.round(el.getBoundingClientRect().width)))
    update()
    if (typeof ResizeObserver === 'undefined') return
    const ro = new ResizeObserver(update)
    ro.observe(el)
    return () => ro.disconnect()
  }, [])
  return [ref, w] as const
}

/** Run chart (individuals) with optional mean and control limits. */
export function RunChart({ points, mean, ucl, lcl, label, yFormat, height = 220 }: {
  points: RunPoint[]
  mean?: number | null
  ucl?: number | null
  lcl?: number | null
  label: string
  yFormat: (v: number) => string
  height?: number
}) {
  const [box, W] = useWidth<HTMLDivElement>()
  const H = height
  const pad = { l: 76, r: 16, t: 16, b: 28 }
  const ys = [...points.map((p) => p.y), ...(ucl ? [ucl] : []), ...(lcl !== null && lcl !== undefined && lcl > 0 ? [lcl] : [])]
  const lo = Math.min(...ys)
  const hi = Math.max(...ys)
  const span = hi - lo || hi || 1
  const yMin = Math.max(0, lo - span * 0.1)
  const yMax = hi + span * 0.1
  const sx = (i: number) => pad.l + (points.length <= 1 ? 0 : (i / (points.length - 1)) * (W - pad.l - pad.r))
  const sy = (v: number) => pad.t + (1 - (v - yMin) / (yMax - yMin || 1)) * (H - pad.t - pad.b)
  const ticks = [0, 0.25, 0.5, 0.75, 1].map((t) => yMin + t * (yMax - yMin))
  const line = points.map((p, i) => `${i ? 'L' : 'M'}${sx(i).toFixed(1)},${sy(p.y).toFixed(1)}`).join(' ')

  const ref = (v: number | null | undefined, name: string, dash: string) =>
    v === null || v === undefined || v < yMin || v > yMax ? null : (
      <g>
        <line x1={pad.l} x2={W - pad.r} y1={sy(v)} y2={sy(v)} stroke="var(--ink-muted)" strokeDasharray={dash} strokeWidth={1} />
        <text x={W - pad.r} y={sy(v) - 4} textAnchor="end" fontSize={11} fill="var(--ink-muted)">{name} {yFormat(v)}</text>
      </g>
    )

  return (
    <div ref={box} className="w-full">
    <svg width={W} height={H} viewBox={`0 0 ${W} ${H}`} role="img" aria-label={label} className="block">
      <title>{label}</title>
      {ticks.map((t, i) => (
        <g key={i}>
          <line x1={pad.l} x2={W - pad.r} y1={sy(t)} y2={sy(t)} stroke="var(--line)" />
          <text x={pad.l - 6} y={sy(t) + 4} textAnchor="end" fontSize={11} fill="var(--ink-muted)">{yFormat(t)}</text>
        </g>
      ))}
      {ref(mean, 'Mean', '4 3')}
      {ref(ucl, 'UCL', '2 3')}
      {ref(lcl, 'LCL', '2 3')}
      <path d={line} fill="none" stroke="var(--primary)" strokeWidth={2} />
      {points.map((p, i) => (
        <circle key={i} cx={sx(i)} cy={sy(p.y)} r={p.flag ? 5 : 3.5} fill={p.flag ? 'var(--danger)' : 'var(--primary)'} stroke="var(--surface)" strokeWidth={1.5}>
          <title>{p.title ?? `${p.x}: ${yFormat(p.y)}`}</title>
        </circle>
      ))}
      {points.map((p, i) =>
        points.length <= 30 || i % Math.ceil(points.length / 20) === 0 ? (
          <text key={`x${i}`} x={sx(i)} y={H - 8} textAnchor="middle" fontSize={11} fill="var(--ink-muted)">{p.x}</text>
        ) : null,
      )}
    </svg>
    </div>
  )
}

/** Minimal sparkline for KPI history. */
export function Sparkline({ values, label }: { values: number[]; label: string }) {
  if (values.length < 2) return null
  const W = 120
  const H = 28
  const lo = Math.min(...values)
  const hi = Math.max(...values)
  const sy = (v: number) => H - 3 - ((v - lo) / (hi - lo || 1)) * (H - 6)
  const d = values.map((v, i) => `${i ? 'L' : 'M'}${((i / (values.length - 1)) * (W - 4) + 2).toFixed(1)},${sy(v).toFixed(1)}`).join(' ')
  return (
    <svg viewBox={`0 0 ${W} ${H}`} className="h-7 w-28" role="img" aria-label={label}>
      <path d={d} fill="none" stroke="var(--primary)" strokeWidth={1.5} />
    </svg>
  )
}

/** One box-plot row: min, q1, median, q3, max on a shared scale. */
export function BoxRow({ min, q1, median, q3, max, scaleMax, label }: { min: number; q1: number; median: number; q3: number; max: number; scaleMax: number; label: string }) {
  const x = (v: number) => `${Math.max(0, Math.min(100, (v / (scaleMax || 1)) * 100))}%`
  return (
    <div role="img" aria-label={label} className="relative h-5 w-full">
      <div className="absolute top-1/2 h-px bg-ink-muted" style={{ left: x(min), width: `calc(${x(max)} - ${x(min)})` }} />
      <div className="absolute top-0.5 h-4 rounded-sm border border-primary bg-primary-soft" style={{ left: x(q1), width: `calc(${x(q3)} - ${x(q1)})` }} />
      <div className="absolute top-0 h-5 w-0.5 bg-primary" style={{ left: x(median) }} />
      <div className="absolute top-1 h-3 w-px bg-ink-muted" style={{ left: x(min) }} />
      <div className="absolute top-1 h-3 w-px bg-ink-muted" style={{ left: x(max) }} />
    </div>
  )
}

export interface YamazumiStation {
  key: string
  label: string
  total: number
  segments: { key: string; label: string; value: number; title?: string }[]
}

/**
 * Yamazumi (stacked station loads): one column per station, one block per task, the station
 * total printed on top and takt as a dashed line. Columns above takt are outlined and marked ▲
 * so the overload does not rely on colour.
 */
export function Yamazumi({ stations, takt, label, format, height = 280 }: { stations: YamazumiStation[]; takt?: number | null; label: string; format: (v: number) => string; height?: number }) {
  const [box, W] = useWidth<HTMLDivElement>()
  const H = height
  const pad = { l: 64, r: 16, t: 22, b: 30 }
  const top = Math.max(1e-9, ...stations.map((s) => s.total), takt ?? 0) * 1.1
  const n = Math.max(1, stations.length)
  const bw = (W - pad.l - pad.r) / n
  const colW = Math.min(96, bw * 0.68)
  const sy = (v: number) => pad.t + (1 - v / top) * (H - pad.t - pad.b)
  const ticks = [0, 0.25, 0.5, 0.75, 1].map((t) => t * top)
  // Neighbouring tasks alternate two tones of the primary, separated by a surface-coloured gap; labels use the surface colour so they read in both themes.
  const shades = ['var(--primary)', 'color-mix(in srgb, var(--primary) 78%, var(--ink))']
  const summary = stations.map((s) => `${s.label} ${format(s.total)}${takt && s.total > takt ? ' (over takt)' : ''}`).join(', ')
  return (
    <div ref={box} className="w-full">
      <svg width={W} height={H} viewBox={`0 0 ${W} ${H}`} role="img" aria-label={`${label}. ${takt ? `Takt ${format(takt)}. ` : ''}${summary}`} className="block">
        <title>{label}</title>
        {ticks.map((t, i) => (
          <g key={i}>
            <line x1={pad.l} x2={W - pad.r} y1={sy(t)} y2={sy(t)} stroke="var(--line)" />
            <text x={pad.l - 6} y={sy(t) + 4} textAnchor="end" fontSize={11} fill="var(--ink-muted)">{format(t)}</text>
          </g>
        ))}
        {stations.map((st, i) => {
          const x = pad.l + i * bw + (bw - colW) / 2
          let acc = 0
          const over = takt !== null && takt !== undefined && st.total > takt + 1e-9
          return (
            <g key={st.key}>
              {st.segments.map((seg, j) => {
                const y1 = sy(acc + seg.value)
                const h = sy(acc) - y1
                acc += seg.value
                return (
                  <g key={seg.key}>
                    <rect x={x} y={y1} width={colW} height={Math.max(0, h)} fill={shades[j % shades.length]} stroke="var(--surface)" strokeWidth={1}>
                      <title>{seg.title ?? `${seg.label}: ${format(seg.value)}`}</title>
                    </rect>
                    {h >= 14 && colW >= 34 ? <text x={x + colW / 2} y={y1 + h / 2 + 4} textAnchor="middle" fontSize={10} fill="var(--surface)">{seg.label}</text> : null}
                  </g>
                )
              })}
              {over ? <rect x={x - 1} y={sy(st.total) - 1} width={colW + 2} height={sy(0) - sy(st.total) + 2} fill="none" stroke="var(--danger)" strokeWidth={2} strokeDasharray="5 3" /> : null}
              <text x={x + colW / 2} y={sy(st.total) - 6} textAnchor="middle" fontSize={11} fontWeight={600} fill={over ? 'var(--danger)' : 'var(--ink)'}>{format(st.total)}{over ? ' ▲' : ''}</text>
              <text x={x + colW / 2} y={H - 10} textAnchor="middle" fontSize={11} fill="var(--ink-secondary)">{st.label}</text>
            </g>
          )
        })}
        {takt ? (
          <g>
            <line x1={pad.l} x2={W - pad.r} y1={sy(takt)} y2={sy(takt)} stroke="var(--warning)" strokeWidth={2} strokeDasharray="7 4" />
            <text x={W - pad.r} y={sy(takt) - 5} textAnchor="end" fontSize={11} fontWeight={600} fill="var(--ink)" stroke="var(--surface)" strokeWidth={4} paintOrder="stroke">Takt {format(takt)}</text>
          </g>
        ) : null}
      </svg>
    </div>
  )
}
