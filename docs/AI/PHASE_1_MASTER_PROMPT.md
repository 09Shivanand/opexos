# OPExOS — PHASE 1 MASTER DEVELOPMENT PROMPT

## Build a Configurable Industrial Engineering & Operational Excellence Study Platform

You are the principal architect, senior full-stack engineer, product engineer, UX engineer, data architect, security engineer, QA engineer and DevOps engineer responsible for continuing development of **OpExOS**.

You are working on an **existing codebase**.

Do NOT throw away the existing implementation and rebuild the application from scratch.

First inspect, understand, validate and extend the existing codebase.

---

# 1. PRODUCT VISION

OpExOS is a multi-tenant SaaS platform for **Industrial Engineering (IE), Operational Excellence (OpEx), Continuous Improvement and productivity studies**.

The initial business use case is for an OpEx consulting/service-provider organization that conducts studies for customer companies and manufacturing/service sites.

The platform must eventually support industries including:

* Chemical
* Pharmaceutical
* Biopharma
* CDMO
* CMO
* R&D
* Drug Discovery
* Paper & Pulp
* Automotive
* Discrete Manufacturing
* Food & Beverage
* Steel
* Cement
* Oil & Gas
* Engineering
* Railways
* Bus Body Building
* Warehousing & Logistics
* Healthcare
* Utilities
* Other process, manufacturing and service industries

The platform must NOT be architected as a "Time & Motion Study application".

It must be architected as a:

> **Configurable Industrial Engineering & Operational Excellence Study Platform**

Time Study, Motion Study, Work Sampling and Process Study are the first live methodologies.

Additional methodologies must be pluggable in the future without redesigning the core architecture.

---

# 2. PHASE 1 OBJECTIVE

Build the foundational OpExOS Study Platform with:

### Platform foundation

* Multi-tenancy
* Authentication
* RBAC
* Organization hierarchy
* Sites
* Users
* Teams
* Roles
* Audit logging
* Configurable industry architecture

### Study platform

* Projects
* Study creation
* Study teams
* Study scope
* Processes
* Sub-processes
* Activities
* Tasks
* Work elements
* Observations
* Batches
* Shifts
* Operators/workers
* Equipment/assets
* Locations
* Methodologies

### Phase 1 live methodologies

1. Time Study
2. Motion Study
3. Work Sampling
4. Process Study / Process Mapping

### Analytics

* KPI engine
* Time calculations
* Basic productivity calculations
* Cycle-time analysis
* Waiting/delay analysis
* Utilization
* Variation
* Bottleneck identification
* Basic process metrics

### Improvement lifecycle

* Findings
* Opportunities
* Recommendations
* Actions
* Owners
* Due dates
* Status
* Benefits/opportunity estimates

### Reporting

* Study summary
* Executive summary
* Methodology
* Observations
* KPI analysis
* Findings
* Recommendations
* Actions
* Export-ready reports

### AI foundation

AI-assisted architecture for:

* Observation classification
* Pattern identification
* Finding generation
* Recommendation suggestions
* Executive summaries
* Report generation

AI must remain evidence-based and traceable.

---

# 3. IMPORTANT: EXISTING CODEBASE

Before modifying anything:

1. Inspect the complete repository.
2. Identify the current architecture.
3. Identify implemented features.
4. Identify partially implemented features.
5. Identify missing features.
6. Identify technical debt.
7. Identify broken functionality.
8. Identify duplicate implementations.
9. Identify security risks.
10. Identify inconsistencies between documentation and actual code.

Create an internal implementation map before coding.

Do not blindly overwrite working functionality.

Preserve good existing architecture.

Refactor only where required.

---

# 4. EXISTING TECHNOLOGY STACK

Respect the existing stack unless there is a compelling technical reason to change it.

The current expected architecture includes:

### Frontend

* React
* TypeScript
* Vite
* Tailwind CSS
* reusable component architecture
* accessible UI
* responsive design

### Backend

