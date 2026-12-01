import type { ActionStatus, StudyRole, StudyStatus } from './domain'

export type Tone = 'neutral' | 'primary' | 'intel' | 'success' | 'warning' | 'danger'

export const STUDY_STATUS: Record<StudyStatus, { label: string; tone: Tone; hint: string }> = {
  draft: { label: 'Draft', tone: 'neutral', hint: 'Being set up; not visible to observers yet.' },
  planned: { label: 'Planned', tone: 'neutral', hint: 'Scope and team agreed; capture can be rehearsed.' },
  scheduled: { label: 'Scheduled', tone: 'primary', hint: 'Dates and team confirmed.' },
  in_progress: { label: 'In progress', tone: 'primary', hint: 'Observers are capturing data.' },
  data_collection_complete: { label: 'Data collection complete', tone: 'intel', hint: 'Capture closed; ready for analysis.' },
  analysis: { label: 'Analysis', tone: 'intel', hint: 'Analysts are working on the results.' },
  review: { label: 'Review', tone: 'warning', hint: 'Results are with the reviewer and visible to the customer.' },
  report_generation: { label: 'Report generation', tone: 'warning', hint: 'Signed-off results are being reported.' },
  completed: { label: 'Completed', tone: 'success', hint: 'Signed off.' },
  archived: { label: 'Archived', tone: 'neutral', hint: 'Kept for reference; read-only.' },
  cancelled: { label: 'Cancelled', tone: 'danger', hint: 'Stopped before completion.' },
}

/** The main forward path a study takes; shown as a stepper. */
export const STUDY_PATH: StudyStatus[] = ['draft', 'planned', 'scheduled', 'in_progress', 'data_collection_complete', 'analysis', 'review', 'report_generation', 'completed', 'archived']

/** Allowed moves (mirror of the server's Study::TRANSITIONS; the server decides). */
export const STUDY_TRANSITIONS: Record<StudyStatus, StudyStatus[]> = {
  draft: ['planned', 'cancelled'],
  planned: ['draft', 'scheduled', 'in_progress', 'cancelled'],
  scheduled: ['planned', 'in_progress', 'cancelled'],
  in_progress: ['data_collection_complete', 'cancelled'],
  data_collection_complete: ['analysis', 'in_progress'],
  analysis: ['review', 'in_progress'],
  review: ['report_generation', 'analysis'],
  report_generation: ['completed', 'review'],
  completed: ['archived', 'review'],
  archived: ['completed'],
  cancelled: [],
}

export function transitionLabel(from: StudyStatus, to: StudyStatus): string {
  const back = STUDY_PATH.indexOf(to) < STUDY_PATH.indexOf(from)
  const verbs: Partial<Record<StudyStatus, string>> = {
    planned: back ? 'Back to planning' : 'Mark as planned',
    draft: 'Back to draft',
    scheduled: 'Schedule',
    in_progress: back ? 'Reopen capture' : 'Start data collection',
    data_collection_complete: 'Close data collection',
    analysis: back ? 'Back to analysis' : 'Start analysis',
    review: back ? 'Reopen review' : 'Send for review',
    report_generation: 'Approve results',
    completed: back ? 'Restore' : 'Sign off',
    archived: 'Archive',
    cancelled: 'Cancel study',
  }
  return verbs[to] ?? STUDY_STATUS[to].label
}

export const ROLE_LABEL: Record<StudyRole, string> = {
  project_manager: 'Project manager',
  lead: 'Study lead',
  industrial_engineer: 'Industrial engineer',
  observer: 'Observer',
  analyst: 'Analyst',
  sme: 'Subject-matter expert',
  customer_representative: 'Customer representative',
  reviewer: 'Reviewer',
  approver: 'Approver',
}

export const ACTION_STATUS: Record<ActionStatus, { label: string; tone: Tone }> = {
  open: { label: 'Open', tone: 'neutral' },
  assigned: { label: 'Assigned', tone: 'primary' },
  in_progress: { label: 'In progress', tone: 'primary' },
  blocked: { label: 'Blocked', tone: 'danger' },
  completed: { label: 'Completed', tone: 'intel' },
  validated: { label: 'Validated', tone: 'success' },
  closed: { label: 'Closed', tone: 'neutral' },
  cancelled: { label: 'Cancelled', tone: 'neutral' },
}

export const ACTION_TRANSITIONS: Record<ActionStatus, ActionStatus[]> = {
  open: ['assigned', 'in_progress', 'blocked', 'completed', 'cancelled'],
  assigned: ['open', 'in_progress', 'blocked', 'completed', 'cancelled'],
  in_progress: ['assigned', 'blocked', 'completed', 'cancelled'],
  blocked: ['assigned', 'in_progress', 'cancelled'],
  completed: ['in_progress'],
  validated: ['closed'],
  closed: [],
  cancelled: ['open'],
}

export const FINDING_STATUS: Record<string, { label: string; tone: Tone }> = {
  draft: { label: 'Draft', tone: 'neutral' },
  in_review: { label: 'In review', tone: 'warning' },
  approved: { label: 'Approved', tone: 'success' },
  rejected: { label: 'Rejected', tone: 'danger' },
  closed: { label: 'Closed', tone: 'neutral' },
}

export const RECOMMENDATION_STATUS: Record<string, { label: string; tone: Tone }> = {
  proposed: { label: 'AI proposal — needs review', tone: 'intel' },
  accepted: { label: 'Accepted — awaiting approval', tone: 'warning' },
  approved: { label: 'Approved', tone: 'success' },
  implemented: { label: 'Implemented', tone: 'success' },
  rejected: { label: 'Rejected', tone: 'danger' },
  withdrawn: { label: 'Withdrawn', tone: 'neutral' },
}

