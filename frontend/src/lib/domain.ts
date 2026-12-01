// Study Engine resource shapes (mirror backend Http/Resources and analysis payloads).

export type MethodKey = 'time' | 'motion' | 'time_motion' | 'work_sampling' | 'process' | 'smed' | 'line_balancing' | 'oee'

export const STUDY_STATUSES = [
  'draft', 'planned', 'scheduled', 'in_progress', 'data_collection_complete', 'analysis', 'review', 'report_generation', 'completed', 'archived',
] as const
export type StudyStatus = (typeof STUDY_STATUSES)[number] | 'cancelled'

export const STUDY_ROLES = ['project_manager', 'lead', 'industrial_engineer', 'observer', 'analyst', 'sme', 'customer_representative', 'reviewer', 'approver'] as const
export type StudyRole = (typeof STUDY_ROLES)[number]

export interface Methodology {
  key: string
  status: 'live' | 'planned'
  code: string
  name: string
  category: string
  description: string
  industries?: string[]
  process_types?: string[]
  capture?: { modes: string[]; fields: string[] }
  analyses?: string[]
  kpis?: string[]
  settings?: string[]
  report_template?: string
}

export interface Ref {
  id: string
  code?: string | null
  name: string
}

export interface Project {
  id: string
  organization_id: string
  organization?: Ref
  code: string
  name: string
  objective: string | null
  scope: string | null
  primary_org_unit_id: string | null
  primary_org_unit?: { id: string; name: string } | null
  manager_id: string | null
  manager?: { id: string; name: string } | null
  status: 'draft' | 'active' | 'on_hold' | 'completed' | 'cancelled'
  starts_on: string | null
  ends_on: string | null
  studies_count?: number
  active_studies_count?: number
  created_at: string
}

export interface StudyMember {
  id: string
  user_id: string
  name: string | null
  role: StudyRole
}

export interface Study {
  id: string
  project_id: string
  project?: { id: string; code: string; name: string; status: string }
  organization_id: string
  code: string
  name: string
  method: MethodKey
  method_info: { key: MethodKey; code: string; name: string; analyses: string[]; capture_modes: string[]; report_template?: string | null } | null
  org_unit_id: string
  org_unit?: { id: string; code: string; name: string }
  process_node_id: string | null
  process_node?: { id: string; code: string; name: string } | null
  objective: string | null
  scope: string | null
  methodology: string | null
  planned_observation_count: number
  captured_observation_count: number | null
  progress: number | null
  status: StudyStatus
  starts_on: string | null
  ends_on: string | null
  completed_at: string | null
  settings: Record<string, unknown>
  members?: StudyMember[]
  batches?: { id: string; batch_no: string; product: string | null; status: string }[]
  my_role: StudyRole | null
  results_visible: boolean
  created_at: string
  updated_at: string
}

/** A capturable element: process node, study element or process-map step. */
export interface CaptureElement {
  key: string
  process_node_id: string | null
  study_element_id: string | null
  process_map_step_id?: string | null
  code: string | null
  name: string
  level: string
  path: string[]
  step_type?: string | null
  lane?: string | null
  default_value_class_value_id: string | null
  standard_time_ms: number | null
}

export interface ElementRef {
  key: string
  code: string | null
  name: string
  lane?: string | null
  step_type?: string | null
}

export interface ClassificationValue {
  id: string
  code: string
  label: string
  semantic: string | null
  color: string | null
  active: boolean
  sort_order: number
}

export interface ClassificationScheme {
  id: string
  code: string
  name: string
  applies_to: string
  is_multi: boolean
  active: boolean
  values: ClassificationValue[]
}

export interface Observation {
  id: string
  study_id: string
  observer: { id: string; name: string } | null
  element: { code: string | null; name: string; type?: string } | null
  case_ref: string | null
  operator: { id: string; code: string; display_name: string | null } | null
  shift: { id: string; code: string; name: string } | null
  batch: { id: string; batch_no: string } | null
  location: { id: string; code: string; name: string } | null
  distance_m: number | null
  material: string | null
  cycle_no: number | null
  started_at: string
  ended_at: string | null
  duration_ms: number
  performance_rating: number | null
  notes: string | null
  classifications?: { id: string; scheme_id: string; value_id: string; source: string; label: string | null; review_status: string | null }[]
  status: 'draft' | 'submitted' | 'superseded' | 'voided'
  supersedes_id: string | null
  correction_reason: string | null
  voided_reason: string | null
  data_quality: 'ok' | 'suspect' | 'excluded'
  data_quality_reason: string | null
}

export interface KpiValue {
  definition: {
    id: string
    code: string
    name: string
    description: string | null
    unit: string | null
    formula: string
    direction: 'lower_is_better' | 'higher_is_better' | 'target'
    target: number | null
    warning: number | null
    critical: number | null
    display_format: string
    methodologies: string[]
  }
  value: number | null
  status: 'ok' | 'warning' | 'critical' | 'no_data' | null
  variance: number | null
  previous: number | null
  trend: 'up' | 'down' | 'flat' | null
  computed_at: string | null
  history: { value: number; computed_at: string }[]
}

export interface Opportunity {
  id: string
  finding_id: string
  title: string
  method: 'labour' | 'capacity' | 'time' | 'custom'
  inputs: Record<string, number>
  estimated_value: number | null
  value_unit: string | null
  currency: string | null
  basis: string
  status: 'estimated' | 'targeted' | 'withdrawn'
  label: string
}

export interface Can {
  [action: string]: boolean
}