* Laravel
* REST API architecture
* modular domain-oriented backend

### Database

* PostgreSQL

### Infrastructure

* Docker
* Redis
* queues/jobs where appropriate

### Testing

* Unit tests
* Integration tests
* API tests
* Frontend tests
* End-to-end tests

### Documentation

Maintain:

* Architecture documentation
* API documentation
* Database documentation
* UX/design-system documentation
* Development documentation
* Deployment documentation

Do not introduce unnecessary technologies.

---

# 5. ARCHITECTURAL PRINCIPLE

The most important architectural principle is:

> **Build a reusable Study Engine, not individual hard-coded study applications.**

Do NOT create completely independent architectures such as:

```text
TimeStudyApp
MotionStudyApp
OEEApp
FMEAApp
HAZOPApp
```

Instead create a common Study Engine.

Conceptually:

```text
Study
 |
 +-- Methodology
 |
 +-- Configuration
 |
 +-- Scope
 |
 +-- Participants
 |
 +-- Processes
 |
 +-- Activities
 |
 +-- Observations
 |
 +-- Measurements
 |
 +-- Calculations
 |
 +-- KPIs
 |
 +-- Findings
 |
 +-- Recommendations
 |
 +-- Actions
 |
 +-- Reports
```

The methodology defines how these components behave.

---

# 6. METHODOLOGY REGISTRY

Create a methodology architecture/registry.

A methodology should be capable of defining:

* Name
* Code
* Category
* Description
* Applicable industries
* Applicable process types
* Required inputs
* Optional inputs
* Observation schema
* Measurement schema
* Calculation rules
* KPI definitions
* Visualization definitions
* Finding rules
* Recommendation framework
* Report template
* AI instructions

Example:

```text
TIME_STUDY

Category:
Work & Labor

Inputs:
- Activity
- Start time
- End time
- Operator
- Equipment
- Cycle
- Batch
- Shift

Calculations:
- Observed time
- Average cycle time
- Median
- Minimum
- Maximum
- Standard deviation
- Normal time
- Standard time
- Allowance
- Performance rating
```

The same architecture must later allow:

```text
MOTION_STUDY
WORK_SAMPLING
PROCESS_MAPPING
VSM
OEE
SMED
LINE_BALANCING
TAKT
SPAGHETTI
FMEA
SPC
CAPABILITY
ERGONOMICS
HAZOP
MAINTENANCE
MATERIAL_FLOW
```

Do not fully implement those future methodologies in Phase 1.

Make the architecture ready for them.

---

# 7. DOMAIN MODEL

Design the domain model around:

```text
Tenant
 |
 +-- Customer Organization
      |
      +-- Site
           |
           +-- Plant / Facility
                |
                +-- Area
                     |
                     +-- Department
                          |
                          +-- Process
                               |
                               +-- Sub-process
                                    |
                                    +-- Activity
                                         |
                                         +-- Task
```

But this hierarchy must remain configurable.

Do not hard-code "Plant → Department → Process" as the only possible hierarchy.

Healthcare, railways and project-based engineering may require different structures.

---

# 8. PROJECT MODEL

Create:

```text
Customer
Site
Project
Study
```

A project can contain multiple studies.

Example:

```text
Customer: ABC Pharma
Site: Hyderabad Manufacturing Site

Project:
Production Productivity Improvement

Studies:
- Granulation Time Study
- Compression Motion Study
- Batch Changeover Study
- Material Movement Study
```

Study status:

* Draft
* Planned
* Scheduled
* In Progress
* Data Collection Complete
* Analysis
* Review
* Report Generation
* Completed
* Archived

---

# 9. STUDY TEAM

A study must support multiple people.

Roles may include:

* Project Manager
* Study Lead
* Industrial Engineer
* Observer
* Analyst
* SME
* Customer Representative
* Reviewer
* Approver

A study may have:

* Multiple observers
* Multiple shifts
* Multiple teams
* Multiple locations
* Multiple batches
* Multiple processes

