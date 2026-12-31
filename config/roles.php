<?php

/*
|--------------------------------------------------------------------------
| Panel roles and what each one may do
|--------------------------------------------------------------------------
|
| Every signed-in route is checked by App\Http\Middleware\CheckRolePermission:
| the route's name is matched against the "routes" patterns below (first match
| wins, `*` is a wildcard) and the user's role must hold that permission.
| A route that matches no pattern is open to every signed-in user; keep that
| list short (see "open_routes") — RolePermissionTest fails when a new route is
| added without a decision here.
|
| Users with no role yet (before the migration ran) are treated as admin, so
| nobody is locked out.
*/

return [

    'default' => 'staff',

    'roles' => [
        'admin' => [
            'label' => 'Admin',
            'label_bn' => 'অ্যাডমিন',
            'description' => 'Full access, including users, ISP settings, investments and router configuration.',
            'color' => '#E5267B',
        ],
        'manager' => [
            'label' => 'Manager',
            'label_bn' => 'ম্যানেজার',
            'description' => 'Runs the office: billing, reports, expenses, staff salary, hotspot and network operations.',
            'color' => '#1E6FD9',
        ],
        'staff' => [
            'label' => 'Office staff',
            'label_bn' => 'অফিস স্টাফ',
            'description' => 'Clients and tickets only: see, add and edit clients, and open and handle tickets.',
            'color' => '#22B573',
        ],
        'technician' => [
            'label' => 'Technician',
            'label_bn' => 'টেকনিশিয়ান',
            'description' => 'Field technician on a phone: sees only the tickets assigned to them, adds notes and supplies used, and closes them.',
            'color' => '#0FA3B1',
        ],
        'collector' => [
            'label' => 'Collector',
            'label_bn' => 'কালেক্টর',
            'description' => 'Collects bills on the road with a phone: sees only the clients given to them, takes cash and hands it in at the office.',
            'color' => '#C2571A',
        ],
    ],

    /*
     | Permission => [label, which roles hold it as shipped]. Admin always holds everything.
     | An admin changes who holds what on the Roles & permissions page (panel_roles table), which
     | goes on top of "roles" here. needs = does not work without these, sensitive = marked on that
     | page, locked = cannot be changed there (and why). Every permission belongs to one of "groups".
     */
    'permissions' => [
        'dashboard.view'    => ['label' => 'Dashboard (business numbers, commission, Ask AI)', 'roles' => [], 'sensitive' => true],
        'clients.view'      => ['label' => 'See clients and their bills',                'roles' => ['manager', 'staff']],
        'clients.manage'    => ['label' => 'Add and edit clients, close / reopen',        'roles' => ['manager', 'staff'], 'needs' => ['clients.view']],
        'clients.delete'    => ['label' => 'Delete clients and comments, erase data',     'roles' => [], 'needs' => ['clients.view'], 'sensitive' => true],
        'data.transfer'     => ['label' => 'Import and export client / hotspot data',     'roles' => ['manager'], 'needs' => ['clients.view'], 'sensitive' => true],
        'billing.collect'   => ['label' => 'Collect payments, advance and deposit',       'roles' => ['manager']],
        'collection.own'    => ['label' => 'My collection: take cash from the clients given to me (collector phone page)', 'roles' => ['collector']],
        'billing.manage'    => ['label' => 'Make monthly bills, edit bills, bulk reminders', 'roles' => ['manager'], 'needs' => ['billing.collect']],
        'billing.void'      => ['label' => 'Delete bills and payments, void wallet entries', 'roles' => ['manager'], 'needs' => ['billing.collect'], 'sensitive' => true],
        'reports.view'      => ['label' => 'Billing, ticket, hotspot and expense reports', 'roles' => ['manager']],
        'profit.view'       => ['label' => 'Profit and loss report (with the ISP commission)', 'roles' => [], 'sensitive' => true],
        'sms.send'          => ['label' => 'Send a single SMS, see SMS log',               'roles' => ['manager']],
        'sms.bulk'          => ['label' => 'Bulk SMS, voice campaigns, templates',         'roles' => ['manager'], 'needs' => ['sms.send'], 'sensitive' => true],
        'tickets.handle'    => ['label' => 'Open and handle tickets, technicians',         'roles' => ['manager', 'staff']],
        'tickets.own'       => ['label' => 'My tickets: work on the tickets assigned to me (technician phone page)', 'roles' => ['technician'], 'locked' => 'Belongs to the Technician role, whose accounts are linked to a technician.'],
        'chat.use'          => ['label' => 'Team chat: office group, one-to-one, ticket chats', 'roles' => ['manager', 'staff', 'technician', 'collector']],
        'hotspot.use'       => ['label' => 'Hotspot clients: add, renew, extend',          'roles' => ['manager']],
        'network.manage'    => ['label' => 'Hotspot zones and settings, router dashboard, device allow / block', 'roles' => ['manager'], 'needs' => ['hotspot.use']],
        'network.configure' => ['label' => 'Router API, sync token, backups',              'roles' => [], 'needs' => ['network.manage'], 'sensitive' => true],
        'expenses.add'      => ['label' => 'Record daily office expenses',                 'roles' => ['manager']],
        'expenses.manage'   => ['label' => 'Edit / delete expenses, expense report',       'roles' => ['manager'], 'needs' => ['expenses.add']],
        'cash.close'        => ['label' => 'Daily cash closing: count the cash box', 'roles' => ['manager']],
        'setup.manage'      => ['label' => 'Packages, areas, collectors, card sellers, complaint types', 'roles' => ['manager']],
        'inventory.manage'  => ['label' => 'Inventory: add items, stock in, stock count', 'roles' => ['manager']],
        'hr.manage'         => ['label' => 'Employees, salary sheet, advances',            'roles' => ['manager'], 'sensitive' => true],
        'investments.manage'=> ['label' => 'Investments',                                  'roles' => [], 'sensitive' => true],
        'settings.manage'   => ['label' => 'ISP settings',                                 'roles' => [], 'sensitive' => true],
        'users.manage'      => ['label' => 'Panel users and roles',                        'roles' => [], 'locked' => 'Admins only: whoever holds it could give themselves everything.'],
    ],

    /* How the Roles & permissions page groups them: [label, icon, permissions]. */
    'groups' => [
        ['label' => 'Dashboard & reports', 'icon' => 'fa-chart-line', 'permissions' => ['dashboard.view', 'reports.view', 'profit.view']],
        ['label' => 'Clients', 'icon' => 'fa-users', 'permissions' => ['clients.view', 'clients.manage', 'clients.delete', 'data.transfer']],
        ['label' => 'Billing', 'icon' => 'fa-hand-holding-usd', 'permissions' => ['billing.collect', 'collection.own', 'billing.manage', 'billing.void']],
        ['label' => 'Tickets', 'icon' => 'fa-ticket-alt', 'permissions' => ['tickets.handle', 'tickets.own']],
        ['label' => 'SMS', 'icon' => 'fa-comments', 'permissions' => ['sms.send', 'sms.bulk']],
        ['label' => 'Team chat', 'icon' => 'fa-comment-dots', 'permissions' => ['chat.use']],
        ['label' => 'Hotspot & network', 'icon' => 'fa-wifi', 'permissions' => ['hotspot.use', 'network.manage', 'network.configure']],
        ['label' => 'Office & money', 'icon' => 'fa-wallet', 'permissions' => ['cash.close', 'expenses.add', 'expenses.manage', 'hr.manage', 'inventory.manage', 'investments.manage']],
        ['label' => 'Setup', 'icon' => 'fa-sliders-h', 'permissions' => ['setup.manage', 'settings.manage', 'users.manage']],
    ],

    /*
     | Route name pattern => permission. Order matters: the first match wins,
     | so specific patterns go before the broad ones.
     */
    'routes' => [
        // users
        'users.*' => 'users.manage',
        // a backup file holds everything, passwords too: tied to the one permission only admins can have
        'db-backups.*' => 'users.manage',
        'activity-log.*' => 'users.manage',

        // clients
        'clients.destroy'                  => 'clients.delete',
        'clients.erase'                    => 'clients.delete',
        'clients.comments.destroy'         => 'clients.delete',
        'clients.export'                   => 'data.transfer',
        'clients.import*'                  => 'data.transfer',
        'hotspots.export'                  => 'data.transfer',
        'hotspots.import*'                 => 'data.transfer',
        'hotspots.erase'                   => 'clients.delete',
        'clients.create'                   => 'clients.manage',
        'clients.store'                    => 'clients.manage',
        'clients.edit'                     => 'clients.manage',
        'clients.update'                   => 'clients.manage',
        'clients.customer-id'              => 'clients.manage',
        'clients.location'                 => 'clients.manage',
        'network-points.*'                 => 'clients.manage',
        'clients.addToClosedList'          => 'clients.manage',
        'clients.removeFromClosedList'     => 'clients.manage',
        'clients.updateCableReturn'        => 'clients.manage',
        'clients.updateOnuReturn'          => 'clients.manage',
        'clients.closed.bulk'              => 'clients.manage',
        'clients.comments.store'           => 'clients.manage',
        'clients.due-bills'                => 'billing.collect',
        'clients.bills-statement-pdf'      => 'billing.collect',
        'clients.payment-history'          => 'billing.collect',
        'clients.payments-statement-pdf'   => 'billing.collect',
        'clients.*'                        => 'clients.view',
        'ajax.client.bills'                => 'clients.view',

        // billing
        'due-bills.report*'                => 'reports.view',
        'due-bills.generate*'              => 'billing.manage',
        'due-bills.send-bulk-reminders'    => 'billing.manage',
        'due-bills.send-telegram'          => 'billing.manage',
        'due-bills.edit'                   => 'billing.manage',
        'due-bills.update'                 => 'billing.manage',
        'due-bills.destroy'                => 'billing.void',
        'due-bills.*'                      => 'billing.collect',
        'due-bill-payments.report'         => 'reports.view',
        'due-bill-payments.edit'           => 'billing.void',
        'due-bill-payments.update'         => 'billing.void',
        'due-bill-payments.destroy'        => 'billing.void',
        'due-bill-payments.*'              => 'billing.collect',
        'client-wallet.void'               => 'billing.void',
        'client-wallet.*'                  => 'billing.collect',
        'collection.*'                     => 'collection.own',
        'field-collection.*'               => 'billing.collect',
        'payment-claims.*'                 => 'billing.collect',
        'reminder-tone.*'                  => 'billing.manage',
        'reports.profit'                   => 'profit.view',
        'reports.churn'                    => 'reports.view',

        // sms
        'solo_sms'                         => 'sms.send',
        'sms_log'                          => 'sms.send',
        'sms.balance'                      => 'sms.send',
        'cardseller.single_sms'            => 'sms.send',
        'bulk_sms*'                        => 'sms.bulk',
        'create_bulk_sms'                  => 'sms.bulk',
        'reg_bulk_sms'                     => 'sms.bulk',
        'bulk_voice_campaign*'             => 'sms.bulk',
        'voice.*'                          => 'sms.bulk',
        'cardseller.sms*'                  => 'sms.bulk',
        'sMSTEMPALTES.*'                   => 'sms.bulk',
        'sms.test'                         => 'sms.bulk',

        // dashboard with its commission unlock and "Ask AI": admin only. Others who open /dashboard (after
        // sign-in, from the installed app) are sent to their own first page, see Roles::homeRoute().
        'dashboard'                        => 'dashboard.view',
        'dashboard.*'                      => 'dashboard.view',

        // tickets
        'tickets.analytics'                => 'reports.view',
        'tickets.ratings'                  => 'reports.view',
        'tech.tickets'                     => 'tickets.own',
        'chat.*'                           => 'chat.use',
        'tickets.*'                        => 'tickets.handle',
        'technicians'                      => 'tickets.handle',
        'complain-types.*'                 => 'setup.manage',

        // hotspot & network
        'hotspot.report*'                  => 'reports.view',
        'hotspot.settings*'                => 'network.manage',
        'hotspotZones.*'                   => 'network.manage',
        'hotspotPayments.destroy'          => 'billing.void',
        'hotspotPayments.*'                => 'hotspot.use',
        'hotspotClients.destroy'           => 'network.manage',
        'hotspotClients.*'                 => 'hotspot.use',
        'hotspot.hub'                      => 'hotspot.use',
        'mikrotik.settings'                => 'network.configure',
        'mikrotik.token'                   => 'network.configure',
        'mikrotik.api'                     => 'network.configure',
        'mikrotik.backups.*'               => 'network.configure',
        'mikrotik.*'                       => 'network.manage',

        // money & office
        'office-expenses.index'            => 'expenses.add',
        'office-expenses.create'           => 'expenses.add',
        'office-expenses.store'            => 'expenses.add',
        'office-expenses.receipt'          => 'expenses.add',
        'office-expenses.report'           => 'reports.view',
        'office-expenses.*'                => 'expenses.manage',
        'cash-closing.*'                   => 'cash.close',
        'investments.*'                    => 'investments.manage',
        'packages.*'                       => 'setup.manage',
        'areas.*'                          => 'setup.manage',
        'collectors.*'                     => 'setup.manage',
        'cardSellers.*'                    => 'setup.manage',
        'cardseller.*'                     => 'setup.manage',
        'employees.*'                      => 'hr.manage',
        'salaries.*'                       => 'hr.manage',
        'salary-advances.*'                => 'hr.manage',
        'salary-payments.*'                => 'hr.manage',
        'isp-settings.*'                   => 'settings.manage',
        'scheduled-tasks.*'                => 'settings.manage',
        'expiry-alerts.*'                  => 'settings.manage',
        'notices.*'                        => 'settings.manage',
        'inventory.*'                      => 'inventory.manage',
    ],

    /*
     | Signed-in routes every role may use. Listed so the test can tell a
     | deliberate "open to all" from a route nobody thought about.
     */
    'open_routes' => [
        'locale.switch',
        'logout',
        'password.confirm',
        'profile.show',
        'profile.update',
        'profile.password',
    ],
];
