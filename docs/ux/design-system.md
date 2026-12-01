# OpExOS Design System

Source of truth: `frontend/src/styles/globals.css` (tokens) and `frontend/src/components/ui` (components). Nobody — person or AI session — invents new colours, radii or type sizes in feature code; add a token here first.

## 1. Character
Precise, industrial, trustworthy, information-dense. Border-first surfaces, restrained radius, no gradients, glass, neon or decorative motion. Every chart and number answers an operational question.

**Signature element:** the configured hierarchy is always shown in the customer's own vocabulary — tree rows carry their level name on a teal rail (`Mill › Machine › Machine Section`, `Plant › Shop › Line › Station`). It makes the product's industry neutrality visible. Teal is otherwise reserved for intelligence/AI features.

## 2. Tokens
### Colour (semantic — components use these, never hex)
| Token | Light | Dark | Use |
| --- | --- | --- | --- |
| `canvas` | #F8FAFC | #0B1220 | App background |
| `surface` | #FFFFFF | #111A2C | Cards, tables, panels |
| `surface-sunken` | #F1F5F9 | #0D1526 | Table headers, hover, skeletons |
| `line` / `line-strong` | #E2E8F0 / #CBD5E1 | #22304A / #33425F | Borders / input borders |
| `ink` | #0F172A | #E2E8F0 | Primary text |
| `ink-secondary` | #475569 | #A6B3C7 | Secondary text |
| `ink-muted` | #64748B | #8090A8 | Metadata, hints |
| `primary` | #1E3A6E (deep navy) | #6F93DB | Primary actions, links, active nav, chart series |
| `primary-strong` | #142A52 | #A9C0EE | Hover/pressed, strong emphasis |
| `primary-soft` / `primary-ink` | #EDF2FA / #1B3566 | #17243F / #B6C9F0 | Selected rows and tabs, badges |
| `intel` | #0F766E | #2FB5A8 | AI & configuration cues — sparingly |
| `success` / `warning` / `danger` / `info` | #15803D / #B45309 / #B91C1C / #2557A7 | lifted for contrast | **Semantic meaning only** (green, amber, red, blue) |

Tokens live in `frontend/src/styles/globals.css`; customer branding overrides the token values, never component classes. Dark mode is a deliberate palette (slate surfaces, lifted accents), not an inversion. Theme preference: light, dark or system; stored per browser.

### Typography — Inter (self-hosted variable font)
| Role | Token | Size / line | Weight |
| --- | --- | --- | --- |
| Display (KPI values) | `text-display` | 32/40 | 600 |
| H1 page title | `text-2xl` | 24/32 | 600, tight tracking |
| H2 section | `text-xl` / `text-lg` | 20/28, 16/24 | 600 |
| Body | `text-base` | 14/22 | 400 |
| Small / table meta | `text-sm` | 13/20 | 400–500 |
| Caption | `text-xs` | 12/18 | 400 |

Numbers that are compared (KPIs, durations, counts, table numerics) use tabular figures (`.tabular`, automatic in tables). Sentence case everywhere; no all-caps labels.

### Spacing, radius, elevation
4 px rhythm (Tailwind scale). Radius: 4 (`sm`) small controls · 6 (`md`) buttons/inputs · 8 (`lg`) cards/tables · 12 (`xl`) dialogs. Pill shape only for badges. Borders define structure; shadows only on overlays (menus, dialogs, toasts).

## 3. Layout
Every workspace page lives under `/{workspace-slug}/…` (e.g. `/demo-paper/studies`). Desktop: collapsible left rail (240 / 64 px) grouped as Dashboard · Studies · Improvement · Configuration · Workspace settings, plus a sticky top bar (workspace name, demo-data badge, account menu with theme switch). Below `lg` the rail becomes a drawer.

**Capture screens** are tablet-first: element buttons at least 56 px high (`touch-target`), one tap starts the next element and closes the previous one, keyboard shortcuts 1–9 for elements and Space to stop, the running timer always visible, and an offline queue with an "n waiting to upload" counter. Nothing on the capture screen needs a dropdown during timing.

## 4. Components (`src/components/ui`)
Button (primary, secondary, ghost, danger, link; loading state) · Input, Textarea, native Select · Field (label, hint, error, ARIA wiring) · Badge · StatusIndicator (icon + text, never colour alone) · Card / CardHeader · PageHeader with breadcrumbs · Dialog (modal and drawer) · ConfirmDialog (verb-named confirm button) · DropdownMenu · DataTable (server sorting, debounced search, pagination, column visibility, sticky header, row actions, numeric alignment, empty/loading/error states) · KpiCard · Skeleton, LoadingState, EmptyState, ErrorState (with request reference), FormError · Toast · Tabs (arrow-key navigation) · SimpleTable (client-side, captioned) · Stat / StatGrid / Note / DescriptionList · status badges for studies, findings, recommendations and actions · AiBadge (every AI item is labelled until a person reviews it) · pickers (organization, org unit, user, classification).

**Charts** (`src/components/charts`, dependency-free SVG): BarList (with confidence whiskers — used for Pareto and work-sampling shares), StackedBar (value split, lead-time breakdown), RunChart (individuals chart with mean and control limits, rendered at real pixel width), Sparkline (KPI history), BoxRow. Each chart has an accessible name and prints its values; colour never carries meaning alone. Bottlenecks are always labelled *Measured*, *Potential* or *AI-suggested*; opportunities always say *Estimated opportunity — not a realised saving*.

## 5. KPI cards
Name → value + unit (display size, tabular) → target, variance, trend (icon + words + screen-reader direction) → status (icon + label). Example: *Average cycle time · 12.4 min · Target: 10.0 min · +2.4 min · ↑ 8.2% · Warning*.

## 6. Writing
Plain verbs, sentence case, buttons say what happens ("Add unit", "Suspend workspace"), the toast repeats the verb ("Winder Section added"). Errors say what happened and what to do; empty states invite the next action. Never "Submit", never "OK".

## 7. Accessibility checklist (WCAG 2.1 AA)
Visible focus ring on everything focusable · skip link · semantic landmarks, table captions, `aria-sort` · hierarchy uses `tree`/`treeitem` with keyboard expand/collapse · form fields wired to hints and errors · contrast ≥ 4.5:1 for text in both themes · `prefers-reduced-motion` respected · status never by colour alone.

**Automated check.** `frontend/e2e/a11y.spec.ts` runs axe (WCAG 2.0/2.1 A and AA rules) on 30 screens — sign-in,
dashboards, lists, every study tab, capture, process map, settings and administration — in the light and the
dark theme. Any serious or critical violation fails CI; the full result per screen is attached to the report.
Set `A11Y_REPORT=<file>` to also write every violation (any impact) as JSON lines. Status at 2026-10-06:
no violations of any impact.

Fixed by that pass: muted text raised to `#5b6a80` (4.34 → 5.0:1 on sunken surfaces); in-text links are
underlined, not colour-only; the horizontally scrolling lifecycle stepper is focusable; the process-map canvas
is a labelled `group`, not an image with focusable children.

**Keyboard.** Capture works without a pointer (covered by `study-lifecycle.spec.ts`): Tab to an element and
Enter starts it, number keys 1–9 tap elements, Space stops, Esc discards. Space keeps its normal meaning on
every other control (tags, rating, next case). On the process map, Tab moves between steps, Enter selects,
arrow keys move the selected step along its lane (←/→) or between lanes (↑/↓); Shift moves further.