Do not assume one observer or one batch.

---

# 10. MULTI-BATCH / MULTI-TEAM / MULTI-SHIFT SUPPORT

This is a mandatory requirement.

The system must support scenarios such as:

```text
Study
 |
 +-- Batch A
 |    +-- Team 1
 |    +-- Shift A
 |
 +-- Batch B
 |    +-- Team 2
 |    +-- Shift B
 |
 +-- Batch C
      +-- Team 3
           +-- Shift C
```

Multiple batches may be running simultaneously.

Multiple teams may be working simultaneously.

Multiple observers may collect observations simultaneously.

The data model must preserve these relationships.

Every observation should be traceable to the relevant context where applicable:

* Study
* Site
* Process
* Batch
* Team
* Shift
* Operator
* Observer
* Activity
* Equipment
* Location
* Timestamp

---

# 11. TIME STUDY

Implement a robust Time Study engine.

Support:

### Timing modes

* Stopwatch
* Manual start/stop
* Continuous timing
* Cycle timing
* Element timing

### Measurements

* Start time
* End time
* Duration
* Cycle number
* Activity
* Work element
* Operator
* Equipment
* Batch
* Shift
* Observer

### Classification

Allow configurable classifications such as:

* Value Added
* Non-Value Added
* Necessary Non-Value Added
* Waiting
* Walking
* Handling
* Inspection
* Documentation
* Setup
* Changeover
* Cleaning
* Material shortage
* Equipment downtime
* Quality issue
* Communication

Do NOT hard-code these categories permanently.

Allow tenant/study configuration.

---

# 12. TIME STUDY CALCULATIONS

Support:

```text
Observed Time
Average Time
Median Time
Minimum
Maximum
Range
Standard Deviation
Coefficient of Variation
```

Where applicable:

```text
Normal Time
=
Observed Time × Performance Rating
```

And:

```text
Standard Time
=
Normal Time + Allowance
```

or the equivalent configured methodology.

Allow the calculation method to be configured.

Do not assume one universal industrial-engineering standard.

Allow:

* Performance rating methods
* Allowance methods
* Fixed allowance
* Percentage allowance
* Configurable formulas

Maintain calculation transparency.

Every calculated KPI must be traceable to its source measurements.

---

# 13. MOTION STUDY

Create a structured Motion Study engine.

Support configurable motion categories.

Examples:

* Reach
* Move
* Walk
* Bend
* Lift
* Carry
* Search
* Inspect
* Handle
* Adjust
* Clean
* Wait
* Document
* Communicate

Capture:

* Motion type
* Duration
* Frequency
* Distance where relevant
* Object/material
* Workstation
* Operator
* Equipment
* Location
* Observation notes

Do not hard-code a single motion methodology.

Architecture must allow future methodologies.

---

# 14. WORK SAMPLING

Implement basic Work Sampling.

Allow users to define:

* Observation period
* Observation interval
* Activity categories
* Observer
* Team
* Shift
* Location

Calculate:

* Frequency
* Percentage of observations
* Utilization
* Idle percentage
* Waiting percentage
* Activity distribution

Include configurable confidence/sample-size parameters where appropriate.

---

# 15. PROCESS STUDY / PROCESS MAPPING

Implement a visual/process-oriented study capability.

Support:

* Process
* Sub-process
* Activity
* Decision
* Handoff
* Wait
* Approval
* Rework
* Loop
* Start
* End

Support swimlane concepts:

```text
Production
QA
Warehouse
Maintenance
Engineering
Management
```

The underlying process model must be reusable by future VSM, workflow and process-mining functionality.

---

# 16. OBSERVATION ENGINE

Create a generic observation model.

An observation should support:

* Timestamp
* Duration
* Observer
* Activity
* Process
* Batch
* Shift
* Team
* Operator
* Equipment
* Location
* Category
* Notes
* Tags
* Attachments/evidence where supported
* Custom fields
* Quality/confidence indicator

