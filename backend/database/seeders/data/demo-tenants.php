<?php

/*
| SYNTHETIC DEMONSTRATION DATA — not real companies, people or plants.
|
| Five workspaces on the SAME engine. Everything industry-specific below is configuration
| (level names, hierarchy shape, unit names) plus the industry template; no code differs
| between them. Each workspace runs one Phase 1 demo scenario (see Demo/Scenarios.php):
|   A chemical  — Batch Filtration Time Study          D automotive — Assembly Station Time Study
|   B pharma    — Tablet Compression Activity Study    E healthcare — Patient Registration Process Study
|   C paper     — Reel Change Time Study
|
| Hierarchy entries: [level_code, code, name, children[]]
*/

return [
    [
        'slug' => 'demo-chemical',
        'scenario' => 'A',
        'name' => 'Demo Chemical Industries',
        'industry' => 'chemical',
        'organization' => ['code' => 'DCI', 'name' => 'Demo Chemical Industries'],
        'levels' => [
            ['code' => 'site', 'name' => 'Site', 'plural' => 'Sites', 'root' => true, 'parents' => []],
            ['code' => 'plant', 'name' => 'Plant', 'plural' => 'Plants', 'root' => false, 'parents' => ['site']],
            ['code' => 'department', 'name' => 'Department', 'plural' => 'Departments', 'root' => false, 'parents' => ['plant']],
            ['code' => 'section', 'name' => 'Section', 'plural' => 'Sections', 'root' => false, 'parents' => ['department']],
        ],
        'hierarchy' => [
            ['site', 'S-01', 'Coastal Chemical Site', [
                ['plant', 'API-P1', 'API Plant', [
                    ['department', 'PROD', 'Production', [
                        ['section', 'BATCH', 'Batch Manufacturing', []],
                        ['section', 'FILT', 'Filtration', []],
                        ['section', 'DRY', 'Drying & Milling', []],
                        ['section', 'PACK', 'Packing', []],
                    ]],
                    ['department', 'QC', 'Quality Control', []],
                    ['department', 'WH', 'Warehouse', []],
                ]],
            ]],
        ],
    ],
    [
        'slug' => 'demo-pharma',
        'scenario' => 'B',
        'name' => 'Demo Pharma Manufacturing',
        'industry' => 'pharma',
        'organization' => ['code' => 'DPM', 'name' => 'Demo Pharma Manufacturing'],
        'levels' => [
            ['code' => 'site', 'name' => 'Site', 'plural' => 'Sites', 'root' => true, 'parents' => []],
            ['code' => 'plant', 'name' => 'Plant', 'plural' => 'Plants', 'root' => false, 'parents' => ['site']],
            ['code' => 'block', 'name' => 'Block', 'plural' => 'Blocks', 'root' => false, 'parents' => ['plant']],
            ['code' => 'room', 'name' => 'Room', 'plural' => 'Rooms', 'root' => false, 'parents' => ['block']],
        ],
        'hierarchy' => [
            ['site', 'S-01', 'Hillview Pharma Campus', [
                ['plant', 'OSD', 'Solid Dosage Plant', [
                    ['block', 'GRAN', 'Granulation', [
                        ['room', 'GR-101', 'Dispensing Room 101', []],
                        ['room', 'GR-102', 'Granulation Suite 102', []],
                    ]],
                    ['block', 'COMP', 'Compression', [
                        ['room', 'CP-201', 'Compression Room 201', []],
                        ['room', 'CP-202', 'Compression Room 202', []],
                    ]],
                    ['block', 'COAT', 'Coating', []],
                    ['block', 'PKG', 'Packaging', []],
                ]],
            ]],
        ],
    ],
    [
        'slug' => 'demo-paper',
        'scenario' => 'C',
        'name' => 'Demo Paper & Pulp Corporation',
        'industry' => 'pulp_paper',
        'organization' => ['code' => 'DPP', 'name' => 'Demo Paper & Pulp Corporation'],
        'levels' => [
            ['code' => 'site', 'name' => 'Site', 'plural' => 'Sites', 'root' => true, 'parents' => []],
            ['code' => 'mill', 'name' => 'Mill', 'plural' => 'Mills', 'root' => false, 'parents' => ['site']],
            ['code' => 'process_area', 'name' => 'Process Area', 'plural' => 'Process Areas', 'root' => false, 'parents' => ['mill']],
            ['code' => 'machine', 'name' => 'Machine', 'plural' => 'Machines', 'root' => false, 'parents' => ['mill', 'process_area']],
            ['code' => 'machine_section', 'name' => 'Machine Section', 'plural' => 'Machine Sections', 'root' => false, 'parents' => ['machine']],
        ],
        'hierarchy' => [
            ['site', 'S-01', 'Riverbend Site', [
                ['mill', 'PM-MILL', 'Paper Mill', [
                    ['process_area', 'PSP', 'Pulp & Stock Preparation', []],
                    ['machine', 'PM1', 'Paper Machine 1', [
                        ['machine_section', 'PM1-WET', 'Wet End (Headbox & Forming)', []],
                        ['machine_section', 'PM1-PRESS', 'Press Section', []],
                        ['machine_section', 'PM1-DRY', 'Dryer Section', []],
                        ['machine_section', 'PM1-REEL', 'Reel Handling', []],
                    ]],
                    ['process_area', 'FIN', 'Finishing', []],
                    ['process_area', 'RWD', 'Rewinding', []],
                    ['process_area', 'PACK', 'Packing', []],
                ]],
            ]],
        ],
    ],
    [
        'slug' => 'demo-auto',
        'scenario' => 'D',
        'name' => 'Demo Automotive Manufacturing',
        'industry' => 'automotive',
        'organization' => ['code' => 'DAM', 'name' => 'Demo Automotive Manufacturing'],
        'levels' => [
            ['code' => 'plant', 'name' => 'Plant', 'plural' => 'Plants', 'root' => true, 'parents' => []],
            ['code' => 'shop', 'name' => 'Shop', 'plural' => 'Shops', 'root' => false, 'parents' => ['plant']],
            ['code' => 'line', 'name' => 'Line', 'plural' => 'Lines', 'root' => false, 'parents' => ['shop']],
            ['code' => 'station', 'name' => 'Station', 'plural' => 'Stations', 'root' => false, 'parents' => ['line']],
        ],
        'hierarchy' => [
            ['plant', 'VP1', 'Vehicle Plant 1', [
                ['shop', 'PRESS', 'Press Shop', []],
                ['shop', 'BODY', 'Body Shop', [
                    ['line', 'BIW-A', 'Body-in-White Line A', []],
                ]],
                ['shop', 'PAINT', 'Paint Shop', []],
                ['shop', 'ASSY', 'Assembly', [
                    ['line', 'TRIM-1', 'Trim Line 1', [
                        ['station', 'T1-ST05', 'Station 05 — Door fitment', []],
                        ['station', 'T1-ST06', 'Station 06 — Wiring harness', []],
                    ]],
                ]],
                ['shop', 'INSP', 'Final Inspection', []],
            ]],
        ],
    ],
    [
        'slug' => 'demo-health',
        'scenario' => 'E',
        'name' => 'Demo City Hospital',
        'industry' => 'healthcare',
        'organization' => ['code' => 'DCH', 'name' => 'Demo City Hospital'],
        'levels' => [
            ['code' => 'hospital', 'name' => 'Hospital', 'plural' => 'Hospitals', 'root' => true, 'parents' => []],
            ['code' => 'department', 'name' => 'Department', 'plural' => 'Departments', 'root' => false, 'parents' => ['hospital']],
            ['code' => 'unit', 'name' => 'Unit', 'plural' => 'Units', 'root' => false, 'parents' => ['department']],
        ],
        'hierarchy' => [
            ['hospital', 'H-01', 'City Hospital Main Campus', [
                ['department', 'OPD', 'Outpatient Department', [
                    ['unit', 'OPD-REG', 'Registration Desk', []],
                    ['unit', 'OPD-BILL', 'Billing & Insurance', []],
                    ['unit', 'OPD-CON', 'Consultation Rooms', []],
                ]],
                ['department', 'LAB', 'Laboratory', []],
                ['department', 'PHARM', 'Pharmacy', []],
            ]],
        ],
    ],
];
