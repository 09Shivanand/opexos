# Healthcare (`healthcare` v1.0.0)

_Generated from `backend/resources/templates/healthcare/1.0.0.json` by `scripts/generate-industry-docs.py` — edit the template, not this page._

Hospitals and clinics: patient journeys, service processes and staff time. Studies measure process flow and waiting, never clinical decisions.

Applied on top of the **generic** template: everything below adds to or renames the generic configuration.

- **Regulated industry:** yes — AI may not state safety, GMP/regulatory compliance, product release or medical verdicts; such text is phrased as *potential observation for review*.
- **Methodologies offered first:** `process`, `work_sampling`, `time`

## Terminology

| Concept | Singular | Plural |
| --- | --- | --- |
| org_unit | Department | Departments |
| batch | Clinic session | Clinic sessions |
| operator | Staff member | Staff members |
| cycle | Patient visit | Patient visits |
| element | Step | Steps |
| process.process | Service | Services |
| process.sub_process | Patient journey | Patient journeys |
| process.activity | Activity | Activities |

## Organisation hierarchy levels

| Code | Name | Placed under | Capturable |
| --- | --- | --- | --- |
| `hospital` | Hospital | top level |  |
| `department` | Department | hospital |  |
| `unit` | Unit | department |  |

## Process hierarchy levels

| Code | Name | Placed under | Capturable |
| --- | --- | --- | --- |
| `process` | Service | top level |  |
| `sub_process` | Patient journey | process |  |
| `activity` | Activity | sub_process | yes |

## Classifications

- **Delay reason** (`delay_reason`): Queue at the counter _(waiting)_, Documents missing _(delay)_, Insurance verification _(waiting)_, System slow or down _(delay)_, Staff not available _(waiting)_
- **Study type** (`study_type`): Patient journey study, Registration time study, Staff activity sampling
- **Staff activity** (`sampling_category`): Direct patient interaction _(work)_, Documentation _(documentation)_, Coordination / phone _(communication)_, Walking _(walking)_, Searching for items or records _(searching)_, Waiting _(waiting)_, Idle _(idle)_

## Custom fields

| Entity | Field | Type |
| --- | --- | --- |
| observation | Patient category (`patient_category`) | select: New, Follow-up, Emergency |
| org_unit | Service hours (`service_hours`) | text |

## KPI definitions

| Code | Name | Formula | Unit | Methodologies | Target / warning / critical |
| --- | --- | --- | --- | --- | --- |
| `registration_lead_time` | Registration lead time | `lead_time` | s | process | 600 / 900 / 1500 |
| `patient_waiting_share` | Patient waiting share | `ratio(process_waiting_time, lead_time) * 100` | % | process | 30 / 50 / 70 |

## Process library

Imported per organization from *Process library → Import from industry library*.

- `OPD` Outpatient services *(process)*
  - `OPD-REG` Patient registration *(sub process)*
    - `REG-01` Issue token *(activity)*
    - `REG-02` Wait for registration counter *(activity)*
    - `REG-03` Capture patient details *(activity)*
    - `REG-04` Verify insurance or payment *(activity)*
    - `REG-05` Create file and route to department *(activity)*
  - `OPD-CON` Consultation *(sub process)*
    - `CON-01` Triage and vitals *(activity)*
    - `CON-02` Wait for doctor *(activity)*
    - `CON-03` Doctor consultation *(activity)*

## AI context

Hospital service processes. Describe flow, waiting and handoffs only. Never make clinical, patient-safety or regulatory compliance judgements; phrase anything that touches them as a potential observation for review by the responsible clinical or quality lead.

- **Token** — Queue number issued on arrival.
- **OPD** — Outpatient department.