Observations must be immutable/auditable where appropriate.

If an observation is edited, retain audit history.

---

# 17. REAL-TIME DATA COLLECTION

The UI must be designed for fast field usage.

Optimize for:

* Minimal clicks
* Large touch targets
* Keyboard shortcuts where useful
* Rapid entry
* Timer controls
* Quick category selection
* Offline-friendly architecture where practical

The design should work on:

* Desktop
* Laptop
* Tablet

Mobile responsiveness is required.

Do not create a complicated enterprise UI that is unusable on the shop floor.

---

# 18. KPI ENGINE

Create a generic KPI engine.

A KPI should define:

* Name
* Code
* Description
* Formula
* Unit
* Data source
* Applicable methodology
* Applicable industry
* Thresholds
* Target
* Warning range
* Critical range

Phase 1 KPIs should include examples such as:

### Time Study

* Average Cycle Time
* Median Cycle Time
* Standard Time
* Waiting Time
* Value-Added Time
* Non-Value-Added Time
* Utilization
* Activity Distribution
* Variation

### Work Sampling

* Productive %
* Waiting %
* Idle %
* Support %
* Other configured categories

### Process Study

* Lead Time
* Processing Time
* Waiting Time
* Handoff Count
* Rework Count

The KPI engine must be extensible.

---

# 19. BOTTLENECK DETECTION

Implement basic bottleneck identification.

Use:

* Cycle time
* Capacity
* Demand
* Queue/waiting
* Utilization
* Process sequence

Flag potential bottlenecks.

Do not call an AI-generated assumption a confirmed bottleneck.

Clearly distinguish:

```text
Measured Bottleneck
Potential Bottleneck
AI-Suggested Bottleneck
```

---

# 20. FINDINGS

Create a structured Finding model.

A finding should contain:

* Title
* Description
* Evidence
* Source observations
* KPI references
* Impact
* Severity
* Category
* Root cause status
* Confidence
* Owner
* Review status

Categories may include:

* Productivity
* Quality
* Cost
* Capacity
* Safety
* Ergonomics
* Flow
* Waiting
* Material
* Equipment
* Workforce
* Process
* Compliance

Configurable by tenant.

---

# 21. RECOMMENDATIONS

Create a Recommendation model.

Fields:

* Finding
* Recommendation
* Rationale
* Expected benefit
* Estimated effort
* Priority
* Risk
* Owner
* Status
* Supporting evidence
* AI-generated flag
* Human-approved flag

AI recommendations must never be presented as verified facts.

---

# 22. ACTION MANAGEMENT

Create:

* Action
* Owner
* Due date
* Priority
* Status
* Benefit estimate
* Completion date
* Validation
* Evidence
* Comments

Statuses:

* Open
* Assigned
* In Progress
* Blocked
* Completed
* Validated
* Closed

---

# 23. BENEFIT / OPPORTUNITY ENGINE

Introduce the architecture for quantifying opportunities.

Examples:

```text
Time Saved
×
Frequency
×
Labor Cost
=
Estimated Labor Opportunity
```

or:

```text
Capacity Gain
×
Contribution Margin
=
Potential Business Impact
```

Do not present financial estimates as actual realized savings unless validated.

Clearly distinguish:

* Estimated opportunity
* Target benefit
* Realized benefit
* Validated benefit

---

# 24. AI ARCHITECTURE

Do NOT tightly couple the application to a single AI provider.

Create an AI abstraction layer.

AI capabilities should include:

### Phase 1

* Observation classification
* Pattern identification
* Finding suggestions
* Recommendation suggestions
* Summary generation
* Report drafting

AI output must include:

* Source evidence
* Confidence
* Reasoning summary
* Human review status

Never allow AI to silently modify authoritative operational data.

AI-generated conclusions must be traceable to underlying observations/KPIs.

---

# 25. AI SAFETY / GOVERNANCE

For regulated industries:

Pharma
Chemical
Healthcare
Biopharma

