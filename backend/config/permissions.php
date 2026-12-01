<?php

/*
| Single source of truth for the permission catalogue and the default role matrix.
| `php artisan opexos:sync-permissions` upserts the catalogue; new tenants receive a copy
| of the default roles which they may then edit. New modules append their keys here.
*/

$viewOrg = ['organizations.view', 'org_units.view'];
$viewOps = ['equipment.view', 'locations.view', 'teams.view', 'operators.view', 'batches.view'];
$viewWork = ['projects.view', 'studies.view', 'processes.view'];
$viewResults = ['analysis.view', 'kpis.view', 'findings.view', 'recommendations.view', 'actions.view', 'reports.view'];

return [

    'catalogue' => [
        // Workspace & identity
        'users.view' => ['module' => 'identity', 'description' => 'View users in the workspace'],
        'users.manage' => ['module' => 'identity', 'description' => 'Invite, edit and deactivate users'],
        'roles.view' => ['module' => 'identity', 'description' => 'View roles and their permissions'],
        'roles.manage' => ['module' => 'identity', 'description' => 'Change the permissions granted by a role'],
        'roles.assign' => ['module' => 'identity', 'description' => 'Assign roles to users'],
        'workspace.manage' => ['module' => 'identity', 'description' => 'Change workspace security settings'],
        'audit.view' => ['module' => 'audit', 'description' => 'Read the workspace audit log'],
        'configuration.manage' => ['module' => 'configuration', 'description' => 'Manage industry templates, terminology, classifications, custom fields and hierarchy levels'],

        // Organisation
        'organizations.view' => ['module' => 'organization', 'description' => 'View customer organizations'],
        'organizations.manage' => ['module' => 'organization', 'description' => 'Create, edit and archive customer organizations'],
        'org_units.view' => ['module' => 'organization', 'description' => 'View the organizational hierarchy'],
        'org_units.manage' => ['module' => 'organization', 'description' => 'Create, edit, move and delete org units'],

        // Operational context
        'equipment.view' => ['module' => 'operations', 'description' => 'View the equipment register'],
        'equipment.manage' => ['module' => 'operations', 'description' => 'Add and edit equipment'],
        'locations.view' => ['module' => 'operations', 'description' => 'View locations and workstations'],
        'locations.manage' => ['module' => 'operations', 'description' => 'Add and edit locations and workstations'],
        'teams.view' => ['module' => 'operations', 'description' => 'View teams and shifts'],
        'teams.manage' => ['module' => 'operations', 'description' => 'Add and edit teams and shifts'],
        'operators.view' => ['module' => 'operations', 'description' => 'View operators (the people observed)'],
        'operators.manage' => ['module' => 'operations', 'description' => 'Add and edit operators and see their names'],
        'batches.view' => ['module' => 'operations', 'description' => 'View batches and campaigns'],
        'batches.manage' => ['module' => 'operations', 'description' => 'Add and edit batches'],
        'imports.run' => ['module' => 'operations', 'description' => 'Import equipment, operators and batches from CSV'],

        // Engagements
        'projects.view' => ['module' => 'engagement', 'description' => 'View projects'],
        'projects.manage' => ['module' => 'engagement', 'description' => 'Create and run projects'],
        'studies.view' => ['module' => 'engagement', 'description' => 'View studies'],
        'studies.manage' => ['module' => 'engagement', 'description' => 'Create, plan and staff studies'],
        'studies.observe' => ['module' => 'engagement', 'description' => 'Capture observations in assigned studies'],
        'studies.review' => ['module' => 'engagement', 'description' => 'Review studies, void observations and complete studies'],
        'processes.view' => ['module' => 'process', 'description' => 'View process maps'],
        'processes.manage' => ['module' => 'process', 'description' => 'Build process maps and publish standard times'],
        'observations.export' => ['module' => 'observation', 'description' => 'Export raw observations'],

        // Analysis & improvement
        'analysis.view' => ['module' => 'analysis', 'description' => 'View study analysis'],
        'kpis.view' => ['module' => 'kpi', 'description' => 'View KPIs'],
        'kpis.manage' => ['module' => 'kpi', 'description' => 'Define KPIs, formulas and targets'],
        'findings.view' => ['module' => 'improvement', 'description' => 'View findings'],
        'findings.manage' => ['module' => 'improvement', 'description' => 'Create and edit findings'],
        'findings.approve' => ['module' => 'improvement', 'description' => 'Approve or reject findings'],
        'recommendations.view' => ['module' => 'improvement', 'description' => 'View recommendations'],
        'recommendations.manage' => ['module' => 'improvement', 'description' => 'Create and edit recommendations'],
        'recommendations.approve' => ['module' => 'improvement', 'description' => 'Approve or reject recommendations'],
        'actions.view' => ['module' => 'improvement', 'description' => 'View actions and benefits'],
        'actions.manage' => ['module' => 'improvement', 'description' => 'Create, assign and update actions and benefits'],
        'actions.update_own' => ['module' => 'improvement', 'description' => 'Update the status of actions assigned to me'],
        'benefits.verify' => ['module' => 'improvement', 'description' => 'Verify actions and realised benefits'],

        // Reporting
        'reports.view' => ['module' => 'reporting', 'description' => 'View and download reports'],
        'reports.generate' => ['module' => 'reporting', 'description' => 'Generate reports'],
        'reports.manage_templates' => ['module' => 'reporting', 'description' => 'Edit report templates'],
        'branding.manage' => ['module' => 'reporting', 'description' => 'Manage report and e-mail branding'],

        // AI
        'ai.use' => ['module' => 'ai', 'description' => 'Ask AI for suggestions'],
        'ai.review' => ['module' => 'ai', 'description' => 'Accept or reject AI suggestions'],
        'ai.manage' => ['module' => 'ai', 'description' => 'Configure AI and read the AI activity log'],
    ],

    /*
    | Default roles. 'permissions' => '*' grants the whole tenant catalogue.
    */
    'roles' => [
        'tenant_admin' => [
            'name' => 'Tenant Admin',
            'description' => 'Full control of the workspace, including users, roles and audit.',
            'permissions' => '*',
        ],
        'corporate_admin' => [
            'name' => 'Corporate Admin',
            'description' => 'Runs the enterprise OpEx programme across customers and sites.',
            'permissions' => [
                'users.view', 'roles.view', 'audit.view', 'configuration.manage',
                'organizations.view', 'organizations.manage', 'org_units.view', 'org_units.manage',
                ...$viewOps, 'equipment.manage', 'locations.manage', 'teams.manage', 'operators.manage', 'batches.manage', 'imports.run',
                'projects.view', 'projects.manage', 'studies.view', 'studies.manage', 'studies.review',
                'processes.view', 'processes.manage', 'observations.export',
                ...$viewResults, 'kpis.manage', 'findings.manage', 'findings.approve', 'recommendations.manage', 'recommendations.approve',
                'actions.manage', 'benefits.verify', 'reports.generate', 'reports.manage_templates', 'branding.manage',
                'ai.use', 'ai.review',
            ],
        ],
        'site_admin' => [
            'name' => 'Site Admin',
            'description' => 'Maintains the hierarchy, equipment, teams and operators for assigned sites.',
            'permissions' => [
                'users.view', ...$viewOrg, 'org_units.manage',
                ...$viewOps, 'equipment.manage', 'locations.manage', 'teams.manage', 'operators.manage', 'batches.manage', 'imports.run',
                ...$viewWork, ...$viewResults,
            ],
        ],
        'project_manager' => [
            'name' => 'Project Manager',
            'description' => 'Leads consulting engagements: projects, studies, findings and actions.',
            'permissions' => [
                'users.view', ...$viewOrg, ...$viewOps, 'batches.manage', 'operators.manage', 'imports.run',
                'projects.view', 'projects.manage', 'studies.view', 'studies.manage', 'studies.review',
                'processes.view', 'processes.manage', 'observations.export',
                ...$viewResults, 'kpis.manage', 'findings.manage', 'findings.approve', 'recommendations.manage', 'recommendations.approve',
                'actions.manage', 'benefits.verify', 'reports.generate', 'ai.use', 'ai.review',
            ],
        ],
        'consultant' => [
            'name' => 'Consultant',
            'description' => 'Conducts studies, analysis and improvement work.',
            'permissions' => [
                ...$viewOrg, ...$viewOps, 'batches.manage',
                'projects.view', 'studies.view', 'studies.manage', 'studies.observe', 'processes.view', 'processes.manage', 'observations.export',
                ...$viewResults, 'findings.manage', 'recommendations.manage', 'actions.manage', 'reports.generate',
                'ai.use', 'ai.review',
            ],
        ],
        'observer' => [
            'name' => 'Observer',
            'description' => 'Captures observations for assigned studies.',
            'permissions' => [...$viewOrg, ...$viewOps, 'projects.view', 'studies.view', 'studies.observe', 'processes.view'],
        ],
        'sme' => [
            'name' => 'Subject Matter Expert',
            'description' => 'Reviews findings and recommendations for assigned studies.',
            'permissions' => [...$viewOrg, ...$viewWork, 'studies.review', ...$viewResults, 'findings.approve', 'recommendations.approve', 'ai.review', 'actions.update_own'],
        ],
        'customer_viewer' => [
            'name' => 'Customer Viewer',
            'description' => 'Client stakeholder with read access to approved information.',
            'permissions' => [...$viewOrg, ...$viewWork, ...$viewResults, 'actions.update_own'],
        ],
        'executive_viewer' => [
            'name' => 'Executive Viewer',
            'description' => 'Reads approved KPIs, dashboards and reports.',
            'permissions' => [...$viewOrg, ...$viewWork, ...$viewResults],
        ],
    ],
];
