/**
 * In-app guides. Short and task-based: what to do, in the order you do it, with the
 * words the screens use. Keep each step to one or two sentences.
 */
export interface Guide {
  id: 'observer' | 'customer' | 'consultant' | 'admin'
  title: string
  audience: string
  sections: { heading: string; steps: string[] }[]
}

export const GUIDES: Guide[] = [
  {
    id: 'observer',
    title: 'Capturing observations',
    audience: 'Observers on the shop floor',
    sections: [
      {
        heading: 'Before you start',
        steps: [
          'Open Studies, choose your study and press Capture. Capture opens only when the study is planned, scheduled or in progress.',
          'Set the context bar once: operator, shift, batch and location. Every observation you record takes these values until you change them.',
          'Agree with the people you observe what you are timing and why. Record operator codes, not opinions.',
        ],
      },
      {
        heading: 'Timing elements',
        steps: [
          'Tap an element to start its clock. Tapping the next element stops the first and starts the next — no separate stop needed between elements.',
          'Stop (or the space bar) ends the running element; Discard (or Esc) throws it away without saving.',
          'Keys on a keyboard: 1–9 start the numbered elements, space stops, Esc discards.',
          'Add a note while the element runs if something unusual happens — "crane busy at the winder" is far more useful later than a long time with no explanation.',
          'Motion and delay tags (walk, wait, search …) can be set while timing; they feed the waste analysis.',
        ],
      },
      {
        heading: 'No network?',
        steps: [
          'Keep going. Observations are kept on the device and listed under "Waiting to upload".',
          'They upload by themselves when the connection is back, or press Upload now. Sending the same observation twice is safe: it is stored once.',
          'Do not clear the browser data on the device before the list is empty.',
        ],
      },
      {
        heading: 'Mistakes',
        steps: [
          'Submitted observations are never edited in place. Open the study’s Observations tab and record a correction: the original stays visible, marked as superseded, with your reason.',
          'Times that do not add up (the device clock and the start/end times disagree) are flagged as suspect for the analyst to review — they are not rejected.',
        ],
      },
    ],
  },
  {
    id: 'customer',
    title: 'Reviewing results',
    audience: 'Customer managers and executives',
    sections: [
      {
        heading: 'What you can see, and when',
        steps: [
          'You see a study’s results from the review stage onwards — after the consultant has checked the data. Earlier work in progress is not shown.',
          'The dashboard summarises studies, findings and actions across your sites; open a study for the detail.',
        ],
      },
      {
        heading: 'Reading the analysis',
        steps: [
          'Every figure traces back to observations: select a number in the Analysis tab to see the observations behind it.',
          'Standard time = observed time × rating + allowance. The table shows each step, so the result can be checked.',
          'Bottlenecks are labelled Measured (from capacity data), Potential (large share or variation) or AI-suggested (not confirmed). Treat them differently.',
          'Estimated opportunities are estimates. Realised benefits appear only after an action is completed and verified with evidence.',
        ],
      },
      {
        heading: 'Findings, AI and reports',
        steps: [
          'A finding links to its evidence: the metrics and observations it rests on. Approved findings have been reviewed by someone other than their author.',
          'Anything drafted by AI is labelled. Nothing AI suggests counts until a person accepts it; in regulated industries AI never gives compliance or release verdicts.',
          'Reports are generated from the same data you see on screen and carry your company branding.',
        ],
      },
    ],
  },
  {
    id: 'consultant',
    title: 'Running a study',
    audience: 'Consultants, industrial engineers and analysts',
    sections: [
      {
        heading: 'Set up',
        steps: [
          'Create the project, then New study: choose the methodology (time study, motion, time & motion, work sampling or process study) and the scope — a process from the library or a process map.',
          'Add the team: at least one observer before the study can start; a reviewer for sign-off.',
          'Check shifts, batches and operators under Master data; observations are assigned to shifts automatically from their time.',
        ],
      },
      {
        heading: 'Collect and analyse',
        steps: [
          'Start data collection; follow progress per observer on the study overview.',
          'Close data collection when the sample is large enough — the Analysis tab shows the sample size each element still needs for the accuracy you set.',
          'Exclude suspect observations with a reason rather than deleting them; the audit trail keeps both.',
        ],
      },
      {
        heading: 'Findings to actions',
        steps: [
          'Write findings from the Findings tab and attach evidence — metrics or observations. Another person approves them.',
          'Turn findings into recommendations, recommendations into actions with an owner and a due date, and verify benefits with evidence once actions are done.',
          'Generate the report from the Reports tab; AI-drafted narrative must be approved before it prints.',
        ],
      },
    ],
  },
  {
    id: 'admin',
    title: 'Setting up the workspace',
    audience: 'Workspace administrators',
    sections: [
      {
        heading: 'First day',
        steps: [
          'Apply your industry template (Industry templates). It brings terminology, classifications, KPIs and a process library — all editable afterwards.',
          'Create the customer organization and its sites and plants (Organizations), then invite people (Users) with the role they need. Observers only need the observer role.',
          'Import operators, equipment and batches from a spreadsheet (Master data) — operators by code; names are optional.',
          'Set your branding and the sign-in and retention rules (Branding, Security & data).',
        ],
      },
      {
        heading: 'Looking after it',
        steps: [
          'The audit log records who did what. Retention removes old records on the schedule you choose.',
          'Export everything at any time from Security & data. Deleting a workspace is done by the platform team on request, after a waiting period.',
        ],
      },
    ],
  },
]

/** The guide that fits where the person is and what they do. */
export function guideFor(pathname: string, roles: string[]): Guide['id'] {
  if (pathname.includes('/capture')) return 'observer'
  if (pathname.includes('/settings/') || pathname.endsWith('/organizations')) return 'admin'
  if (roles.some((r) => ['customer_viewer', 'executive_viewer'].includes(r))) return 'customer'
  if (roles.includes('observer') && roles.length === 1) return 'observer'
  if (roles.includes('tenant_admin')) return 'admin'
  return 'consultant'
}