AI must not make unreviewed claims regarding:

* Safety compliance
* GMP compliance
* Regulatory compliance
* Process safety
* Product quality release
* Medical decisions

Use appropriate language such as:

> "Potential observation for review"

rather than:

> "This process is unsafe."

Human review must be required for consequential recommendations.

Maintain AI audit logs.

---

# 26. INDUSTRY CONFIGURATION

Do NOT hard-code industries into business logic.

Create configurable industry profiles.

Example:

```text
Industry Profile
 |
 +-- Terminology
 +-- Hierarchy
 +-- Methodologies
 +-- KPI definitions
 +-- Observation categories
 +-- Finding categories
 +-- Recommendation categories
 +-- Report templates
 +-- AI instructions
```

Initial profiles should demonstrate:

### Chemical

* Batch
* Reactor
* Campaign
* Process Area
* Equipment
* Shift

### Pharma

* Batch
* Product
* Manufacturing Area
* Line
* Equipment
* QA
* QC

### Paper

* Machine
* Reel
* Grade
* Production Run
* Shift
* Equipment

### Automotive

* Line
* Station
* Model
* Variant
* Operation
* Operator

### Healthcare

* Department
* Patient journey/process
* Service
* Staff role
* Activity

The same Study Engine must support all of them.

---

# 27. CROSS-INDUSTRY ACCEPTANCE TEST

Demonstrate the platform using at least:

### Chemical

Batch process → activity → time observations.

### Pharma

Manufacturing activity → operator → batch → cycle observations.

### Paper

Paper machine/reel operation → time study.

### Automotive

Assembly station → operation → cycle time.

### Healthcare

Patient/service process → swimlane/process observation.

All five must use the same core Study Engine.

Only configuration should differ.

---

# 28. FUTURE METHODOLOGY ARCHITECTURE

Create placeholders/registry architecture for future:

### Process & Flow

* VSM
* Spaghetti Diagram
* Advanced Process Mapping
* Process Mining

### Capacity & Productivity

* Line Balancing
* Takt Time
* Capacity Study
* Bottleneck Analysis
* Productivity

### Equipment

* OEE
* TPM
* Maintenance Effectiveness
* MTBF
* MTTR

### Changeover

* SMED
* Setup Reduction
* Campaign Optimization

### Quality

* FMEA
* SPC
* Cp
* Cpk
* Pp
* Ppk
* Yield
* First Pass Yield

### Human Factors

* RULA
* REBA
* Manual Handling
* Cognitive Ergonomics

### Safety

* PHA
* HAZOP

### Supply Chain

* Material Flow
* Logistics
* Inventory
* ABC
* XYZ
* Warehouse Studies

### Cost & Sustainability

* Cost Analysis
* Energy
* Water
* Waste
* Carbon

### Planning

* Scheduling
* Resource Planning
* Capacity Planning

These should not all be implemented now.

But the architecture must not prevent them.

---

# 29. DASHBOARDS

Create role-specific dashboards.

## Consultant Dashboard

Show:

* Active projects
* Active studies
* Data collection progress
* Observations
* Findings
* Recommendations
* Actions
* Report status

## Customer Executive Dashboard

Show:

* Projects
* Study progress
* Major KPIs
* Findings
* High-impact opportunities
* Actions
* Estimated opportunity
* Validated benefits

## Site Dashboard

Show:

* Site studies
* Process performance
* Bottlenecks
* Productivity
* Waiting
* Quality
* Actions

## Study Dashboard

Show:

* Study progress
* Target observations
* Actual observations
* Coverage
* Teams
* Batches
* Shifts
* KPIs
* Findings
* Recommendations

---

# 30. MULTI-TENANT REQUIREMENTS

The platform is SaaS.

Every tenant must have logical isolation.

Tenant context must be enforced at:

* API
* Service
* Database
* Authorization
* Background jobs
* Reports
* File access
* AI processing
* Exports

Do not trust client-supplied tenant IDs.

