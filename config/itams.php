<?php

/*
|--------------------------------------------------------------------------
| ITAMS application configuration
|--------------------------------------------------------------------------
| Single source of truth for permissions, system roles and the sidebar.
| RolePermissionSeeder syncs the database from this file.
*/

$all = static fn (array $groups, array $except = []): array => array_values(array_diff(
    array_merge(...array_values(array_map(static fn ($g) => array_keys($g['permissions']), $groups))),
    $except,
));

$permissions = [
    'dashboard' => ['label' => 'Dashboard', 'permissions' => [
        'dashboard.view' => 'View dashboard',
    ]],
    'organization' => ['label' => 'Organizations', 'permissions' => [
        'organization.manage' => 'Create and edit organizations',
    ]],
    'unit' => ['label' => 'Units', 'permissions' => [
        'unit.manage' => 'Create and edit units',
    ]],
    'department' => ['label' => 'Departments', 'permissions' => [
        'department.manage' => 'Create and edit departments',
    ]],
    'user' => ['label' => 'Users', 'permissions' => [
        'user.view' => 'View users',
        'user.create' => 'Create users',
        'user.update' => 'Edit users, roles and access',
        'user.delete' => 'Delete users',
        'user.reset-password' => 'Reset user passwords',
    ]],
    'role' => ['label' => 'Roles & Permissions', 'permissions' => [
        'role.manage' => 'Create and edit roles',
    ]],
    'employee' => ['label' => 'Employees', 'permissions' => [
        'employee.view' => 'View employees',
        'employee.create' => 'Create employees',
        'employee.update' => 'Edit employees',
        'employee.transfer' => 'Transfer / resign employees',
    ]],
    'device-category' => ['label' => 'Device Categories', 'permissions' => [
        'device-category.manage' => 'Manage device categories, brands, suppliers and accessories',
    ]],
    'device' => ['label' => 'Devices', 'permissions' => [
        'device.view' => 'View devices',
        'device.create' => 'Register devices',
        'device.update' => 'Edit devices',
        'device.change-status' => 'Mark devices lost / damaged',
        'device.retire' => 'Retire devices',
        'device.dispose' => 'Dispose devices',
        'device.delete' => 'Delete devices without history',
    ]],
    'stock' => ['label' => 'Item Stock', 'permissions' => [
        'stock.view' => 'View stock levels',
        'stock.manage' => 'Receive and adjust stock',
    ]],
    'handover' => ['label' => 'Handover', 'permissions' => [
        'handover.view' => 'View handovers',
        'handover.create' => 'Create and complete handovers',
    ]],
    'takeover' => ['label' => 'Takeover', 'permissions' => [
        'takeover.view' => 'View takeovers',
        'takeover.create' => 'Create and complete takeovers',
    ]],
    'maintenance' => ['label' => 'Maintenance', 'permissions' => [
        'maintenance.view' => 'View maintenance',
        'maintenance.manage' => 'Open and close maintenance',
    ]],
    'history' => ['label' => 'Asset History', 'permissions' => [
        'history.view' => 'View asset history',
    ]],
    'report' => ['label' => 'Reports', 'permissions' => [
        'report.view' => 'View reports',
        'report.export' => 'Export reports (Excel / PDF)',
    ]],
    'settings' => ['label' => 'System Settings', 'permissions' => [
        'settings.manage' => 'Manage system settings',
    ]],
    'activity-log' => ['label' => 'Activity Logs', 'permissions' => [
        'activity-log.view' => 'View activity logs',
    ]],
];

$readOnly = [
    'dashboard.view', 'employee.view', 'device.view', 'stock.view', 'handover.view',
    'takeover.view', 'maintenance.view', 'history.view', 'report.view', 'report.export',
];

$operations = [
    'employee.view', 'employee.create', 'employee.update', 'employee.transfer',
    'device.view', 'device.create', 'device.update', 'device.change-status',
    'stock.view', 'stock.manage',
    'handover.view', 'handover.create', 'takeover.view', 'takeover.create',
    'maintenance.view', 'maintenance.manage', 'history.view', 'report.view', 'report.export',
];

