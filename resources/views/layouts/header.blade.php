@php($authUser = \Illuminate\Support\Facades\Auth::user())
<div class="navbar-inner">
    <div class="navbar-left">
        <a href="#" data-toggle="sidebar" class="nav-link navbar-icon-btn menu-toggle" title="Toggle Sidebar" aria-label="Toggle Sidebar">
            <i class="fas fa-bars"></i>
        </a>

        @if($authUser)
            <div class="d-none d-lg-flex align-items-center navbar-page-title">
                <span class="navbar-page-title-icon" aria-hidden="true">
                    <i class="fas fa-home"></i>
                </span>
                <span class="navbar-page-title-text">@yield('title', __('messages.dashboard_title'))</span>
            </div>
        @endif
    </div>

    @if($authUser && Gate::allows('clients.view'))
        {{-- Quick client search: type a name, customer ID or phone and jump straight to the client --}}
        <div class="navbar-center">
            <div class="nav-search" id="navSearch"
                 data-url="{{ route('clients.quick-search') }}"
                 data-list-url="{{ route('clients.index') }}"
                 data-create-url="{{ route('clients.create') }}"
                 data-currency="{{ isp_setting('currency_symbol', '৳') }}">
                <button type="button" class="nav-search-back" id="navSearchBack" aria-label="Close search">
                    <i class="fas fa-arrow-left"></i>
                </button>
                <div class="nav-search-field">
                    <i class="fas fa-search nav-search-icon" aria-hidden="true"></i>
                    <input type="search" id="navSearchInput" class="nav-search-input"
                           placeholder="{{ __('messages.quick_search_placeholder') }}"
                           autocomplete="off" spellcheck="false" maxlength="120"
                           role="combobox" aria-autocomplete="list" aria-expanded="false"
                           aria-controls="navSearchPanel" aria-label="{{ __('messages.quick_search_placeholder') }}">
                    <span class="nav-search-spinner" aria-hidden="true"></span>
                    <button type="button" class="nav-search-clear" id="navSearchClear" aria-label="Clear search">
                        <i class="fas fa-times"></i>
                    </button>
                    <kbd class="nav-search-kbd">Ctrl K</kbd>
                </div>
                <div class="nav-search-panel" id="navSearchPanel" role="listbox" hidden></div>
            </div>
        </div>
    @endif

    <div class="navbar-right">
        {{-- technician accounts have no client search or office quick actions --}}
        @if($authUser && Gate::allows('clients.view'))
            <button type="button" class="navbar-icon-btn nav-search-open-btn" id="navSearchOpen" title="{{ __('messages.quick_search_placeholder') }}" aria-label="Search clients">
                <i class="fas fa-search"></i>
            </button>

            <div class="nav-item dropdown">
                <a href="#" data-toggle="dropdown" class="nav-link navbar-icon-btn btn-quick-add"
                   title="{{ __('messages.quick_actions') }}" aria-label="{{ __('messages.quick_actions') }}" aria-expanded="false">
                    <i class="fas fa-plus"></i>
                </a>
                <div class="dropdown-menu dropdown-menu-end border-0 navbar-dropdown quick-actions-menu">
                    <div class="dropdown-header fw-bold text-muted small text-uppercase">{{ __('messages.quick_actions') }}</div>
                    <div class="quick-actions-grid">
                        {{-- only what the user's role may open (config/roles.php) --}}
                        @can('clients.manage')
                        <a class="dropdown-item" href="{{ route('clients.create') }}">
                            <span class="qa-icon" style="background:rgba(229,38,123,.12);color:#C21766"><i class="fas fa-user-plus"></i></span>
                            {{ __('messages.qa_new_client') }}
                        </a>
                        @endcan
                        @can('billing.collect')
                        <a class="dropdown-item" href="{{ route('due-bills.index') }}">
                            <span class="qa-icon" style="background:rgba(16,185,129,.12);color:#059669"><i class="fas fa-hand-holding-usd"></i></span>
                            {{ __('messages.qa_collect_bill') }}
                        </a>
                        @endcan
                        @can('billing.manage')
                        <a class="dropdown-item" href="{{ route('due-bills.generate') }}">
                            <span class="qa-icon" style="background:rgba(245,158,11,.14);color:#b45309"><i class="fas fa-file-invoice-dollar"></i></span>
                            {{ __('messages.qa_monthly_bills') }}
                        </a>
                        @endcan
                        @can('tickets.handle')
                        <a class="dropdown-item" href="{{ route('tickets.live') }}">
                            <span class="qa-icon" style="background:rgba(239,68,68,.12);color:#dc2626"><i class="fas fa-ticket-alt"></i></span>
                            {{ __('messages.qa_tickets') }}
                        </a>
                        @endcan
                        @can('sms.bulk')
                        <a class="dropdown-item" href="{{ route('create_bulk_sms') }}">
                            <span class="qa-icon" style="background:rgba(30,111,217,.12);color:#1E6FD9"><i class="fas fa-sms"></i></span>
                            {{ __('messages.qa_send_sms') }}
                        </a>
                        @endcan
                        @can('expenses.add')
                        <a class="dropdown-item" href="{{ route('office-expenses.index') }}">
                            <span class="qa-icon" style="background:rgba(19,34,79,.10);color:#13224F"><i class="fas fa-receipt"></i></span>
                            {{ __('messages.qa_expenses') }}
                        </a>
                        @endcan
                    </div>
                </div>
            </div>
        @endif

        @if($authUser && Gate::allows('chat.use') && \App\Services\TeamChat::ready())
            <a href="{{ route('chat.index') }}" class="nav-link navbar-icon-btn chat-nav-btn" id="chatNavBtn"
               data-unread-url="{{ route('chat.unread') }}" data-push-url="{{ route('chat.push.store') }}"
               data-push-key="{{ \App\Services\WebPush::keyForPage() }}" data-user="{{ $authUser->id }}" title="Team chat" aria-label="Team chat">
                <i class="fas fa-comment-dots"></i>
                <span class="chat-nav-badge" data-chat-badge hidden></span>
            </a>
        @endif

        <a href="#" class="nav-link navbar-icon-btn fullscreen-btn" id="fullscreenBtn" title="Toggle Fullscreen" aria-label="Toggle Fullscreen">
            <i class="fas fa-expand-arrows-alt"></i>
        </a>

        @if($authUser)
            <div class="nav-item dropdown user-menu">
                <a href="#" data-toggle="dropdown" class="nav-link nav-link-user" aria-expanded="false">
                    <span class="user-avatar text-uppercase">
                        {{ strtoupper(mb_substr($authUser->name ?? 'U', 0, 1)) }}
                    </span>
                    <span class="d-none d-xl-inline user-name">{{ $authUser->name }}</span>
                    <i class="fas fa-chevron-down navbar-caret"></i>
                </a>

                <div class="dropdown-menu dropdown-menu-end border-0 navbar-dropdown">
                    <div class="dropdown-header text-center pb-2 mb-1">
                        <div class="d-flex flex-column align-items-center">
                            <span class="user-avatar-lg mb-1 text-uppercase">
                                {{ strtoupper(mb_substr($authUser->name ?? 'U', 0, 1)) }}
                            </span>
                            <span class="fw-semibold text-dark d-block">{{ $authUser->name }}</span>
                            <span class="text-muted small">{{ $authUser->email }}</span>
                        </div>
                    </div>

                    <div class="px-3 py-2 lang-switch-wrapper">
                        <div class="fw-semibold text-muted small mb-2">{{ __('messages.language') }}</div>
                        <div class="d-flex gap-2">
                            <form method="POST" action="{{ route('locale.switch') }}" class="flex-grow-1 m-0">
                                @csrf
                                <input type="hidden" name="locale" value="en">
                                <button type="submit"
                                    class="btn btn-sm w-100 lang-switch-btn {{ app()->getLocale() === 'en' ? 'lang-switch-btn-active' : 'lang-switch-btn-inactive' }}">
                                    English
                                </button>
                            </form>
                            <form method="POST" action="{{ route('locale.switch') }}" class="flex-grow-1 m-0">
                                @csrf
                                <input type="hidden" name="locale" value="bn">
                                <button type="submit"
                                    class="btn btn-sm w-100 lang-switch-btn {{ app()->getLocale() === 'bn' ? 'lang-switch-btn-active' : 'lang-switch-btn-inactive' }}">
                                    বাংলা
                                </button>
                            </form>
                        </div>
                    </div>

                    <a class="dropdown-item has-icon" href="{{ route('profile.show') }}">
                        <i class="fa fa-user text-muted"></i> {{ __('messages.edit_profile') }}
                    </a>
                    <a class="dropdown-item has-icon" href="{{ route('profile.show') }}#password">
                        <i class="fa fa-lock text-muted"></i> {{ __('messages.change_password') }}
                    </a>
                    {{-- hidden until the browser can install (public/pwa/pwa.js) --}}
                    <a class="dropdown-item has-icon" href="#" role="button" data-pwa-install hidden>
                        <i class="fas fa-download text-muted"></i> {{ __('messages.install_app') }}
                    </a>
                    <div class="dropdown-divider my-2"></div>
                    <a href="{{ url('logout') }}"
                        class="dropdown-item has-icon text-danger fw-medium"
                        onclick="event.preventDefault(); localStorage.clear(); document.getElementById('logout-form').submit();">
                        <i class="fas fa-sign-out-alt"></i> Logout
                    </a>
                    <form id="logout-form" action="{{ url('/logout') }}" method="POST" class="d-none">
                        {{ csrf_field() }}
                        <input type="hidden" name="push_endpoint" id="logoutPushEndpoint">
                    </form>
                </div>
            </div>
        @else
            <div class="nav-item dropdown user-menu">
                <a href="#" data-toggle="dropdown" class="nav-link nav-link-user">
                    <span class="d-none d-lg-inline user-name px-2">{{ __('messages.common.hello') }}</span>
                </a>
                <div class="dropdown-menu dropdown-menu-end border-0 navbar-dropdown">
                    <div class="dropdown-header font-weight-bold mb-1">
                        {{ __('messages.common.login') }} / {{ __('messages.common.register') }}
                    </div>
                    <a href="{{ route('login') }}" class="dropdown-item has-icon">
                        <i class="fas fa-sign-in-alt text-muted"></i> {{ __('messages.common.login') }}
                    </a>
                    <a href="{{ route('register') }}" class="dropdown-item has-icon">
                        <i class="fas fa-user-plus text-muted"></i> {{ __('messages.common.register') }}
                    </a>
                </div>
            </div>
        @endif
    </div>
</div>