export interface Finding {
  id: string
  organization_id: string
  project_id: string
  study_id: string
  study?: { id: string; code: string; name: string }
  title: string
  description: string
  category: { id: string; code: string; label: string } | null
  severity: { id: string; code: string; label: string; semantic: string | null } | null
  category_value_id: string | null
  severity_value_id: string | null
  root_cause: string | null
  root_cause_status: 'not_started' | 'hypothesis' | 'investigating' | 'confirmed'
  confidence: 'low' | 'medium' | 'high' | null
  opportunities?: Opportunity[]
  author?: { id: string; name: string } | null
  status: 'draft' | 'in_review' | 'approved' | 'rejected' | 'closed'
  origin: 'human' | 'ai'
  submitted_at: string | null
  reviewed_by?: { id: string; name: string } | null
  reviewed_at: string | null
  review_note: string | null
  evidence_count?: number
  evidence?: { id: string; type: 'metric' | 'observation' | 'attachment' | 'note'; reference_id: string | null; metric_key: string | null; snapshot: Record<string, unknown> | null; note: string | null; created_at: string }[]
  recommendations?: Recommendation[]
  can: Can | null
  created_at: string
}

export interface Recommendation {
  id: string
  finding_id: string
  finding?: { id: string; title: string; study_id: string; project_id: string }
  title: string
  rationale: string
  expected_impact: string | null
  effort: 'S' | 'M' | 'L' | null
  priority: number
  risk: 'low' | 'medium' | 'high' | null
  category: { id: string; code: string; label: string } | null
  ai_generated: boolean
  human_approved: boolean
  status: 'proposed' | 'accepted' | 'rejected' | 'approved' | 'implemented' | 'withdrawn'
  origin: 'human' | 'ai'
  confidence: string | null
  assumptions: string[] | null
  actions_count?: number | null
  actions?: Action[]
  can: Can | null
  created_at: string
}

export const ACTION_STATUSES = ['open', 'assigned', 'in_progress', 'blocked', 'completed', 'validated', 'closed', 'cancelled'] as const
export type ActionStatus = (typeof ACTION_STATUSES)[number]

export interface Action {
  id: string
  recommendation_id: string
  recommendation?: { id: string; title: string; finding_id: string; project_id: string | null }
  title: string
  description: string | null
  owner: { id: string | null; name: string | null } | null
  due_on: string | null
  status: ActionStatus
  priority: number
  blocked_reason: string | null
  closed_at: string | null
  overdue: boolean
  days_overdue: number
  validation_note: string | null
  completed_at: string | null
  verified_at: string | null
  benefits?: Benefit[]
  can: Can | null
  created_at: string
}

export interface Benefit {
  id: string
  description: string
  baseline: number | null
  target: number | null
  realised: number | null
  unit: string | null
  annual_value: number | null
  currency: string | null
  has_evidence: boolean
  verified: boolean
}

export interface ActionComment {
  id: string
  kind: string
  body: string | null
  user?: { id: string; name: string } | null
  file: { id: string; name: string } | null
  created_at: string
}

export interface ReportRun {
  id: string
  template: { id: string; code: string; name: string }
  scope_type: 'study' | 'project'
  scope_id: string
  format: 'pdf' | 'xlsx' | 'csv'
  status: 'queued' | 'running' | 'done' | 'failed'
  error: string | null
  file_name: string | null
  size_bytes: number | null
  ai_sections: string[] | null
  requested_by: { id: string; name: string } | null
  created_at: string
  finished_at: string | null
}

export interface ReportTemplate {
  id: string
  code: string
  name: string
  description: string | null
  scope: 'study' | 'project'
  sections: { type: string }[]
  active: boolean
}

export interface StudyPattern {
  id: string
  detector: string
  title: string
  statement: string
  figures: Record<string, number | string | null>
  evidence_refs: { type: string; ref: string; label?: string }[]
  score: number
  status: 'open' | 'dismissed' | 'used'
  finding_id: string | null
  ai: { explanation: string | null; hypotheses: string[]; ai_interaction_id: string | null; label: string } | null
  detected_at: string
}

export interface ProcessMapGraph {
  id: string
  organization_id: string
  study_id: string | null
  name: string
  description: string | null
  version: number
  status: 'draft' | 'published' | 'archived'
  lanes: { id: string; key: string; name: string; kind: string; sort_order: number }[]
  steps: {
    id: string
    key: string
    lane_id: string | null
    lane: string | null
    type: ProcessStepType
    code: string | null
    name: string
    description: string | null
    planned_duration_s: number | null
    sort_order: number
    x: number
    y: number
    timed: boolean
  }[]
  flows: { id: string; from: string; to: string; label: string | null; kind: 'normal' | 'rework' | 'loop' | 'exception' }[]
}

export const PROCESS_STEP_TYPES = ['start', 'end', 'activity', 'decision', 'handoff', 'wait', 'approval', 'rework', 'loop'] as const
export type ProcessStepType = (typeof PROCESS_STEP_TYPES)[number]

export interface SamplingPlan {
  id: string
  interval_seconds: number
  randomised: boolean
  window_start: string
  window_end: string
  categories_scheme_id: string | null
  counts: { due: number; captured: number; missed: number }
  next_slot: { id: string; planned_at: string } | null
  slots: { id: string; planned_at: string; status: 'due' | 'captured' | 'missed'; observation_id: string | null }[]
}

export interface MasterRecord {
  id: string
  organization_id: string
  code?: string
  name?: string
  [key: string]: unknown
}

/** Analysis payloads are large and methodology-specific; views read them structurally. */
export type Analysis = Record<string, unknown> & { kind: string; observation_count?: number }