return [

    'super_admin_role' => 'super-admin',

    'permissions' => $permissions,

    /*
    | System roles. "level" prevents privilege escalation: a user can only
    | manage users/roles whose level is strictly lower than their own.
    */
    'roles' => [
        'super-admin' => [
            'label' => 'Super Admin', 'level' => 100,
            'description' => 'Full access to every organization and unit.',
            'permissions' => $all($permissions),
        ],
        'organization-admin' => [
            'label' => 'Organization Admin', 'level' => 80,
            'description' => 'Administers the organizations assigned to them.',
            'permissions' => $all($permissions, ['organization.manage', 'role.manage', 'device.delete']),
        ],
        'unit-admin' => [
            'label' => 'Unit Admin', 'level' => 60,
            'description' => 'Administers the units assigned to them.',
            'permissions' => array_merge(['dashboard.view', 'department.manage', 'user.view', 'user.create',
                'user.update', 'user.reset-password'], $operations),
        ],
        'it-manager' => [
            'label' => 'IT Manager', 'level' => 50,
            'description' => 'Manages IT assets and transactions in assigned units.',
            'permissions' => array_merge(['dashboard.view', 'user.view', 'device-category.manage',
                'device.retire', 'device.dispose'], $operations),
        ],
        'it-officer' => [
            'label' => 'IT Officer', 'level' => 40,
            'description' => 'Registers devices and records handovers / takeovers.',
            'permissions' => ['dashboard.view', 'employee.view', 'employee.create', 'employee.update',
                'device.view', 'device.create', 'device.update', 'stock.view', 'stock.manage',
                'handover.view', 'handover.create', 'takeover.view', 'takeover.create',
                'maintenance.view', 'maintenance.manage', 'history.view', 'report.view'],
        ],
        'auditor' => [
            'label' => 'Auditor', 'level' => 30,
            'description' => 'Read-only access including users and activity logs.',
            'permissions' => array_merge($readOnly, ['user.view', 'activity-log.view']),
        ],
        'report-viewer' => [
            'label' => 'Report Viewer', 'level' => 20,
            'description' => 'Read-only access to assets and reports.',
            'permissions' => $readOnly,
        ],
        'employee' => [
            'label' => 'Employee', 'level' => 10,
            'description' => 'Sees only the devices assigned to them.',
            'permissions' => ['dashboard.view'],
        ],
    ],

    /*
    | Sidebar. Items are shown only when the route exists and the user has the
    | permission. Modules from later phases appear automatically once built.
    */
    // Groups ("children") collapse in the sidebar; a group with no visible child is hidden.
    'menu' => [
        ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'home', 'tone' => 'orange', 'section' => 'Workspace', 'permission' => 'dashboard.view'],
        ['label' => 'Asset management', 'key' => 'assets', 'icon' => 'cpu', 'tone' => 'blue', 'section' => 'Workspace', 'children' => [
            ['label' => 'Devices', 'route' => 'devices.index', 'permission' => 'device.view'],
            ['label' => 'Item stock', 'route' => 'stock.index', 'permission' => 'stock.view'],
            ['label' => 'Handover', 'route' => 'handovers.index', 'permission' => 'handover.view'],
            ['label' => 'Takeover', 'route' => 'takeovers.index', 'permission' => 'takeover.view'],
            ['label' => 'Maintenance', 'route' => 'maintenance.index', 'permission' => 'maintenance.view'],
            ['label' => 'Asset history', 'route' => 'history.index', 'permission' => 'history.view'],
        ]],
        ['label' => 'Employees', 'route' => 'employees.index', 'icon' => 'id-card', 'tone' => 'green', 'section' => 'Workspace', 'permission' => 'employee.view'],
        ['label' => 'Reports', 'route' => 'reports.index', 'icon' => 'chart', 'tone' => 'teal', 'section' => 'Workspace', 'permission' => 'report.view'],
        ['label' => 'Setup', 'key' => 'setup', 'icon' => 'cog', 'tone' => 'violet', 'section' => 'Administration', 'children' => [
            ['label' => 'Organizations', 'route' => 'organizations.index', 'permission' => 'organization.manage'],
            ['label' => 'Units', 'route' => 'units.index', 'permission' => 'unit.manage'],
            ['label' => 'Departments', 'route' => 'departments.index', 'permission' => 'department.manage'],
            ['label' => 'Device categories', 'route' => 'device-categories.index', 'permission' => 'device-category.manage'],
            ['label' => 'Accessories', 'route' => 'accessories.index', 'permission' => 'device-category.manage'],
            ['label' => 'Brands', 'route' => 'brands.index', 'permission' => 'device-category.manage'],
            ['label' => 'Suppliers', 'route' => 'suppliers.index', 'permission' => 'device-category.manage'],
            ['label' => 'System settings', 'route' => 'admin.settings.index', 'permission' => 'settings.manage'],
        ]],
        ['label' => 'User management', 'key' => 'users', 'icon' => 'shield', 'tone' => 'rose', 'section' => 'Administration', 'children' => [
            ['label' => 'Users', 'route' => 'admin.users.index', 'permission' => 'user.view'],
            ['label' => 'Roles & permissions', 'route' => 'admin.roles.index', 'permission' => 'role.manage'],
            ['label' => 'Activity logs', 'route' => 'admin.activity-logs.index', 'permission' => 'activity-log.view'],
        ]],
    ],

    'auth' => [
        // Per username+IP: attempts allowed per minute before throttling.
        'max_attempts_per_minute' => 5,
        // Per account (any IP): failures in the window that lock the account temporarily.
        'account_lock_threshold' => 10,
        'account_lock_minutes' => 15,
    ],

    'security' => [
        // Content-Security-Policy header (see App\Http\Middleware\SecurityHeaders).
        // Only switch off briefly to diagnose a blocked script; never in production.
        'csp' => (bool) env('ITAMS_CSP_ENABLED', true),
        // Uploads (device images/invoices, signed forms, logos) per user per minute.
        'uploads_per_minute' => (int) env('ITAMS_UPLOADS_PER_MINUTE', 30),
    ],

    'employee_api' => [
        'driver' => env('EMPLOYEE_API_DRIVER', 'mock'), // mock | http
        'url' => env('EMPLOYEE_API_URL'),
        'token' => env('EMPLOYEE_API_TOKEN'),
        'timeout' => (int) env('EMPLOYEE_API_TIMEOUT', 5),
        'cache_minutes' => (int) env('EMPLOYEE_API_CACHE_MINUTES', 30),
    ],

    // Floor choices on the employee form (stored as text; an older free-text value stays selectable).
    'floors' => ['1st Floor', '2nd Floor', '3rd Floor', '4th Floor', '5th Floor', '6th Floor', '7th Floor', '8th Floor', '9th Floor', '10th Floor'],

    'bootstrap' => [
        'super_admin_username' => env('ITAMS_SUPERADMIN_USERNAME', 'superadmin'),
        'super_admin_email' => env('ITAMS_SUPERADMIN_EMAIL', 'superadmin@itams.local'),
        'super_admin_password' => env('ITAMS_SUPERADMIN_PASSWORD'),
        'demo_password' => env('ITAMS_DEMO_PASSWORD'),
    ],
];
