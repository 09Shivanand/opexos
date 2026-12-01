# Paper & pulp (`pulp_paper` v1.2.0)

_Generated from `backend/resources/templates/pulp_paper/1.2.0.json` by `scripts/generate-industry-docs.py` — edit the template, not this page._

Integrated paper mill: fibre line, stock preparation, paper machine, finishing, rewinding, packing and material handling.

Applied on top of the **generic** template: everything below adds to or renames the generic configuration.

- **Regulated industry:** no
- **Methodologies offered first:** `time`, `time_motion`, `work_sampling`, `process`, `smed`, `oee`

## Terminology

| Concept | Singular | Plural |
| --- | --- | --- |
| process.activity | Operation | Operations |
| process.task | Step | Steps |
| batch | Reel | Reels |

## Organisation hierarchy levels

| Code | Name | Placed under | Capturable |
| --- | --- | --- | --- |
| `site` | Site | top level |  |
| `mill` | Mill | site |  |
| `process_area` | Process Area | mill |  |
| `machine` | Machine | mill, process_area |  |
| `machine_section` | Machine Section | machine |  |

## Process hierarchy levels

| Code | Name | Placed under | Capturable |
| --- | --- | --- | --- |
| `process` | Process | top level |  |
| `activity` | Operation | process | yes |
| `task` | Step | activity | yes |

## Classifications

- **Delay reason** (`delay_reason`): Waiting for crane _(waiting)_, Empty spool not ready _(waiting)_, Web break _(delay)_, Tools not at hand _(delay)_, Cores not available _(waiting)_, Quality hold _(delay)_
- **Study type** (`study_type`): Reel change study, Roll handling study, Winder set change study, Machine crew work sampling, Paper machine OEE

## Custom fields

| Entity | Field | Type |
| --- | --- | --- |
| batch | Grade (`grade`) | text |
| batch | Grammage (`grammage_gsm`) | decimal |
| batch | Reel diameter (`reel_diameter_mm`) | integer |
| equipment | Trim width (`trim_width_mm`) | integer |
| batch | Production run (`production_run`) | text |

## KPI definitions

| Code | Name | Formula | Unit | Methodologies | Target / warning / critical |
| --- | --- | --- | --- | --- | --- |
| `reel_change_time` | Reel change time | `cycle_time` | s | time, time_motion | 480 / 600 / 780 |

## Process library

Imported per organization from *Process library → Import from industry library*.

- `FIB` Fibre line and stock preparation *(process)*
  - `FIB-01` Wood handling *(activity)*
  - `FIB-02` Chipping *(activity)*
  - `FIB-03` Pulping *(activity)*
  - `FIB-04` Washing *(activity)*
  - `FIB-05` Screening *(activity)*
  - `FIB-06` Bleaching *(activity)*
  - `FIB-07` Stock preparation *(activity)*
  - `FIB-08` Approach flow *(activity)*
- `PM` Paper machine *(process)*
  - `PM-01` Headbox and forming *(activity)*
  - `PM-02` Pressing *(activity)*
  - `PM-03` Drying *(activity)*
  - `PM-04` Calendering *(activity)*
  - `RC` Reel change *(activity)*
    - `RC-01` Prepare empty spool *(task)*
    - `RC-02` Crane empty spool to reel *(task)*
    - `RC-03` Turn-up and threading *(task)*
    - `RC-04` Transfer full reel to rails *(task)*
    - `RC-05` Crane full reel to unwind stand *(task)*
    - `RC-06` Tag and inspect reel *(task)*
    - `RC-07` Clean reel area *(task)*
- `FIN` Finishing *(process)*
  - `FIN-01` Winding *(activity)*
  - `FIN-02` Winder set change *(activity)*
  - `FIN-03` Slitting *(activity)*
  - `FIN-04` Rewinding *(activity)*
  - `FIN-05` Roll handling *(activity)*
  - `FIN-06` Packing *(activity)*
- `SUP` Support *(process)*
  - `SUP-01` Material movement *(activity)*
  - `SUP-02` Tool retrieval *(activity)*
  - `SUP-03` Maintenance activity *(activity)*
  - `SUP-04` Quality inspection *(activity)*

## AI context

Paper machine reel changes interrupt winding; crane availability and spool preparation are common causes of waiting.

- **Turn-up** — Transferring the paper web onto the new spool.
- **Spool** — Steel shaft the paper is wound onto at the reel.
