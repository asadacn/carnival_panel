<div class="tm-page">
    @php
        $initials = function ($name) {
            $parts = preg_split('/\s+/', trim((string) $name)) ?: [];
            $s = mb_substr($parts[0] ?? '?', 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : '');
            return mb_strtoupper($s);
        };
        // wa.me wants the number with the country code and no "+" (01XXXXXXXXX -> 8801XXXXXXXXX)
        $waLink = function ($num) {
            $d = preg_replace('/\D+/', '', (string) $num);
            if ($d === '') return null;
            if (strlen($d) === 11 && $d[0] === '0') $d = '88' . $d;
            return 'https://wa.me/' . $d;
        };
        $palette = ['#E5267B', '#1E6FD9', '#F7931E', '#16A36A', '#7A4DE0', '#0FA3B1'];
    @endphp

    <x-cv-hero title="Technicians" bn="টেকনিশিয়ান" icon="fa-tools"
        subtitle="Field team that gets tickets. Inactive technicians stay on old tickets but leave the assign list."
        :chips="[
            ['icon' => 'fa-user-check', 'text' => $stats['active'] . ' active', 'tone' => 'green'],
            ['icon' => 'fa-ticket-alt', 'text' => $stats['open'] . ' open tickets', 'tone' => 'sky'],
            ['icon' => 'fa-check-double', 'text' => $stats['closed'] . ' closed this month', 'tone' => 'brand'],
        ]">
        <a href="{{ route('tickets.live') }}" class="cv-hbtn"><i class="fas fa-ticket-alt"></i> Tickets</a>
        <button type="button" class="cv-hbtn is-primary" wire:click="create"><i class="fas fa-plus"></i> Add technician</button>
    </x-cv-hero>

    @if (session()->has('success'))
        <div class="tm-flash is-ok" role="status"><i class="fas fa-check-circle"></i> {{ session('success') }}</div>
    @endif
    @if (session()->has('error'))
        <div class="tm-flash is-warn" role="alert"><i class="fas fa-exclamation-triangle"></i> {{ session('error') }}</div>
    @endif

    <div class="tm-kpis">
        <div class="tm-kpi" style="--c:#13224F;--bg:rgba(19,34,79,.08)">
            <span class="tm-kpi-ic"><i class="fas fa-users-cog"></i></span>
            <span class="tm-kpi-l">Technicians</span><b>{{ $stats['all'] }}</b>
            <small>{{ $stats['active'] }} active · {{ $stats['inactive'] }} inactive</small>
        </div>
        <div class="tm-kpi" style="--c:#1E6FD9;--bg:rgba(30,111,217,.1)">
            <span class="tm-kpi-ic"><i class="fas fa-ticket-alt"></i></span>
            <span class="tm-kpi-l">Open tickets</span><b>{{ $stats['open'] }}</b>
            <small>assigned to the team now</small>
        </div>
        <div class="tm-kpi" style="--c:#E0483F;--bg:rgba(224,72,63,.1)">
            <span class="tm-kpi-ic"><i class="fas fa-hourglass-end"></i></span>
            <span class="tm-kpi-l">Overdue</span><b>{{ $stats['overdue'] }}</b>
            <small>past the promised time</small>
        </div>
        <div class="tm-kpi" style="--c:#16A36A;--bg:rgba(22,163,106,.1)">
            <span class="tm-kpi-ic"><i class="fas fa-check-double"></i></span>
            <span class="tm-kpi-l">Closed this month</span><b>{{ $stats['closed'] }}</b>
            <small>since {{ now()->startOfMonth()->format('d M') }}</small>
        </div>
    </div>

    <div class="tm-grid {{ $showForm ? 'has-form' : '' }}">
        <section class="tm-card">
            <div class="tm-bar">
                <div class="tm-search">
                    <i class="fas fa-search"></i>
                    <input type="search" wire:model.debounce.300ms="search" placeholder="Search name, phone…" aria-label="Search technicians">
                </div>
                <div class="tm-seg" role="group" aria-label="Status">
                    <button type="button" class="{{ $statusFilter === '' ? 'is-on' : '' }}" wire:click="setStatusFilter('')">All <span>{{ $stats['all'] }}</span></button>
                    <button type="button" class="{{ $statusFilter === 'active' ? 'is-on' : '' }}" wire:click="setStatusFilter('active')">Active <span>{{ $stats['active'] }}</span></button>
                    <button type="button" class="{{ $statusFilter === 'inactive' ? 'is-on' : '' }}" wire:click="setStatusFilter('inactive')">Inactive <span>{{ $stats['inactive'] }}</span></button>
                </div>
            </div>

            @if ($technicians->isEmpty())
                <div class="tm-empty">
                    <span><i class="fas fa-hard-hat"></i></span>
                    @if ($stats['all'] === 0)
                        <b>No technicians yet</b>
                        <p>Add the people who go to the field. Tickets can then be assigned to them.</p>
                        <button type="button" class="tm-btn is-primary" wire:click="create"><i class="fas fa-plus"></i> Add the first technician</button>
                    @else
                        <b>Nobody matches</b>
                        <p>Try another name or phone, or show everyone.</p>
                        <button type="button" class="tm-btn" wire:click="clearFilters">Clear filters</button>
                    @endif
                </div>
            @else
                <div class="tm-list">
                    @foreach ($technicians as $t)
                        @php
                            $active = $t->status === 'active';
                            $load = $t->open_tickets ? max(6, round($t->open_tickets / $maxOpen * 100)) : 0;
                            $wa = $waLink($t->whatsapp_number);
                        @endphp
                        <article class="tm-tech {{ $active ? '' : 'is-off' }} {{ (int) $technician_id === $t->id ? 'is-editing' : '' }}" wire:key="tech-{{ $t->id }}">
                            <div class="tm-head">
                                <span class="tm-av" style="--av:{{ $palette[$t->id % count($palette)] }}">{{ $initials($t->name) }}</span>
                                <div class="tm-who">
                                    <b>{{ $t->name }}</b>
                                    <span class="tm-pill {{ $active ? 'is-on' : '' }}"><i class="fas fa-circle"></i> {{ $active ? 'Active' : 'Inactive' }}</span>
                                </div>
                                <div class="dropdown tm-more">
                                    <button type="button" class="tm-ic-btn" data-bs-toggle="dropdown" data-toggle="dropdown" aria-label="More for {{ $t->name }}"><i class="fas fa-ellipsis-v"></i></button>
                                    <div class="dropdown-menu dropdown-menu-end dropdown-menu-right">
                                        <button type="button" class="dropdown-item" wire:click="edit({{ $t->id }})"><i class="fas fa-pen"></i> Edit</button>
                                        <button type="button" class="dropdown-item" wire:click="toggleStatus({{ $t->id }})">
                                            <i class="fas {{ $active ? 'fa-user-slash' : 'fa-user-check' }}"></i> {{ $active ? 'Set inactive' : 'Set active' }}
                                        </button>
                                        <div class="dropdown-divider"></div>
                                        <button type="button" class="dropdown-item text-danger" wire:click="delete({{ $t->id }})"
                                                onclick="confirm('Delete {{ addslashes($t->name) }}?') || event.stopImmediatePropagation()"><i class="fas fa-trash"></i> Delete</button>
                                    </div>
                                </div>
                            </div>

                            <div class="tm-contacts">
                                <a href="tel:{{ $t->phone }}" class="tm-chip" title="Call"><i class="fas fa-phone-alt"></i> {{ $t->phone }}</a>
                                @if ($wa)
                                    <a href="{{ $wa }}" target="_blank" rel="noopener" class="tm-chip is-wa" title="WhatsApp {{ $t->whatsapp_number }}"><i class="fab fa-whatsapp"></i> WhatsApp</a>
                                @endif
                                @if ($t->telegram_id)
                                    <span class="tm-chip is-tg" title="Telegram ID {{ $t->telegram_id }}: gets ticket alerts"><i class="fab fa-telegram-plane"></i> {{ $t->telegram_id }}</span>
                                @else
                                    <span class="tm-chip is-muted" title="Add a Telegram ID to send ticket alerts"><i class="fab fa-telegram-plane"></i> no Telegram</span>
                                @endif
                            </div>

                            <div class="tm-load">
                                <div class="tm-load-top">
                                    <span>Workload</span>
                                    <b>{{ $t->open_tickets }} open</b>
                                </div>
                                <div class="tm-meter"><span style="width:{{ $load }}%" class="{{ $t->overdue_tickets ? 'is-late' : '' }}"></span></div>
                            </div>

                            <div class="tm-nums">
                                <a href="{{ route('tickets.live', ['tech' => $t->id]) }}" title="Show this technician's tickets">
                                    <b>{{ $t->open_tickets }}</b><span>Open</span>
                                </a>
                                <div class="{{ $t->overdue_tickets ? 'is-late' : '' }}"><b>{{ $t->overdue_tickets }}</b><span>Overdue</span></div>
                                <div><b>{{ $t->closed_this_month }}</b><span>Closed / mo</span></div>
                                <div><b>{{ $t->total_tickets }}</b><span>All time</span></div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        @if ($showForm)
            <aside class="tm-card tm-form" wire:key="tm-form">
                <div class="tm-form-head">
                    <span class="tm-kpi-ic" style="--c:#E5267B;--bg:rgba(229,38,123,.12)"><i class="fas {{ $isEdit ? 'fa-user-edit' : 'fa-user-plus' }}"></i></span>
                    <div>
                        <b>{{ $isEdit ? 'Edit technician' : 'New technician' }}</b>
                        <small>{{ $isEdit ? 'Changes show on their tickets at once.' : 'They can be assigned tickets right away.' }}</small>
                    </div>
                    <button type="button" class="tm-ic-btn" wire:click="resetForm" aria-label="Close"><i class="fas fa-times"></i></button>
                </div>

                <form wire:submit.prevent="{{ $isEdit ? 'update' : 'store' }}" class="tm-fields">
                    <label>
                        <span>Name <em>*</em></span>
                        <input type="text" wire:model.defer="name" class="@error('name') is-bad @enderror" placeholder="e.g. Rafiq Hasan" autocomplete="off">
                        @error('name') <small class="tm-err">{{ $message }}</small> @enderror
                    </label>
                    <label>
                        <span>Phone <em>*</em></span>
                        <input type="tel" wire:model.defer="phone" class="@error('phone') is-bad @enderror" placeholder="01XXXXXXXXX" autocomplete="off">
                        @error('phone') <small class="tm-err">{{ $message }}</small> @enderror
                    </label>
                    <label>
                        <span>WhatsApp number</span>
                        <input type="tel" wire:model.defer="whatsapp_number" class="@error('whatsapp_number') is-bad @enderror" placeholder="Same as phone if empty">
                        @error('whatsapp_number') <small class="tm-err">{{ $message }}</small> @enderror
                    </label>
                    <label>
                        <span>Telegram ID</span>
                        <input type="text" wire:model.defer="telegram_id" class="@error('telegram_id') is-bad @enderror" placeholder="Chat ID for ticket alerts">
                        @error('telegram_id') <small class="tm-err">{{ $message }}</small> @enderror
                    </label>
                    <div class="tm-status">
                        <span>Status</span>
                        <div class="tm-seg is-full">
                            <button type="button" class="{{ $status === 'active' ? 'is-on' : '' }}" wire:click="$set('status', 'active')"><i class="fas fa-user-check"></i> Active</button>
                            <button type="button" class="{{ $status === 'inactive' ? 'is-on' : '' }}" wire:click="$set('status', 'inactive')"><i class="fas fa-user-slash"></i> Inactive</button>
                        </div>
                        @error('status') <small class="tm-err">{{ $message }}</small> @enderror
                    </div>

                    <div class="tm-actions">
                        <button type="button" class="tm-btn" wire:click="resetForm">Cancel</button>
                        <button type="submit" class="tm-btn is-primary" wire:loading.attr="disabled">
                            <span wire:loading.remove wire:target="{{ $isEdit ? 'update' : 'store' }}"><i class="fas fa-check"></i> {{ $isEdit ? 'Update' : 'Save' }}</span>
                            <span wire:loading wire:target="{{ $isEdit ? 'update' : 'store' }}"><i class="fas fa-spinner fa-spin"></i> Saving…</span>
                        </button>
                    </div>
                </form>
            </aside>
        @endif
    </div>

    <style>
        .tm-page{--navy:#13224F;--brand:#E5267B;--ink:#1B2540;--muted:#6B7591;--line:#E6E9F2;--soft:#F5F7FC;font-family:"Plus Jakarta Sans","Hind Siliguri",system-ui,sans-serif;color:var(--ink);padding:6px 4px 30px}
        .tm-flash{display:flex;gap:10px;align-items:center;padding:12px 16px;border-radius:14px;margin-bottom:14px;font-weight:600;font-size:14px;animation:tmUp .35s ease both}
        .tm-flash.is-ok{background:#E8F8F0;color:#0E7A4D;border:1px solid #BFEBD5}
        .tm-flash.is-warn{background:#FFF4E5;color:#9A5300;border:1px solid #FFD9A8}

        .tm-kpis{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:16px}
        .tm-kpi{background:#fff;border:1px solid var(--line);border-radius:18px;padding:16px 18px;display:grid;grid-template-columns:auto 1fr;column-gap:12px;align-items:center;box-shadow:0 10px 26px -22px rgba(19,34,79,.5);animation:tmUp .45s ease both}
        .tm-kpi-ic{grid-row:span 2;width:42px;height:42px;border-radius:13px;display:grid;place-items:center;background:var(--bg);color:var(--c);font-size:16px}
        .tm-kpi-l{font-size:12.5px;font-weight:700;color:var(--muted);text-transform:uppercase;letter-spacing:.04em}
        .tm-kpi b{font-family:"Outfit",sans-serif;font-size:26px;font-weight:800;color:var(--c);line-height:1.1}
        .tm-kpi small{grid-column:1/-1;color:var(--muted);font-size:12px;margin-top:6px}

        .tm-grid{display:grid;grid-template-columns:minmax(0,1fr);gap:16px;align-items:start}
        .tm-grid.has-form{grid-template-columns:minmax(0,1fr) 360px}
        .tm-card{background:#fff;border:1px solid var(--line);border-radius:20px;box-shadow:0 14px 34px -28px rgba(19,34,79,.55)}

        .tm-bar{display:flex;flex-wrap:wrap;gap:10px;justify-content:space-between;align-items:center;padding:16px 18px;border-bottom:1px solid var(--line)}
        .tm-search{position:relative;flex:1 1 240px;max-width:360px}
        .tm-search i{position:absolute;left:14px;top:50%;transform:translateY(-50%);color:var(--muted);font-size:13px}
        .tm-search input{width:100%;height:42px;border:1px solid var(--line);border-radius:12px;padding:0 14px 0 38px;background:var(--soft);font-size:14px;outline:none;transition:border-color .2s,box-shadow .2s,background .2s}
        .tm-search input:focus{border-color:var(--brand);background:#fff;box-shadow:0 0 0 4px rgba(229,38,123,.12)}
        .tm-seg{display:inline-flex;background:var(--soft);border:1px solid var(--line);border-radius:12px;padding:3px;gap:2px}
        .tm-seg button{border:0;background:transparent;border-radius:9px;padding:7px 12px;font-size:13px;font-weight:700;color:var(--muted);display:inline-flex;gap:6px;align-items:center;transition:background .2s,color .2s}
        .tm-seg button span{font-size:11px;background:rgba(19,34,79,.08);border-radius:999px;padding:1px 7px}
        .tm-seg button.is-on{background:#fff;color:var(--navy);box-shadow:0 4px 12px -6px rgba(19,34,79,.45)}
        .tm-seg.is-full{display:flex}.tm-seg.is-full button{flex:1;justify-content:center}

        .tm-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(290px,1fr));gap:14px;padding:18px}
        .tm-tech{border:1px solid var(--line);border-radius:18px;padding:16px;display:grid;gap:14px;background:#fff;transition:transform .25s cubic-bezier(.2,.7,.2,1),box-shadow .25s,border-color .25s;animation:tmUp .4s ease both}
        .tm-tech:hover{transform:translateY(-3px);box-shadow:0 18px 30px -24px rgba(19,34,79,.6);border-color:#D5DAEA}
        .tm-tech.is-off{background:#FAFBFD}.tm-tech.is-off .tm-av{filter:grayscale(.85);opacity:.7}
        .tm-tech.is-editing{border-color:var(--brand);box-shadow:0 0 0 3px rgba(229,38,123,.14)}
        .tm-head{display:flex;gap:12px;align-items:center}
        .tm-av{width:46px;height:46px;flex:none;border-radius:14px;display:grid;place-items:center;background:var(--av);color:#fff;font-family:"Outfit",sans-serif;font-weight:800;font-size:17px;box-shadow:0 10px 20px -12px var(--av)}
        .tm-who{flex:1;min-width:0;display:grid;gap:3px}
        .tm-who b{font-family:"Outfit",sans-serif;font-size:16.5px;font-weight:700;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .tm-pill{justify-self:start;display:inline-flex;align-items:center;gap:6px;font-size:11.5px;font-weight:700;padding:2px 9px;border-radius:999px;background:#EEF0F5;color:#7A8299}
        .tm-pill i{font-size:6px}.tm-pill.is-on{background:#E8F8F0;color:#0E7A4D}
        .tm-ic-btn{width:34px;height:34px;flex:none;border:1px solid var(--line);border-radius:10px;background:#fff;color:var(--muted);display:grid;place-items:center;transition:background .2s,color .2s}
        .tm-ic-btn:hover{background:var(--soft);color:var(--navy)}
        .tm-more .dropdown-menu{border-radius:12px;border:1px solid var(--line);box-shadow:0 18px 40px -20px rgba(19,34,79,.5);padding:6px;min-width:170px}
        .tm-more .dropdown-item{border-radius:8px;font-size:13.5px;font-weight:600;display:flex;gap:10px;align-items:center;padding:8px 10px}
        .tm-more .dropdown-item i{width:14px;text-align:center;color:var(--muted)}
        .tm-more .dropdown-item.text-danger i{color:inherit}

        .tm-contacts{display:flex;flex-wrap:wrap;gap:6px}
        .tm-chip{display:inline-flex;align-items:center;gap:6px;font-size:12.5px;font-weight:600;padding:5px 10px;border-radius:9px;background:var(--soft);color:var(--ink)!important;text-decoration:none!important;border:1px solid var(--line);max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
        a.tm-chip:hover{border-color:#C9CFE0}
        .tm-chip i{color:var(--navy)}
        .tm-chip.is-wa i{color:#1FA855}.tm-chip.is-tg i{color:#229ED9}
        .tm-chip.is-muted{color:var(--muted)!important;border-style:dashed;background:#fff}.tm-chip.is-muted i{color:#AEB4C6}

        .tm-load-top{display:flex;justify-content:space-between;font-size:12px;font-weight:700;color:var(--muted);margin-bottom:6px}
        .tm-load-top b{color:var(--ink)}
        .tm-meter{height:7px;border-radius:999px;background:#EEF0F5;overflow:hidden}
        .tm-meter span{display:block;height:100%;border-radius:inherit;background:linear-gradient(90deg,#1E6FD9,#E5267B);transition:width .6s cubic-bezier(.2,.7,.2,1)}
        .tm-meter span.is-late{background:linear-gradient(90deg,#F7931E,#E0483F)}

        .tm-nums{display:grid;grid-template-columns:repeat(4,1fr);border-top:1px dashed var(--line);padding-top:12px;text-align:center}
        .tm-nums > *{display:grid;gap:1px;text-decoration:none!important;color:var(--ink)!important;border-radius:10px;padding:4px 0}
        .tm-nums a:hover{background:var(--soft)}
        .tm-nums b{font-family:"Outfit",sans-serif;font-size:18px;font-weight:800}
        .tm-nums span{font-size:11px;color:var(--muted);font-weight:600}
        .tm-nums a b{color:#1E6FD9}
        .tm-nums .is-late b{color:#E0483F}

        .tm-empty{display:grid;justify-items:center;text-align:center;gap:8px;padding:48px 20px}
        .tm-empty > span{width:64px;height:64px;border-radius:20px;display:grid;place-items:center;background:rgba(229,38,123,.1);color:var(--brand);font-size:24px;margin-bottom:6px}
        .tm-empty b{font-family:"Outfit",sans-serif;font-size:18px}
        .tm-empty p{color:var(--muted);margin:0 0 8px;max-width:380px}

        .tm-btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;height:42px;padding:0 18px;border-radius:12px;border:1px solid var(--line);background:#fff;color:var(--ink);font-weight:700;font-size:14px;transition:background .2s,transform .25s}
        .tm-btn:hover{background:var(--soft)}
        .tm-btn.is-primary{background:var(--brand);border-color:var(--brand);color:#fff;box-shadow:0 12px 24px -14px rgba(229,38,123,.95)}
        .tm-btn.is-primary:hover{background:#C21766;transform:translateY(-1px)}
        .tm-btn[disabled]{opacity:.7}

        .tm-form{position:sticky;top:84px;padding:18px;animation:tmIn .35s cubic-bezier(.2,.7,.2,1) both}
        .tm-form-head{display:flex;gap:12px;align-items:center;margin-bottom:16px}
        .tm-form-head .tm-kpi-ic{grid-row:auto}
        .tm-form-head div{flex:1;display:grid}
        .tm-form-head b{font-family:"Outfit",sans-serif;font-size:17px}
        .tm-form-head small{color:var(--muted);font-size:12.5px}
        .tm-fields{display:grid;gap:13px}
        .tm-fields label,.tm-status{display:grid;gap:6px;margin:0}
        .tm-fields label > span,.tm-status > span{font-size:12.5px;font-weight:700;color:var(--muted)}
        .tm-fields em{color:var(--brand);font-style:normal}
        .tm-fields input{height:44px;border:1px solid var(--line);border-radius:12px;padding:0 14px;font-size:14.5px;background:var(--soft);outline:none;transition:border-color .2s,box-shadow .2s,background .2s}
        .tm-fields input:focus{border-color:var(--brand);background:#fff;box-shadow:0 0 0 4px rgba(229,38,123,.12)}
        .tm-fields input.is-bad{border-color:#E0483F;background:#FFF6F5}
        .tm-err{color:#C9362D;font-size:12px;font-weight:600}
        .tm-actions{display:flex;gap:8px;justify-content:flex-end;margin-top:4px}

        @keyframes tmUp{from{opacity:.001;transform:translateY(8px)}to{opacity:1;transform:none}}
        @keyframes tmIn{from{opacity:.001;transform:translateX(14px)}to{opacity:1;transform:none}}
        @media (prefers-reduced-motion:reduce){.tm-page *{animation:none!important;transition:none!important}}
        @media (max-width:1199px){.tm-grid.has-form{grid-template-columns:minmax(0,1fr) 320px}}
        @media (max-width:991px){.tm-kpis{grid-template-columns:repeat(2,minmax(0,1fr))}.tm-grid.has-form{grid-template-columns:minmax(0,1fr)}.tm-form{position:static;order:-1}}
        @media (max-width:520px){.tm-kpis{grid-template-columns:minmax(0,1fr)}.tm-list{grid-template-columns:minmax(0,1fr);padding:12px}.tm-search{max-width:none}}
    </style>
</div>