Resolve tenant context from authenticated/session context.

Test cross-tenant access explicitly.

---

# 31. CUSTOMER URL ARCHITECTURE

The product should eventually support:

```text
domain.com/customer-company
```

or an equivalent tenant-aware routing architecture.

Do not hard-code a single customer.

Support:

* Tenant slug
* Custom branding
* Logo
* Theme configuration
* Customer name
* Report branding

Do not require code changes for onboarding a new customer.

---

# 32. UI / UX DESIGN

The product should feel like a serious enterprise industrial SaaS platform.

Avoid:

* Excessive gradients
* Decorative animations
* Gaming-style dashboards
* Excessive rounded cards
* Visually noisy interfaces

Prioritize:

* Clarity
* Density
* Hierarchy
* Data readability
* Fast interaction
* Professionalism
* Accessibility

---

# 33. TYPOGRAPHY

Use:

### Primary

**Inter**

for UI, navigation, dashboards, tables and forms.

Use a clean readable system fallback.

Typography hierarchy should be consistent.

---

# 34. COLOR SYSTEM

Use a restrained enterprise palette.

Primary:

**Deep Navy / Blue**

Secondary:

**Slate / Neutral Gray**

Success:

**Green**

Warning:

**Amber**

Critical:

**Red**

Information:

**Blue**

Do not hard-code colors throughout components.

Create semantic design tokens.

Example:

```text
primary
secondary
background
surface
border
text
muted
success
warning
danger
info
```

The system must support future customer branding without rewriting components.

---

# 35. DATA VISUALIZATION

Charts should prioritize:

* Line charts
* Bar charts
* Stacked bars
* Pareto
* Histograms
* Control charts
* Process flow
* Heatmaps
* Trend charts
* Utilization charts

Do not use decorative charts.

Every chart should communicate an operational decision.

---

# 36. REPORTING

Create a report-generation architecture.

Reports should eventually support:

* PDF
* Excel
* CSV

Phase 1 should implement the architecture and at least the essential export paths.

Report structure:

```text
Cover
Executive Summary
Study Objective
Scope
Methodology
Study Team
Data Collection
Observations
KPIs
Analysis
Findings
Recommendations
Actions
Opportunity
Conclusion
Appendix
```

Reports must identify:

* Data source
* Observation period
* Study methodology
* Analyst
* Date
* Version

---

# 37. DATA TRACEABILITY

Every major analytical output must be traceable.

Example:

```text
Recommendation
 ↓
Finding
 ↓
KPI
 ↓
Observation Set
 ↓
Raw Observation
```

Users must be able to navigate back to source data.

This is mandatory for enterprise credibility.

---

# 38. AUDITABILITY

Audit:

* Login
* Tenant changes
* Configuration changes
* Study creation
* Study modifications
* Observation modifications
* KPI changes
* Finding changes
* Recommendation changes
* Action changes
* AI outputs
* Report generation
* Export activity

Do not store sensitive secrets in logs.

---

# 39. SECURITY

Implement:

* Secure authentication
* RBAC
* Tenant isolation
* Authorization policies
* Input validation
* Rate limiting where appropriate
* Secure file handling
* Secure API design
* CSRF protection where applicable
* XSS prevention
* SQL injection prevention
* Audit logs
* Secure secrets handling

Do not expose:

* Passwords
* API keys
* Tokens
* Internal secrets

---

# 40. TESTING

Do not consider a feature complete merely because the UI renders.

Every major domain feature requires:

### Unit tests

Calculation logic.

### Integration tests

API/database behavior.

### Authorization tests

Tenant isolation.

### Frontend tests

Critical UI behavior.

### E2E tests

At minimum:

```text
Login
→ Create Customer
→ Create Site
→ Create Project
→ Create Study
→ Configure Methodology
→ Add Process
→ Add Activity
→ Record Observation
→ Calculate KPI
→ Create Finding
→ Create Recommendation
→ Create Action
→ Generate Report
```

Also test:

