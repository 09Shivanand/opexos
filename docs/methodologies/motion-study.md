# Motion Study (`MOTION_STUDY`)

Records the motions an operator makes — walk, reach, bend, lift, carry, search, handle, inspect, adjust, clean, wait, document, communicate (plus *other*) in the generic template — with duration, frequency, distance and material, to remove wasted movement.

## Capture
- Same capture screen as a time study; the motion category is chosen with one tap per observation (large buttons).
- Extra context: `distance_m`, `material` (the object handled), `location` (workstation, storage, rack). Locations are master data (`/settings/master-data`).

## Categories are configuration
The generic `motion` scheme ships the categories above; industries add or rename their own. The engine uses the *semantic* of each value: `waiting`, `delay`, `walking`, `transport`, `searching` and `idle` are marked as waste in the motion analysis; value-adding time comes from the separate value classification (VA / BVA / NVA).

## Calculations
```text
motion time / share  = Σ duration per category ÷ observed time
frequency            = number of observations per category
distance             = Σ distance_m; per cycle = Σ distance ÷ observed cycles (observer × cycle number)
waiting share        = time with semantics waiting or delay ÷ observed time   (idle reported separately)
```

## Analyses and KPIs
Analyses: `summary`, `motion` (time and distance by category, by element and by operator), `value`, `delays`, `time`, `comparison`.
KPIs: waiting share, walking & transport share, searching share, distance per cycle, value-added share, non-value-added time.

## Recommendations framework
Eliminate, combine, rearrange, simplify, point of use — e.g. the automotive demo moves door presentation line-side to remove a 9 m walk per vehicle.
