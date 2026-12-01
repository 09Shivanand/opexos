import { useQuery } from '@tanstack/react-query'
import { api } from './api'

/** Workspace vocabulary keys (backend Terminology::DEFAULTS). */
export type TermKey =
  | 'org_unit' | 'organization' | 'project' | 'study' | 'observation' | 'element' | 'finding' | 'recommendation' | 'action'
  | 'operator' | 'batch' | 'shift' | 'team' | 'equipment' | 'cycle'
  | 'process.process' | 'process.sub_process' | 'process.activity' | 'process.task' | 'process.step'

interface Term { singular: string; plural: string }

const DEFAULTS: Record<TermKey, [string, string]> = {
  org_unit: ['Org unit', 'Org units'], organization: ['Organization', 'Organizations'], project: ['Project', 'Projects'], study: ['Study', 'Studies'],
  observation: ['Observation', 'Observations'], element: ['Element', 'Elements'], finding: ['Finding', 'Findings'], recommendation: ['Recommendation', 'Recommendations'],
  action: ['Action', 'Actions'], operator: ['Operator', 'Operators'], batch: ['Batch', 'Batches'], shift: ['Shift', 'Shifts'], team: ['Team', 'Teams'],
  equipment: ['Equipment', 'Equipment'], cycle: ['Cycle', 'Cycles'], 'process.process': ['Process', 'Processes'], 'process.sub_process': ['Sub-process', 'Sub-processes'],
  'process.activity': ['Activity', 'Activities'], 'process.task': ['Task', 'Tasks'], 'process.step': ['Step', 'Steps'],
}

/** Pure lookup, exported for tests. */
export function term(map: Partial<Record<string, Term>> | undefined, key: TermKey, opts: { plural?: boolean; lower?: boolean } = {}): string {
  const t = map?.[key]
  const word = opts.plural ? (t?.plural ?? DEFAULTS[key][1]) : (t?.singular ?? DEFAULTS[key][0])
  return opts.lower ? word.charAt(0).toLowerCase() + word.slice(1) : word
}

/**
 * The workspace's own words for domain nouns ("Batch" is "Clinic session" in a hospital).
 * Industry templates set them; administrators can change them. Falls back to defaults while loading.
 */
export function useTerms() {
  const { data } = useQuery({
    queryKey: ['terminology'],
    queryFn: async () => (await api.get<Record<string, Term>>('/terminology')).data,
    staleTime: 10 * 60_000,
  })
  return (key: TermKey, opts?: { plural?: boolean; lower?: boolean }) => term(data, key, opts)
}
