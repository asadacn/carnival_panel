<style>
    .sidebar-menu .menu-item-featured > a {
        border-radius: 12px;
        margin: 0.25rem 0.45rem 0.55rem;
        padding: 0.78rem 0.95rem;
        color: #0f172a;
        transition: all 0.24s ease, transform 0.2s ease, background-color 0.24s ease, border-color 0.24s ease;
    }

    .sidebar-menu .menu-item-featured > a i {
        margin-right: 0.6rem;
        color: #64748b;
    }

    .sidebar-menu .menu-item-featured > a span {
        font-weight: 600;
        letter-spacing: 0.2px;
    }

    .sidebar-menu .menu-item-featured.active > a {
        background: linear-gradient(90deg, rgba(37, 99, 235, 0.12), rgba(14, 165, 233, 0.10));
        border: 1px solid rgba(37, 99, 235, 0.18);
        box-shadow: 0 8px 18px -10px rgba(37, 99, 235, 0.3);
    }

    .sidebar-menu .menu-item-featured.active > a i {
        color: #2563eb;
    }

    .sidebar-menu .menu-item-featured.active > a span {
        font-weight: 700;
    }

    .sidebar-menu .menu-item-featured .dropdown-menu {
        margin: 0.2rem 0.5rem 0.5rem;
        border-radius: 10px;
        border: 1px solid rgba(148, 163, 184, 0.16);
        box-shadow: 0 10px 20px -12px rgba(15, 23, 42, 0.25);
        background: #ffffff;
    }

    .sidebar-menu .menu-item-featured .dropdown-menu li a {
        border-radius: 8px;
        margin: 0.2rem;
        padding: 0.62rem 0.8rem;
        font-size: 0.84rem;
    }

    .sidebar-menu li.dropdown.menu-item-featured > .dropdown-menu {
        display: none;
    }

    .sidebar-menu li.dropdown.menu-item-featured:hover > .dropdown-menu,
    .sidebar-menu li.dropdown.menu-item-featured.active > .dropdown-menu,
    .sidebar-menu li.dropdown.menu-item-featured:has(.dropdown-menu li.active) > .dropdown-menu {
        display: block;
        animation: sidebarDropdownIn 420ms cubic-bezier(.22,1,.36,1);
    }

    .sidebar-menu li.dropdown.menu-item-featured > a {
        cursor: pointer;
    }

    @keyframes sidebarDropdownIn {
        from {
            opacity: 0;
            transform: scaleY(0.94) translateY(-4px);
        }
        to {
            opacity: 1;
            transform: scaleY(1) translateY(0);
        }
    }
</style>

