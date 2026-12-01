import type { MethodKey } from '@/lib/domain'

/* eslint-disable @typescript-eslint/no-explicit-any */
type A = Record<string, any>

/** Metric keys a finding can cite, built from the study's computed analyses. */
export function metricSuggestions(method: MethodKey, analyses: Record<string, A | undefined>): { key: string; label: string }[] {
  const out: { key: string; label: string }[] = []
  const name = (e: A) => `${e.code ? `${e.code} ` : ''}${e.name}`
  for (const e of analyses.time?.elements ?? []) {
    const ref = e.element.code ?? e.element.key
    out.push({ key: `time:elements[${ref}].stats.mean_s`, label: `Mean time — ${name(e.element)}` })
    out.push({ key: `time:elements[${ref}].stats.cv`, label: `Variation (CV) — ${name(e.element)}` })
    out.push({ key: `time:elements[${ref}].standard_time.standard_s`, label: `Standard time — ${name(e.element)}` })
  }
  if (analyses.cycle?.stats) {
    out.push({ key: 'cycle:stats.mean_s', label: 'Mean cycle time' }, { key: 'cycle:stats.cv', label: 'Cycle-time variation (CV)' })
  }
  for (const r of analyses.delays?.reasons ?? []) out.push({ key: `delays:reasons[${r.code}].time_s`, label: `Time lost — ${r.label}` })
  if (analyses.value?.split) out.push({ key: 'value:split.nva.share', label: 'Non-value-adding share' })
  if (analyses.motion) {
    out.push({ key: 'motion:waiting_share', label: 'Waiting share' }, { key: 'motion:walking_share', label: 'Walking share' })
    if (analyses.motion.distance_per_cycle_m) out.push({ key: 'motion:distance_per_cycle_m', label: 'Distance per cycle' })
  }
  if (method === 'work_sampling' && analyses.sampling) {
    for (const g of ['productive', 'support', 'waiting', 'idle']) out.push({ key: `sampling:shares.${g}.p`, label: `${g.charAt(0).toUpperCase()}${g.slice(1)} share` })
    out.push({ key: 'sampling:utilisation.p', label: 'Utilisation' })
  }
  if (method === 'process' && analyses.process?.applicable !== false && analyses.process) {
    out.push(
      { key: 'process:lead_time_s.mean', label: 'Mean lead time' }, { key: 'process:waiting_time_s.mean', label: 'Mean waiting time' },
      { key: 'process:processing_time_s.mean', label: 'Mean processing time' }, { key: 'process:handoffs.mean', label: 'Handoffs per case' },
      { key: 'process:rework.mean', label: 'Rework per case' }, { key: 'process:efficiency', label: 'Process efficiency' },
    )
    for (const st of analyses.process.steps ?? []) out.push({ key: `process:steps[${st.element.code ?? st.element.key}].mean_s`, label: `Mean time — ${name(st.element)}` })
  }
  const smed = analyses.smed
  if (method === 'smed' && smed?.applicable && smed.changeovers > 0) {
    out.push(
      { key: 'smed:changeover_stats.mean_s', label: 'Mean changeover time' }, { key: 'smed:current.internal_s', label: 'Internal (machine-stopped) time per changeover' },
      { key: 'smed:current.external_s', label: 'External time per changeover' }, { key: 'smed:proposed.internal_s', label: 'Internal time with the SMED plan' },
      { key: 'smed:internal_reduction_share', label: 'Planned internal time reduction' },
    )
    if (smed.annual?.hours_freed_per_year !== null && smed.annual?.hours_freed_per_year !== undefined) out.push({ key: 'smed:annual.hours_freed_per_year', label: 'Machine hours freed per year' })
    for (const e of smed.elements ?? []) out.push({ key: `smed:elements[${e.code ?? e.key}].per_changeover_s`, label: `Time per changeover — ${name(e)}` })
  }
  const line = analyses['line-balance']
  if (method === 'line_balancing' && line?.applicable) {
    if (line.takt_s !== null) out.push({ key: 'line-balance:takt_s', label: 'Takt time' }, { key: 'line-balance:min_stations', label: 'Theoretical minimum stations' })
    if (line.current?.cycle_time_s !== null && line.current?.cycle_time_s !== undefined) {
      out.push({ key: 'line-balance:current.cycle_time_s', label: 'Line cycle time (largest station load)' }, { key: 'line-balance:current.efficiency', label: 'Balance efficiency' })
    }
    for (const st of line.stations ?? []) out.push({ key: `line-balance:stations[${st.code}].load_s`, label: `Station load — ${st.code} ${st.name}` })
  }
  const oee = analyses.oee
  if (method === 'oee' && oee?.applicable) {
    for (const [k, l] of [['oee', 'OEE'], ['availability', 'Availability'], ['performance', 'Performance'], ['quality', 'Quality rate']] as const) {
      if (oee[k] !== null && oee[k] !== undefined) out.push({ key: `oee:${k}`, label: l })
    }
    if (oee.losses) {
      for (const [k, l] of [['breakdowns_s', 'Breakdown time'], ['setups_s', 'Setup time'], ['minor_stops_s', 'Minor stop time'], ['reduced_speed_s', 'Reduced speed loss'], ['defects_s', 'Defect loss']] as const) out.push({ key: `oee:losses.${k}`, label: l })
    }
    if (oee.reliability?.breakdowns) out.push({ key: 'oee:reliability.mttr_s', label: 'MTTR' }, { key: 'oee:reliability.mtbf_s', label: 'MTBF' })
    for (const r of (oee.stop_reasons ?? []).slice(0, 8)) if (r.value_id) out.push({ key: `oee:stop_reasons[${r.label}].time_s`, label: `Stop time — ${r.label}` })
  }
  return out
}
