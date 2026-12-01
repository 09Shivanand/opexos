# 06 — Process Builder

**Status:** 🔴 Not started · **Depends on:** 05 · **Spec:** §14, §16–18, §24

## Goal
Consultants map what is being studied — process, sub-process, activity, task and step, in the customer's words — quickly. Studies scope to a part of that map, and observations attach to its activities.

## Work packages

### 06.1 Process levels and nodes
**`process_level_types`:** same shape and rules as `org_level_types`. Seeded by templates (05) or from a generic set: Process › Sub-process › Activity › Task › Step.

**`process_nodes`** (tenant, RLS, soft deletes), same tree mechanics as `org_units`:
- **Tree:** parent_id, level_type_id, materialised path, depth, sort_order; move with subtree, cycle and level-rule checks.
- **Ownership:** organization_id nullable (null = workspace library); `org_unit_id` nullable (where the work happens).
- **Identity:** code, name, description.
- **Classification defaults:** `default_value_class_value_id` nullable, `default_observation_type_value_id` nullable.
- **Standards:** `standard_time_ms` nullable (a published standard to compare against). Phase 08 can propose it; a human adopts it.
- **Other:** `custom_fields`, `template_node_key` (provenance), status.

Reuse, don't copy:
- Extract the shared tree logic (path rewrite, cycle check, level fit) from `CreateOrgUnit` / `UpdateOrgUnit` into `app/Support/Tree/`.
- Both modules use it. Existing org-unit tests must stay green.

### 06.2 Library import
`ImportProcessLibrary` action:
- Copies a subtree from the applied template's process library into an organization's process map.
- Optionally attaches it to an org unit.
- Codes and names are preserved; `template_node_key` keeps provenance.
- The user picks the nodes to import (checkbox tree) and resolves code conflicts (skip / rename).

### 06.3 Study scope
- Migration: FK for `studies.process_node_id`.
- A study's capture list is the subtree under its scope node, filtered to levels marked capturable. `process_level_types.capturable`, default true for activity, task and step.
- A study may add study-local elements without changing the shared map: `study_elements` (study_id, name, process_node_id nullable, sort_order). These are for one-off elements observers discover in the field. A consultant can later promote them into the process map.

### 06.4 Screens
- **Process map page per organization:**
  - house tree component (level name on the teal rail);
  - side panel with defaults and standard time;
  - "Import from library";
  - search;
  - drag-free move dialog (keyboard-accessible).
- **Study wizard Scope step:** pick org unit, then process node from a tree picker. Preview the capturable elements.
- **Generalise the frontend tree.** Move `features/organizations/HierarchyTree.tsx` to `components/tree/` as a generic component; both org units and processes use it. No duplicated tree code.

## Permissions
`processes.view|manage`. Consultants and Project Managers manage; observers view.

## Tests
- Tree operations, through the shared Support/Tree tests.
- Library import, including conflict handling.
- Study capture list is scoped correctly.
- Study-local elements can be promoted.
- Terminology appears in process level names.
- Isolation suite extended.
- Playwright: import the paper "Reel change" library subtree and scope a study to it.

## Acceptance criteria
- [ ] Each demo workspace has a process map imported from its template.
- [ ] Demo studies are scoped to it:
  - Paper — Reel Handling › Reel change.
  - Chemical — Filtration › Filter change.
  - Pharma — Compression › Machine setup.
  - Automotive — Trim Line 1 › Station 05 operations.
