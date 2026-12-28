{{-- Phone bottom bar: the pages used all day, one thumb away. Styles: public/css/mobile.css.
     Technicians have a single page, so they get no bar. --}}
@if(auth()->check() && !auth()->user()->isTechnician())
<nav class="m-nav d-md-none" aria-label="{{ __('messages.quick_actions') }}">
    @can('dashboard.view')
    <a href="{{ route('dashboard') }}" class="{{ request()->is('dashboard', 'home*') ? 'is-active' : '' }}">
        <i class="fas fa-home" aria-hidden="true"></i><span>{{ __('messages.nav_home') }}</span>
    </a>
    @endcan
    @if (!auth()->user()->isPanelAdmin() && Gate::allows('collection.own'))
    <a href="{{ route('collection.mine') }}" class="{{ request()->is('my-collection*') ? 'is-active' : '' }}">
        <i class="fas fa-hand-holding-usd" aria-hidden="true"></i><span>কালেকশন</span>
    </a>
    @endif
    @can('clients.view')
    <a href="{{ route('clients.index') }}" class="{{ request()->is('clients', 'clients/*') ? 'is-active' : '' }}">
        <i class="fas fa-users" aria-hidden="true"></i><span>{{ __('messages.nav_clients') }}</span>
    </a>
    @endcan
    @can('billing.collect')
    <a href="{{ route('due-bills.index') }}" class="{{ request()->is('due-bills', 'due-bills/*') ? 'is-active' : '' }}">
        <i class="fas fa-hand-holding-usd" aria-hidden="true"></i><span>{{ __('messages.nav_bills') }}</span>
    </a>
    @endcan
    @can('tickets.handle')
    <a href="{{ route('tickets.live') }}" class="{{ request()->is('tickets', 'tickets/*') ? 'is-active' : '' }}">
        <i class="fas fa-ticket-alt" aria-hidden="true"></i><span>{{ __('messages.nav_tickets') }}</span>
    </a>
    @endcan
    <button type="button" data-toggle="sidebar">
        <i class="fas fa-bars" aria-hidden="true"></i><span>{{ __('messages.nav_menu') }}</span>
    </button>
</nav>
<script>document.body.classList.add('has-m-nav');</script>
@endif