<aside id="sidebar-wrapper">
    <div class="sidebar-brand">
        <a href="{{ url('/') }}">{{ isp_name() }}</a>
    </div>

    {{-- Items are shown per role (config/roles.php); the routes themselves are checked by the role.access middleware.
         A section header is printed only when the signed-in role can see at least one item under it. --}}
    <ul class="sidebar-menu">

        @if (auth()->user() && auth()->user()->isTechnician())
        {{-- technician accounts: only their own tickets (phone page) --}}
        <li class="side-menus menu-item-featured {{ Request::is('my-tickets*') ? 'active' : '' }}">
            <a class="nav-link" href="{{ route('tech.tickets') }}">
                <i class="fas fa-clipboard-list"></i><span>@lang('menu.my_tickets')</span>
            </a>
        </li>
        @endif
        @if (auth()->user() && !auth()->user()->isPanelAdmin() && Gate::allows('collection.own'))
        <li class="side-menus menu-item-featured {{ Request::is('my-collection*') ? 'active' : '' }}">
            <a class="nav-link" href="{{ route('collection.mine') }}">
                <i class="fas fa-hand-holding-usd"></i><span>@lang('menu.my_collection')</span>
            </a>
        </li>
        @endif
        @can('dashboard.view')
        <li class="side-menus menu-item-featured {{ Request::is('home*', 'dashboard') ? 'active' : '' }}">
            <a class="nav-link" href="{{route('dashboard')}}">
                <i class="fas fa-chart-line"></i><span>@lang('menu.dashboard')</span>
            </a>
        </li>
        @endcan
        @can('chat.use')
        <li class="side-menus menu-item-featured {{ Request::is('chat*') ? 'active' : '' }}">
            <a class="nav-link" href="{{ route('chat.index') }}">
                <i class="fas fa-comment-dots"></i><span>@lang('menu.team_chat')</span>
                <span class="chat-menu-badge" data-chat-badge hidden></span>
            </a>
        </li>
        @endcan

        {{-- Customers & support --}}
        @if (Gate::any(['clients.view', 'tickets.handle']))
        <li class="menu-header">@lang('menu.section_customers')</li>
        @endif

        @can('clients.view')
        <li class="menu-item-featured {{ Request::is('clients') || Request::is('clients/*') && !Request::is('clients/closed*', 'clients/map') ? 'active' : '' }}">
            <a href="{{ route('clients.index') }}"><i class="fa fa-users"></i><span>@lang('models/clients.plural')</span></a>
        </li>

        <li class="menu-item-featured {{ Request::is('clients/closed*') ? 'active' : '' }}">
            <a href="{{ route('clients.closed') }}"><i class="fas fa-user-slash"></i><span>@lang('menu.closed_clients')</span></a>
        </li>
        <li class="menu-item-featured {{ Request::is('clients/map') ? 'active' : '' }}">
            <a href="{{ route('clients.map') }}"><i class="fas fa-map-marked-alt"></i><span>@lang('menu.client_map')</span></a>
        </li>
        @endcan

        @can('reports.view')
        <li class="menu-item-featured {{ Request::is('reports/churn*') ? 'active' : '' }}">
            <a href="{{ route('reports.churn') }}"><i class="fas fa-user-minus"></i><span>@lang('menu.churn')</span></a>
        </li>
        @endcan

        @can('tickets.handle')
        <li class="dropdown menu-item-featured {{ Request::is('tickets*', 'complain-types*', 'technicians*') ? 'active' : '' }}">
            <a href="{{ route('tickets.live') }}" class="nav-link has-dropdown"><i class="fa fa-ticket-alt"></i><span>@lang('menu.tickets')</span></a>
            <ul class="dropdown-menu">
                <li class="{{ Request::is('tickets') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('tickets.live') }}"><i class="fa fa-list"></i><span>@lang('menu.active_tickets')</span></a>
                </li>
                <li class="{{ Request::is('technicians*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('technicians') }}"><i class="fa fa-tools"></i><span>@lang('menu.technicians')</span></a>
                </li>
                @can('reports.view')
                <li class="{{ Request::is('tickets/ratings') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('tickets.ratings') }}"><i class="fa fa-star"></i><span>@lang('menu.ticket_ratings')</span></a>
                </li>
                <li class="{{ Request::is('tickets/analytics') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('tickets.analytics') }}"><i class="fa fa-chart-pie"></i><span>@lang('menu.ticket_analytics')</span></a>
                </li>
                @endcan
                @can('setup.manage')
                <li class="{{ Request::is('complain-types*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('complain-types.index') }}"><i class="fa fa-tags"></i><span>@lang('menu.complaint_categories')</span></a>
                </li>
                @endcan
            </ul>
        </li>
        @endcan

        {{-- Billing & messaging --}}
        @if (Gate::any(['billing.collect', 'sms.send', 'setup.manage']))
        <li class="menu-header">@lang('menu.section_billing')</li>
        @endif

        @if (Gate::any(['billing.collect', 'setup.manage']))
        <li class="dropdown menu-item-featured {{ Request::is('due-bills*', 'payment-claims*', 'field-collection*', 'due-bill-payments*', 'client-wallet*', 'collectors*', 'billing/reminder-tone*') ? 'active' : '' }}">
            <a href="{{ Gate::allows('billing.collect') ? route('due-bills.index') : route('collectors.index') }}" class="nav-link has-dropdown">
                <i class="fa fa-file-invoice-dollar"></i><span>@lang('menu.billing_collections')</span>
            </a>
            <ul class="dropdown-menu">
                @can('billing.collect')
                <li class="{{ Request::is('due-bills') || (Request::is('due-bills/*') && !Request::is('due-bills/generate*', 'due-bills/report*', 'due-bills/call-list*')) ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('due-bills.index') }}"><i class="fa fa-receipt"></i><span>@lang('menu.due_bills')</span></a>
                </li>
                <li class="{{ Request::is('due-bills/call-list*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('due-bills.call-list') }}"><i class="fa fa-phone"></i><span>@lang('menu.call_list')</span></a>
                </li>
                <li class="{{ Request::is('field-collection*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('field-collection.index') }}"><i class="fa fa-motorcycle"></i><span>@lang('menu.field_collection')</span></a>
                </li>
                <li class="{{ Request::is('payment-claims*') ? 'active' : '' }}">
                    @php $claimsWaiting = \App\Services\PaymentClaims::waiting(); @endphp
                    <a class="nav-link" href="{{ route('payment-claims.index') }}"><i class="fa fa-mobile-alt"></i><span>@lang('menu.portal_payments')</span>@if ($claimsWaiting)<span class="chat-menu-badge">{{ $claimsWaiting }}</span>@endif</a>
                </li>
                @can('billing.manage')
                <li class="{{ Request::is('due-bills/generate*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('due-bills.generate') }}"><i class="fa fa-layer-group"></i><span>@lang('menu.monthly_bills')</span></a>
                </li>
                <li class="{{ Request::is('billing/reminder-tone*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('reminder-tone.edit') }}"><i class="fa fa-comment-dots"></i><span>@lang('menu.reminder_tone')</span></a>
                </li>
                @endcan
                <li class="{{ Request::is('due-bill-payments*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('due-bill-payments.index') }}"><i class="fa fa-credit-card"></i><span>@lang('menu.payments')</span></a>
                </li>
                <li class="{{ Request::is('client-wallet*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('client-wallet.index') }}"><i class="fa fa-piggy-bank"></i><span>@lang('menu.advance_deposit')</span></a>
                </li>
                @endcan
                @can('setup.manage')
                <li class="{{ Request::is('collectors*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('collectors.index') }}"><i class="fa fa-user-tie"></i><span>@lang('menu.collectors')</span></a>
                </li>
                @endcan
                @if (Gate::allows('reports.view') && Gate::allows('billing.collect'))
                <li class="{{ Request::is('due-bills/report*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('due-bills.report') }}"><i class="fa fa-chart-bar"></i><span>@lang('menu.billing_report')</span></a>
                </li>
                @endif
            </ul>
        </li>
        @endif

        @can('sms.send')
        <li class="dropdown menu-item-featured {{ Request::is('sMSTEMPALTES*', 'sms_log*', 'create_bulk_sms*') ? 'active' : '' }}">
            <a href="{{ Gate::allows('sms.bulk') ? route('create_bulk_sms') : route('sms_log') }}" class="nav-link has-dropdown">
                <i class="fa fa-comments"></i><span>@lang('menu.sms_messaging')</span>
            </a>
            <ul class="dropdown-menu">
                @can('sms.bulk')
                <li class="{{ Request::is('create_bulk_sms*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('create_bulk_sms') }}"><i class="fa fa-sms"></i><span>@lang('menu.bulk_sms')</span></a>
                </li>
                <li class="{{ Request::is('sMSTEMPALTES*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('sMSTEMPALTES.index') }}"><i class="fa fa-file-alt"></i><span>@lang('models/sMSTEMPALTES.plural')</span></a>
                </li>
                @endcan
                <li class="{{ Request::is('sms_log*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('sms_log') }}"><i class="fa fa-history"></i><span>@lang('models/sMSLOGS.plural')</span></a>
                </li>
            </ul>
        </li>
        @endcan

        {{-- Network --}}
        @if (Gate::any(['setup.manage', 'hotspot.use']))
        <li class="menu-header">@lang('menu.network_infrastructure')</li>
        @endif

        @can('hotspot.use')
        {{-- one entry for the whole hotspot business; its pages share a tab bar (hotspot/_nav) --}}
        <li class="menu-item-featured {{ Request::is('hotspot', 'hotspot/*', 'hotspotZones*', 'hotspotClients*', 'hotspot-payments*', 'mikrotik', 'mikrotik/*', 'cardSellers*', 'cardseller/*') ? 'active' : '' }}">
            <a href="{{ route('hotspot.hub') }}"><i class="fa fa-wifi"></i><span>@lang('menu.hotspot')</span></a>
        </li>
        @endcan

        @can('setup.manage')
        <li class="menu-item-featured {{ Request::is('packages*') ? 'active' : '' }}">
            <a href="{{ route('packages.index') }}"><i class="fa fa-box-open"></i><span>@lang('models/packages.plural')</span></a>
        </li>
        <li class="menu-item-featured {{ Request::is('areas*') ? 'active' : '' }}">
            <a href="{{ route('areas.index') }}"><i class="fa fa-map-marked-alt"></i><span>@lang('models/areas.plural')</span></a>
        </li>
        @endcan

        {{-- Office & accounts --}}
        @if (Gate::any(['inventory.manage', 'expenses.add', 'cash.close', 'profit.view', 'investments.manage', 'hr.manage']))
        <li class="menu-header">@lang('menu.section_office')</li>
        @endif

        @can('inventory.manage')
        <li class="menu-item-featured {{ Request::is('inventory*') ? 'active' : '' }}">
            <a href="{{ route('inventory.index') }}"><i class="fa fa-boxes"></i><span>@lang('menu.inventory')</span></a>
        </li>
        @endcan

        @can('expenses.add')
        <li class="menu-item-featured {{ Request::is('office-expenses*') ? 'active' : '' }}">
            <a href="{{ route('office-expenses.index') }}"><i class="fa fa-wallet"></i><span>@lang('menu.daily_expenses')</span></a>
        </li>
        @endcan

        @can('profit.view')
        <li class="menu-item-featured {{ Request::is('reports/profit*') ? 'active' : '' }}">
            <a href="{{ route('reports.profit') }}"><i class="fa fa-balance-scale"></i><span>@lang('menu.profit_loss')</span></a>
        </li>
        @endcan

        @can('cash.close')
        <li class="menu-item-featured {{ Request::is('cash-closing*') ? 'active' : '' }}">
            <a href="{{ route('cash-closing.index') }}"><i class="fa fa-cash-register"></i><span>@lang('menu.cash_closing')</span></a>
        </li>
        @endcan

        @can('hr.manage')
        <li class="dropdown menu-item-featured {{ Request::is('employees*', 'salaries*', 'salary-advances*') ? 'active' : '' }}">
            <a href="{{ route('employees.index') }}" class="nav-link has-dropdown">
                <i class="fa fa-id-badge"></i><span>@lang('menu.employees_salary')</span>
            </a>
            <ul class="dropdown-menu">
                <li class="{{ Request::is('employees*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('employees.index') }}"><i class="fa fa-users"></i><span>@lang('menu.employees')</span></a>
                </li>
                <li class="{{ Request::is('salaries') || (Request::is('salaries/*') && !Request::is('salaries/report*')) ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('salaries.index') }}"><i class="fa fa-money-check-alt"></i><span>@lang('menu.salary_sheet')</span></a>
                </li>
                <li class="{{ Request::is('salary-advances*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('salary-advances.index') }}"><i class="fa fa-hand-holding-usd"></i><span>@lang('menu.salary_advances')</span></a>
                </li>
                <li class="{{ Request::is('salaries/report*') ? 'active' : '' }}">
                    <a class="nav-link" href="{{ route('salaries.report') }}"><i class="fa fa-chart-bar"></i><span>@lang('menu.salary_report')</span></a>
                </li>
            </ul>
        </li>
        @endcan

        @can('investments.manage')
        <li class="menu-item-featured {{ Request::is('investments*') ? 'active' : '' }}">
            <a href="{{ route('investments.index') }}"><i class="fa fa-money-bill-wave"></i><span>@lang('models/investments.plural')</span></a>
        </li>
        @endcan

        {{-- Settings --}}
        @if (Gate::any(['settings.manage', 'users.manage']))
        <li class="menu-header">@lang('menu.settings')</li>
        @endif

        @can('users.manage')
        <li class="menu-item-featured {{ Request::is('users*') ? 'active' : '' }}">
            <a href="{{ route('users.index') }}"><i class="fa fa-user-shield"></i><span>@lang('menu.users_roles')</span></a>
        </li>
        <li class="menu-item-featured {{ Request::is('settings/activity-log*') ? 'active' : '' }}">
            <a href="{{ route('activity-log.index') }}"><i class="fa fa-history"></i><span>@lang('menu.activity_log')</span></a>
        </li>
        <li class="menu-item-featured {{ Request::is('settings/database-backup*') ? 'active' : '' }}">
            <a href="{{ route('db-backups.index') }}"><i class="fa fa-database"></i><span>@lang('menu.db_backup')</span></a>
        </li>
        @endcan

        @can('settings.manage')
        <li class="menu-item-featured {{ Request::is('isp-settings*') ? 'active' : '' }}">
            <a href="{{ route('isp-settings.index') }}"><i class="fa fa-sliders-h"></i><span>@lang('menu.isp_settings')</span></a>
        </li>
        <li class="menu-item-featured {{ Request::is('settings/expiry-alerts*') ? 'active' : '' }}">
            <a href="{{ route('expiry-alerts.index') }}"><i class="fa fa-bell"></i><span>@lang('menu.expiry_alerts')</span></a>
        </li>
        <li class="menu-item-featured {{ Request::is('settings/notices*') ? 'active' : '' }}">
            <a href="{{ route('notices.index') }}"><i class="fa fa-sun"></i><span>@lang('menu.daily_notices')</span></a>
        </li>
        <li class="menu-item-featured {{ Request::is('settings/scheduled-tasks*') ? 'active' : '' }}">
            <a href="{{ route('scheduled-tasks.index') }}"><i class="fa fa-clock"></i><span>@lang('menu.scheduled_tasks')</span></a>
        </li>
        @endcan

    </ul>
</aside>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const activeDropdown = document.querySelector('.sidebar-menu li.dropdown.menu-item-featured.active');
        if (activeDropdown) {
            const menu = activeDropdown.querySelector(':scope > .dropdown-menu');
            if (menu) {
                menu.style.display = 'block';
            }
        }

        document.querySelectorAll('.sidebar-menu li.dropdown.menu-item-featured').forEach(function (item) {
            const childActive = item.querySelector('.dropdown-menu li.active');
            if (childActive) {
                const menu = item.querySelector(':scope > .dropdown-menu');
                if (menu) {
                    menu.style.display = 'block';
                }
            }
        });
    });
</script>
