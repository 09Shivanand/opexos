# Automotive / discrete manufacturing (`automotive` v1.2.0)

_Generated from `backend/resources/templates/automotive/1.2.0.json` by `scripts/generate-industry-docs.py` — edit the template, not this page._

Vehicle plant: press shop, body shop, paint shop, assembly and inspection with station-level operations and elements.

Applied on top of the **generic** template: everything below adds to or renames the generic configuration.

- **Regulated industry:** no
- **Methodologies offered first:** `time`, `motion`, `time_motion`, `work_sampling`, `process`, `line_balancing`, `smed`, `oee`

## Terminology

| Concept | Singular | Plural |
| --- | --- | --- |
| process.activity | Operation | Operations |
| process.task | Element | Elements |
| batch | Production lot | Production lots |

## Organisation hierarchy levels

| Code | Name | Placed under | Capturable |
| --- | --- | --- | --- |
| `plant` | Plant | top level |  |
| `shop` | Shop | plant |  |
| `line` | Line | shop |  |
| `station` | Station | line |  |

## Process hierarchy levels

| Code | Name | Placed under | Capturable |
| --- | --- | --- | --- |
| `process` | Process | top level |  |
| `activity` | Operation | process | yes |
| `task` | Element | activity | yes |

## Classifications

- **Delay reason** (`delay_reason`): Waiting for line-side parts _(waiting)_, Andon stop _(delay)_, Quality hold _(delay)_, Tool fault _(delay)_, Starved by upstream station _(waiting)_
- **Study type** (`study_type`): Station cycle study, Line balance study, Die change (SMED) study, Team work sampling, Press line OEE

## Custom fields

| Entity | Field | Type |
| --- | --- | --- |
| batch | Model (`model`) | text |
| batch | Variant (`variant`) | text |
| org_unit | Takt time (`takt_time_s`) | decimal |
| observation | Vehicle variant (`vehicle_variant`) | select: Base, Mid, Top |

## KPI definitions

| Code | Name | Formula | Unit | Methodologies | Target / warning / critical |
| --- | --- | --- | --- | --- | --- |
| `station_cycle_time` | Station cycle time | `cycle_time` | s | time, time_motion | 60 / 66 / 72 |

## Process library

Imported per organization from *Process library → Import from industry library*.

- `PRS` Press shop *(process)*
  - `PRS-DC` Die change *(activity)*
  - `PRS-RUN` Stamping run *(activity)*
- `BDY` Body shop *(process)*
  - `BDY-01` Body-in-white welding *(activity)*
- `PNT` Paint shop *(process)*
  - `PNT-01` Surface preparation *(activity)*
- `ASM` Trim and final assembly *(process)*
  - `T1-05` Door fitment (station 05) *(activity)*
    - `T1-05-01` Walk to rack and pick door *(task)*
    - `T1-05-02` Position door on hinges *(task)*
    - `T1-05-03` Fit hinge bolts *(task)*
    - `T1-05-04` Torque bolts *(task)*
    - `T1-05-05` Check gap and flush *(task)*
  - `T1-06` Wiring harness (station 06) *(activity)*
    - `T1-06-01` Pick harness from kit *(task)*
    - `T1-06-02` Route harness *(task)*
    - `T1-06-03` Connect and clip *(task)*
- `INS` Final inspection *(process)*
  - `INS-01` Final vehicle check *(activity)*

## AI context

Paced assembly line. Station cycle time must stay under takt. Walking and reaching for parts are classic waste; point-of-use presentation and kitting are typical countermeasures.

- **Takt** — Available time divided by customer demand.
- **Andon** — Signal to stop the line for a problem.
