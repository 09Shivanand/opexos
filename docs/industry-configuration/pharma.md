# Pharmaceutical manufacturing (`pharma` v1.2.0)

_Generated from `backend/resources/templates/pharma/1.2.0.json` by `scripts/generate-industry-docs.py` — edit the template, not this page._

Oral solid dosage: dispensing, granulation, blending, compression, coating, packaging, QA/QC, documentation and line clearance.

Applied on top of the **generic** template: everything below adds to or renames the generic configuration.

- **Regulated industry:** yes — AI may not state safety, GMP/regulatory compliance, product release or medical verdicts; such text is phrased as *potential observation for review*.
- **Methodologies offered first:** `time`, `time_motion`, `motion`, `work_sampling`, `process`, `smed`, `oee`

## Terminology

| Concept | Singular | Plural |
| --- | --- | --- |
| process.activity | Operation | Operations |
| process.task | Step | Steps |

## Organisation hierarchy levels

| Code | Name | Placed under | Capturable |
| --- | --- | --- | --- |
| `site` | Site | top level |  |
| `plant` | Plant | site |  |
| `block` | Block | plant |  |
| `room` | Room | block |  |

## Process hierarchy levels

| Code | Name | Placed under | Capturable |
| --- | --- | --- | --- |
| `process` | Process | top level |  |
| `activity` | Operation | process | yes |
| `task` | Step | activity | yes |

## Classifications

- **Delay reason** (`delay_reason`): Waiting for QA release _(waiting)_, Line clearance pending _(waiting)_, Waiting for IPC result _(waiting)_, Documentation / BMR _(delay)_, Change parts not ready _(delay)_, Equipment fault _(delay)_
- **Study type** (`study_type`): Machine setup study, Product changeover study, Line clearance study, Dispensing study, Operator work sampling, Tablet press OEE

## Custom fields

| Entity | Field | Type |
| --- | --- | --- |
| batch | Product (`product`) | text |
| batch | Product strength (`product_strength`) | text |
| batch | Batch size (`batch_size_units`) | integer |
| org_unit | Cleanroom grade (`cleanroom_grade`) | select: A, B, C, D, CNC |
| org_unit | Line (`line`) | text |

## KPI definitions

| Code | Name | Formula | Unit | Methodologies | Target / warning / critical |
| --- | --- | --- | --- | --- | --- |
| `setup_time` | Machine setup time | `cycle_time` | s | time, time_motion | 3600 / 4500 / 5400 |

## Process library

Imported per organization from *Process library → Import from industry library*.

- `OSD` Oral solid dosage manufacturing *(process)*
  - `DSP` Dispensing *(activity)*
    - `DSP-01` Weigh and verify material *(task)*
    - `DSP-02` Label containers *(task)*
  - `GRN` Granulation *(activity)*
  - `BLD` Blending *(activity)*
  - `CMP-SET` Compression machine setup *(activity)*
    - `CMP-SET-01` Line clearance check *(task)*
    - `CMP-SET-02` Collect change parts *(task)*
    - `CMP-SET-03` Fit punches and dies *(task)*
    - `CMP-SET-04` Set weight and hardness *(task)*
    - `CMP-SET-05` First-off sample and IPC *(task)*
    - `CMP-SET-06` QA release to run *(task)*
  - `CMP-RUN` Compression run *(activity)*
  - `COT` Coating *(activity)*
  - `PKG` Packaging *(activity)*
  - `DOC` Batch record documentation *(activity)*
  - `QC` QC testing *(activity)*

## AI context

GMP oral solid dosage plant. Changes to steps that are BVA for regulatory reasons (line clearance, QA release, documentation) need QA agreement; recommendations should say so.

- **BMR** — Batch manufacturing record.
- **IPC** — In-process control.
