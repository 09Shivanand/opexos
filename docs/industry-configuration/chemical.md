# Chemical manufacturing (`chemical` v1.2.0)

_Generated from `backend/resources/templates/chemical/1.2.0.json` by `scripts/generate-industry-docs.py` — edit the template, not this page._

Batch chemical and API manufacturing: charging, reaction, filtration, drying, milling, packing, cleaning and changeover.

Applied on top of the **generic** template: everything below adds to or renames the generic configuration.

- **Regulated industry:** yes — AI may not state safety, GMP/regulatory compliance, product release or medical verdicts; such text is phrased as *potential observation for review*.
- **Methodologies offered first:** `time`, `time_motion`, `work_sampling`, `process`, `smed`, `oee`

## Terminology

| Concept | Singular | Plural |
| --- | --- | --- |
| process.sub_process | Unit operation | Unit operations |
| batch | Batch | Batches |

## Organisation hierarchy levels

| Code | Name | Placed under | Capturable |
| --- | --- | --- | --- |
| `site` | Site | top level |  |
| `plant` | Plant | site |  |
| `department` | Department | plant |  |
| `section` | Section | department |  |

## Process hierarchy levels

| Code | Name | Placed under | Capturable |
| --- | --- | --- | --- |
| `process` | Process | top level |  |
| `sub_process` | Unit operation | process |  |
| `activity` | Activity | sub_process | yes |
| `task` | Task | activity | yes |

## Classifications

- **Delay reason** (`delay_reason`): Waiting for QC result _(waiting)_, Waiting for raw material _(waiting)_, Waiting for operator _(waiting)_, Permit to work pending _(waiting)_, Utilities (steam, nitrogen, cooling) _(delay)_, Equipment fault _(delay)_, Batch record documentation _(delay)_
- **Study type** (`study_type`): Filter change study, Raw material charging study, Batch cycle time study, Changeover and cleaning study, Operator work sampling, QA/QC interaction study, Packing line OEE

## Custom fields

| Entity | Field | Type |
| --- | --- | --- |
| batch | Batch size (`batch_size_kg`) | decimal |
| batch | Reactor (`reactor`) | text |
| equipment | Working volume (`working_volume_l`) | decimal |
| observation | PPE level (`ppe_level`) | select: Standard, Chemical suit, Breathing apparatus |
| batch | Campaign (`campaign`) | text |

## KPI definitions

| Code | Name | Formula | Unit | Methodologies | Target / warning / critical |
| --- | --- | --- | --- | --- | --- |
| `filter_change_time` | Filter change time | `cycle_time` | s | time, time_motion | 2700 / 3300 / 4200 |

## Process library

Imported per organization from *Process library → Import from industry library*.

- `BATCH` Batch manufacturing *(process)*
  - `CHG` Raw material charging *(sub process)*
    - `CHG-01` Verify and dispense raw material *(activity)*
    - `CHG-02` Charge solids *(activity)*
    - `CHG-03` Charge liquids *(activity)*
  - `RXN` Reaction *(sub process)*
    - `RXN-01` Heat up to reaction temperature *(activity)*
    - `RXN-02` Hold and monitor *(activity)*
    - `RXN-03` In-process sampling *(activity)*
  - `FLT` Filtration *(sub process)*
    - `FLT-CHG` Filter change *(activity)*
      - `FLT-CHG-01` Isolate and drain the filter *(task)*
      - `FLT-CHG-02` Open the filter housing *(task)*
      - `FLT-CHG-03` Remove cake and spent cloth *(task)*
      - `FLT-CHG-04` Fetch new filter cloth *(task)*
      - `FLT-CHG-05` Install new filter cloth *(task)*
      - `FLT-CHG-06` Close and pressure test *(task)*
      - `FLT-CHG-07` Record in batch record *(task)*
    - `FLT-RUN` Filtration run *(activity)*
  - `DRY` Drying *(sub process)*
    - `DRY-01` Load dryer *(activity)*
    - `DRY-02` Unload dryer *(activity)*
  - `MIL` Milling *(sub process)*
    - `MIL-01` Mill and sieve *(activity)*
  - `PCK` Packing *(sub process)*
    - `PCK-01` Fill and seal drums *(activity)*
    - `PCK-02` Label and palletise *(activity)*
  - `CLN` Cleaning *(sub process)*
    - `CLN-01` Clean in place *(activity)*
    - `CLN-02` Swab sampling *(activity)*
  - `CHO` Changeover *(sub process)*
    - `CHO-01` Prepare for next product *(activity)*

## AI context

Batch chemical / API plant. Filter changes and cleaning are often on the critical path between batches. QC release waits are a frequent delay.

- **IPC** — In-process control sample.
- **CIP** — Clean in place.
- **Filter cake** — Solids retained on the filter cloth.
