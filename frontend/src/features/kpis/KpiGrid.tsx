import type { KpiValue } from '@/lib/domain'
import { formatValue } from '@/lib/labels'
import { formatDateTime } from '@/lib/format'
import { Sparkline } from '@/components/charts/charts'
import { KpiCard } from '@/components/ui/kpi-card'
import { EmptyState } from '@/components/ui/states'
import type { Status } from '@/components/ui/status-indicator'

const STATUS: Record<string, { s: Status; label: string }> = {
  ok: { s: 'healthy', label: 'Within target' },
  warning: { s: 'warning', label: 'Warning threshold reached' },
  critical: { s: 'critical', label: 'Critical threshold reached' },
  no_data: { s: 'inactive', label: 'Not enough data' },
}

function fmt(k: KpiValue, v: number | null) {
  return formatValue(v, k.definition.display_format, k.definition.unit)
}

/** KPI cards: value, thresholds, trend and history; the formula is shown on hover. */
export function KpiGrid({ kpis, empty = 'No KPIs apply to this scope yet.' }: { kpis: KpiValue[] | undefined; empty?: string }) {
  if (!kpis?.length) return <EmptyState title="No KPI values" description={empty} />
  return (
    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
      {kpis.map((k) => {
        const d = k.definition
        const hasThresholds = d.target !== null || d.warning !== null || d.critical !== null
        // "ok" without any target only means a value exists; say so instead of "within target".
        const st = k.status === 'ok' && !hasThresholds ? { s: 'info' as Status, label: 'No target set' } : k.status ? STATUS[k.status] : undefined
        const isDuration = d.display_format === 'duration' || d.unit === 's'
        const [value, unit] = isDuration ? [fmt(k, k.value), undefined] : splitUnit(fmt(k, k.value))
        return (
          <div key={k.definition.code} title={`${k.definition.description ?? ''}\nFormula: ${k.definition.formula}`}>
            <KpiCard
              name={k.definition.name}
              value={value}
              unit={unit}
              target={k.definition.target !== null ? fmt(k, k.definition.target) : undefined}
              trend={k.trend && k.previous !== null ? { direction: k.trend, label: `from ${fmt(k, k.previous)}` } : undefined}
              status={st?.s}
              statusLabel={st?.label}
              footer={
                <div className="flex items-center justify-between gap-2">
                  <span className="text-xs">{k.computed_at ? `Computed ${formatDateTime(k.computed_at)}` : 'Not computed'}</span>
                  <Sparkline values={k.history.map((h) => h.value)} label={`${k.definition.name} history`} />
                </div>
              }
            />
          </div>
        )
      })}
    </div>
  )
}

function splitUnit(s: string): [string, string | undefined] {
  const m = s.match(/^(.*?)\s([a-zA-Z%/]+[a-zA-Z%/ ]*)$/)
  if (!m || !m[1] || !m[2] || /\d/.test(m[2])) return [s, undefined]
  return [m[1], m[2]]
}