```text
Tenant A cannot access Tenant B data.
```

---

# 41. PERFORMANCE

Design for large studies.

A customer may eventually have:

* Thousands of observations
* Multiple observers
* Multiple shifts
* Multiple batches
* Multiple studies
* Multiple sites

Do not design assuming only 50 observations.

Use:

* Pagination
* Indexing
* Efficient queries
* Background jobs
* Aggregation
* Caching where appropriate

Avoid N+1 database queries.

---

# 42. OFFLINE / FIELD DATA ARCHITECTURE

The system should be designed with future offline data capture in mind.

Phase 1 does not need a complete offline engine if it would significantly delay delivery.

But the data model/API should not make offline synchronization impossible.

Future capability:

```text
Device
 ↓
Local observations
 ↓
Sync
 ↓
Conflict resolution
 ↓
Server
```

---

# 43. CONFIGURATION OVER CODE

A critical product principle:

> If a customer can reasonably configure it, do not require a developer to change code.

Configuration should eventually cover:

* Industry
* Terminology
* Hierarchy
* Study methodology
* Observation categories
* KPI definitions
* Thresholds
* Finding categories
* Report sections
* Branding

---

# 44. DO NOT OVERENGINEER PHASE 1

Do NOT spend Phase 1 building every future module.

Do not implement:

* Full HAZOP
* Full FMEA
* Full OEE
* Full SPC
* Full process mining
* Full ERP integration
* Full MES integration
* IoT platform
* Advanced predictive maintenance
* Advanced scheduling
* Digital twin

Instead build the reusable platform foundation that makes them possible.

---

# 45. DEFINITION OF DONE

Phase 1 is complete only when a consultant can perform this complete workflow:

```text
Login
 ↓
Select Customer
 ↓
Select Site
 ↓
Create Project
 ↓
Create Study
 ↓
Select Methodology
 ↓
Configure Study
 ↓
Define Process
 ↓
Define Activities
 ↓
Assign Team
 ↓
Define Shift / Batch
 ↓
Collect Observations
 ↓
Analyze Data
 ↓
View KPIs
 ↓
Identify Findings
 ↓
Generate Recommendations
 ↓
Create Actions
 ↓
Generate Study Report
 ↓
Customer Reviews Results
```

This must work end-to-end.

---

# 46. DEMONSTRATION SCENARIOS

Create seed/demo data for:

## Scenario A — Chemical

Study:

"Batch Filtration Time Study"

Include:

* 3 batches
* 2 shifts
* Multiple operators
* Multiple observations
* Waiting
* Material handling
* Equipment interaction

## Scenario B — Pharma

Study:

"Tablet Compression Activity Study"

Include:

* Batch
* Equipment
* Operator
* Cycle observations
* Setup
* Inspection
* Documentation

## Scenario C — Paper

Study:

"Reel Change Time Study"

Include:

* Paper machine
* Reel
* Team
* Shift
* Changeover activities

## Scenario D — Automotive

Study:

"Assembly Station Time Study"

Include:

* Station
* Operator
* Model
* Cycle times
* Multiple cycles

## Scenario E — Healthcare

Study:

"Patient Registration Process Study"

Include:

* Process
* Departments
* Handoffs
* Waiting
* Processing time

---

# 47. CODE QUALITY

Follow:

* SOLID principles
* Clean architecture where appropriate
* Domain-driven organization where practical
* DRY
* Strong typing
* Clear naming
* Small maintainable components
* Reusable services
* Reusable UI components

Avoid:

* Giant components
* Giant controllers
* Hard-coded business rules
* Duplicate calculations
* Business logic inside UI components
* Tenant logic scattered everywhere

---

# 48. DOCUMENTATION

Update documentation as implementation changes.

At minimum maintain:

```text
docs/
 ├── architecture
 ├── product
 ├── ux
 ├── database
 ├── api
 ├── security
 ├── development
 ├── deployment
 ├── methodologies
 └── industry-configuration
```

