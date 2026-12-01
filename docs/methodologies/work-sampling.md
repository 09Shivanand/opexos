# Work Sampling (`WORK_SAMPLING`)

Estimates how people (or equipment) spend their time from many instantaneous snapshots instead of continuous timing.

## Planning
A **sampling plan** sets the observation window, the average interval (`sampling_interval_seconds`) and whether moments are randomised (recommended, avoids rhythm bias). The server generates the slots with a stored seed, so the schedule is reproducible. Slots whose time has passed are shown as *missed*; the capture screen only offers due slots, while an offline device that recorded a slot on time can still upload it later (the slot then counts as captured).

## Capture
One tap per snapshot: the observer picks the activity category (`sampling_category` scheme — working, walking, waiting, searching, talking, documenting, idle in the generic template) for the person observed; operator, team, shift and location are optional context.

## Calculations
```text
p (share of category)   = count ÷ samples, with a Wilson score interval at the chosen confidence
productive              = semantics work / value_added / business_value_added / handling
support                 = documentation, communication, inspection, setup, cleaning, walking, transport
waiting                 = waiting, delay          idle = idle          other = anything else
utilisation             = productive + support
required samples        n = z² · p(1−p) ÷ e²     (e = absolute error, default ±5 points)
```
Shares are always reported with their interval and sample size; the UI shows the interval as a whisker and how many more snapshots are needed.

## Analyses and KPIs
Analyses: `summary`, `sampling`, `comparison`. KPIs: working share, productive %, support %, idle %, waiting %, sampled utilisation.

## Demo
Scenario B (pharma, Tablet Compression Activity Study): two 8-hour windows of randomised snapshots; waiting for IPC results and QA clearance shows up as about a fifth of sampled time and is written up as a *potential observation for review*.