export const ROOT_CAUSE_STATUS: Record<string, string> = {
  not_started: 'Not started',
  hypothesis: 'Hypothesis',
  investigating: 'Investigating',
  confirmed: 'Confirmed',
}

export const PRIORITY_LABEL: Record<number, string> = { 1: 'Critical', 2: 'High', 3: 'Medium', 4: 'Low' }

export function severityTone(semantic: string | null | undefined): Tone {
  return semantic === 'critical' ? 'danger' : semantic === 'high' ? 'warning' : semantic === 'medium' ? 'primary' : 'neutral'
}

export const ANALYSIS_LABEL: Record<string, { label: string; description: string }> = {
  summary: { label: 'Summary', description: 'Headline figures for the study.' },
  time: { label: 'Time', description: 'Element statistics, normal and standard time.' },
  cycle: { label: 'Cycles', description: 'Cycle times in sequence with control limits and element contribution.' },
  value: { label: 'Value', description: 'Value-adding, business-value-adding and non-value-adding time.' },
  motion: { label: 'Motion', description: 'Time by motion category, walking and distance.' },
  delays: { label: 'Delays', description: 'Recorded delay reasons, frequency and time lost.' },
  comparison: { label: 'Comparison', description: 'Differences between operators, shifts, batches or locations.' },
  'sample-size': { label: 'Sample size', description: 'Whether enough observations were captured.' },
  sampling: { label: 'Work sampling', description: 'Activity shares with confidence intervals.' },
  process: { label: 'Process', description: 'Lead time, processing, waiting, handoffs and rework per case.' },
  bottleneck: { label: 'Bottlenecks', description: 'Measured, potential and AI-suggested bottlenecks.' },
  smed: { label: 'Changeover', description: 'Time per changeover, internal (machine stopped) versus external work, and the SMED plan.' },
  'line-balance': { label: 'Line balance', description: 'Takt, station loads, the bottleneck and a proposed balance against takt.' },
  oee: { label: 'OEE', description: 'Availability × performance × quality, the six big losses, stop reasons and reliability.' },
}

export const METHOD_ICON_HINT: Record<string, string> = {
  time: 'Stopwatch timing of elements over repeated cycles',
  motion: 'Classify movements, walking and handling',
  time_motion: 'Timing plus motion classification in one pass',
  work_sampling: 'Random snapshots of activity over a period',
  process: 'Follow cases through a swimlane process map',
  smed: 'Time real changeovers and plan internal → external',
  line_balancing: 'Load stations against takt and rebalance',
  oee: 'Follow equipment states and counts for OEE',
}

/** "2 min 05 s", "48.3 s", "1 h 12 min" — readable on the shop floor. */
export function formatSeconds(seconds: number | null | undefined, digits = 1): string {
  if (seconds === null || seconds === undefined || Number.isNaN(seconds)) return '—'
  const s = Math.abs(seconds)
  const sign = seconds < 0 ? '−' : ''
  if (s < 60) return `${sign}${s.toFixed(s < 10 ? Math.max(digits, 1) : digits).replace(/\.0+$/, '')} s`
  if (s < 3600) {
    const m = Math.floor(s / 60)
    const r = Math.round(s - m * 60)
    return r === 60 ? `${sign}${m + 1} min` : `${sign}${m} min ${String(r).padStart(2, '0')} s`
  }
  const h = Math.floor(s / 3600)
  const m = Math.round((s - h * 3600) / 60)
  return `${sign}${h} h ${m} min`
}

/** Stopwatch display: 0:42.3, 12:04.0, 1:02:03 */
export function formatClock(ms: number): string {
  const total = Math.max(0, ms) / 1000
  const h = Math.floor(total / 3600)
  const m = Math.floor((total % 3600) / 60)
  const s = total % 60
  if (h > 0) return `${h}:${String(m).padStart(2, '0')}:${String(Math.floor(s)).padStart(2, '0')}`
  return `${m}:${s.toFixed(1).padStart(4, '0')}`
}

export function formatPct(p: number | null | undefined, digits = 1): string {
  if (p === null || p === undefined || Number.isNaN(p)) return '—'
  return `${(p * 100).toFixed(digits)} %`
}

export function formatValue(value: number | null | undefined, format = 'number:1', unit?: string | null): string {
  if (value === null || value === undefined) return '—'
  if (format === 'duration' || unit === 's') return formatSeconds(value)
  const digits = Number(format.split(':')[1] ?? 1)
  const n = new Intl.NumberFormat('en', { maximumFractionDigits: Number.isFinite(digits) ? digits : 1, minimumFractionDigits: 0 }).format(value)
  return unit && unit !== '%' ? `${n} ${unit}` : unit === '%' ? `${n} %` : n
}

export function formatMoney(value: number | null | undefined, currency?: string | null): string {
  if (value === null || value === undefined) return '—'
  if (!currency) return new Intl.NumberFormat('en', { maximumFractionDigits: 0 }).format(value)
  try {
    return new Intl.NumberFormat('en', { style: 'currency', currency, maximumFractionDigits: 0 }).format(value)
  } catch {
    return `${value} ${currency}`
  }
}

export function humanize(code: string | null | undefined): string {
  if (!code) return '—'
  return code.replace(/[_-]+/g, ' ').replace(/^\w/, (c) => c.toUpperCase())
}