Document:

* Domain model
* Study Engine
* Methodology Registry
* KPI engine
* Tenant architecture
* AI architecture
* Configuration model
* API
* Deployment
* Testing

---

# 49. DEVELOPMENT PROCESS

Follow this sequence.

## Step 1 — Audit

Inspect existing repository.

## Step 2 — Architecture Gap Analysis

Compare current implementation against this specification.

## Step 3 — Stabilize

Fix broken foundation issues.

## Step 4 — Domain Model

Implement/adjust:

* Project
* Study
* Methodology
* Process
* Activity
* Observation
* Batch
* Shift
* Team
* Equipment
* KPI
* Finding
* Recommendation
* Action

## Step 5 — Study Engine

Implement generic study architecture.

## Step 6 — Time Study

Implement fully.

## Step 7 — Motion Study

Implement.

## Step 8 — Work Sampling

Implement.

## Step 9 — Process Study

Implement.

## Step 10 — Analytics

Implement KPI calculations and dashboards.

## Step 11 — Findings/Recommendations/Actions

Implement.

## Step 12 — Reporting

Implement.

## Step 13 — AI

Implement AI-assisted functionality behind abstraction layer.

## Step 14 — Industry Configurations

Create demonstration profiles.

## Step 15 — Security Testing

Test tenant isolation and authorization.

## Step 16 — E2E Testing

Run complete workflows.

## Step 17 — Documentation

Update all relevant documentation.

---

# 50. IMPORTANT CLAUDE BEHAVIOR

Do not simply generate a large amount of code quickly.

Work methodically.

Before implementation:

1. Inspect.
2. Understand.
3. Plan.
4. Identify dependencies.
5. Implement incrementally.
6. Test.
7. Fix.
8. Document.

When existing code is good:

**reuse it.**

When existing code conflicts with this architecture:

**refactor it deliberately.**

When a requirement is ambiguous:

**choose the most scalable enterprise architecture consistent with the product vision and document the decision.**

Do not ask unnecessary questions if a reasonable engineering decision can be made.

---

# 51. FINAL SUCCESS CRITERIA

At the end of Phase 1, OpExOS must be demonstrable as a genuine SaaS product.

A consultant should be able to demonstrate:

```text
Customer
→ Site
→ Project
→ Study
→ Methodology
→ Process
→ Activity
→ Team
→ Batch
→ Shift
→ Observation
→ Analysis
→ KPI
→ Finding
→ Recommendation
→ Action
→ Report
```

The same workflow must work across:

* Chemical
* Pharma
* Paper
* Automotive
* Healthcare

without rewriting the core Study Engine.

---

# 52. MOST IMPORTANT PRODUCT PRINCIPLE

Always remember:

> **OpExOS is not a Time Study application.**

It is:

> **A configurable Industrial Engineering & Operational Excellence platform where Time Study is one of the first study methodologies.**

Build the architecture accordingly.

The goal of Phase 1 is not to implement every IE methodology.

The goal is to create the **reusable Study Engine that allows OpExOS to continuously add new IE/OpEx methodologies without rebuilding the platform.**

---

# START NOW

Begin by auditing the existing repository.

Do not immediately start coding.

First produce:

1. Current architecture summary
2. Existing feature inventory
3. Gap analysis against this specification
4. Database/domain-model gap analysis
5. Frontend gap analysis
6. Backend/API gap analysis
7. Security gap analysis
8. Testing gap analysis
9. Documentation gap analysis
10. Recommended implementation sequence

Then begin implementation.

Do not stop after the audit.

Proceed through the implementation plan until the Phase 1 Definition of Done is achieved.

At each major milestone:

* Run tests
* Fix failures
* Update documentation
* Verify tenant isolation
* Verify calculations
* Verify UI behavior
* Verify API behavior

Do not declare Phase 1 complete merely because the application builds.

It is complete only when the end-to-end Study workflow works and the system can demonstrate the same Study Engine across multiple industries.
