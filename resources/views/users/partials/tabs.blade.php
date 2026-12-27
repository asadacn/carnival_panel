<nav class="us-tabs" aria-label="Users and roles">
    <a href="{{ route('users.index') }}" @if (request()->routeIs('users.index')) class="is-on" aria-current="page" @endif><i class="fas fa-users me-1"></i> Users</a>
    <a href="{{ route('users.roles.index') }}" @if (request()->routeIs('users.roles.*')) class="is-on" aria-current="page" @endif><i class="fas fa-user-shield me-1"></i> Roles & permissions</a>
</nav>
