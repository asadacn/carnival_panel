<div class="mt-page">
    @php
        $prioLabel = ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'];
        $waLink = function ($num) {
            $k = \App\Services\ClientMerger::phoneKey($num);
            return $k ? 'https://wa.me/880' . $k : null;
        };
        $list = $tab === 'done' ? $done : $active;
    @endphp

    @if (!$technician)
        <div class="mt-empty is-warn">
            <span><i class="fas fa-user-cog"></i></span>
            <b>Your account is not linked to a technician</b>
            <p>Ask the office to open Users &amp; roles, edit your account, choose the Technician role and pick your name.</p>
        </div>
    @else
        <header class="mt-head">
            <div>
                <small>{{ now()->format('l, d M') }}</small>
                <h1>Hi, {{ \Illuminate\Support\Str::before($technician->name, ' ') ?: $technician->name }} <span>👋</span></h1>
            </div>
            <div class="mt-stats">
                <div><b>{{ $active->count() }}</b><span>Open</span></div>
                <div class="{{ $overdue ? 'is-late' : '' }}"><b>{{ $overdue }}</b><span>Late</span></div>
                <div class="is-good"><b>{{ $done->count() }}</b><span>Done today</span></div>
            </div>
        </header>

        <div class="mt-tabs" role="tablist">
            <button type="button" class="{{ $tab === 'active' ? 'is-on' : '' }}" wire:click="setTab('active')">To do <em>{{ $active->count() }}</em></button>
            <button type="button" class="{{ $tab === 'done' ? 'is-on' : '' }}" wire:click="setTab('done')">Done today <em>{{ $done->count() }}</em></button>
        </div>

        @forelse ($list as $t)
            @php
                $c = $t->client;
                $late = $t->overdue_minutes;
                $left = $t->minutes_left;
                $open = $panel[$t->id] ?? null;
                $wa = $c ? $waLink($c->contact) : null;
                $map = \App\Http\Livewire\TechTickets::mapLink($c);
                $used = $t->relationLoaded('supplyMovements') ? $t->supplyMovements : collect();
            @endphp
            <article class="mt-card is-{{ $t->priority }} {{ $late > 0 && !$t->is_closed ? 'is-late' : '' }}" wire:key="mt-{{ $t->id }}">
                <div class="mt-top">
                    <span class="mt-id">#{{ $t->id }}</span>
                    <span class="mt-type">{{ $t->typeName() }}</span>
                    <span class="mt-prio is-{{ $t->priority }}">{{ $prioLabel[$t->priority] ?? ucfirst($t->priority) }}</span>
                </div>

                @if (!$t->is_closed)
                    <div class="mt-time">
                        @if ($late > 0)
                            <i class="fas fa-exclamation-circle"></i> Late by {{ \App\Models\Ticket::humanMinutes($late) }}
                        @elseif ($left !== null)
                            <i class="far fa-clock"></i> Finish within {{ \App\Models\Ticket::humanMinutes($left) }}
                        @else
                            <i class="far fa-clock"></i> Opened {{ $t->created_at->diffForHumans() }}
                        @endif
                    </div>
                @else
                    <div class="mt-time is-done"><i class="fas fa-check-circle"></i> Closed at {{ optional($t->closed_at)->format('h:i A') }}</div>
                @endif

                <div class="mt-client">
                    <b>{{ $c->name ?? 'Client deleted' }}</b>
                    <small>{{ $c && $c->username ? 'ID ' . $c->username : 'ID pending' }}@if ($c && $c->package) · {{ $c->package }}@endif</small>
                    @if ($c && $c->address)<p><i class="fas fa-map-marker-alt"></i> {{ $c->address }}</p>@endif
                    @if ($c)
                        @php $located = (bool) \App\Support\Geo::parse($c->gps_location); @endphp
                        <button type="button" class="mt-locate {{ $located ? 'is-set' : '' }}" onclick="mtLocate(this, {{ $t->id }}, {{ $located ? 'true' : 'false' }})">
                            <i class="fas {{ $located ? 'fa-check' : 'fa-crosshairs' }}"></i> <span>{{ $located ? 'Location saved. Save again' : 'I am at the house: save location' }}</span>
                        </button>
                    @endif
                </div>

                @if (trim((string) $t->description) !== '')
                    <p class="mt-desc">{{ $t->description }}</p>
                @endif

                @if ($c)
                    <div class="mt-contact">
                        @if ($c->contact)<a href="tel:{{ preg_replace('/[^\d+]/', '', $c->contact) }}" class="mt-cbtn is-call"><i class="fas fa-phone-alt"></i> Call</a>@endif
                        @if ($wa)<a href="{{ $wa }}" target="_blank" rel="noopener" class="mt-cbtn is-wa"><i class="fab fa-whatsapp"></i> WhatsApp</a>@endif
                        @if ($map)<a href="{{ $map }}" target="_blank" rel="noopener" class="mt-cbtn is-map"><i class="fas fa-directions"></i> Map</a>@endif
                    </div>
                @endif

                @if ($used->count())
                    <div class="mt-used">
                        <span><i class="fas fa-boxes"></i> Used:</span>
                        @foreach ($used as $m)
                            <em>{{ \App\Models\InventoryItem::qty(abs($m->quantity)) }} {{ optional($m->item)->unit }} {{ optional($m->item)->name }}
                                @if (!$t->is_closed)<button type="button" wire:click="returnSupply({{ $m->id }})" onclick="confirm('Put this back in stock?') || event.stopImmediatePropagation()" title="Typed by mistake: put back">×</button>@endif
                            </em>
                        @endforeach
                    </div>
                @endif

                @if (!$t->is_closed)
                    <div class="mt-actions">
                        <button type="button" wire:click="arrived({{ $t->id }})"><i class="fas fa-map-pin"></i><span>Reached</span></button>
                        <button type="button" class="{{ $open === 'note' ? 'is-on' : '' }}" wire:click="openPanel({{ $t->id }}, 'note')"><i class="fas fa-comment"></i><span>Note</span></button>
                        @if ($items->count())
                            <button type="button" class="{{ $open === 'supplies' ? 'is-on' : '' }}" wire:click="openPanel({{ $t->id }}, 'supplies')"><i class="fas fa-boxes"></i><span>Supplies</span></button>
                        @endif
                        @if (\App\Services\TeamChat::ready() && Gate::allows('chat.use'))
                            <a href="{{ route('chat.ticket', $t->id) }}" class="mt-chat"><i class="fas fa-comment-dots"></i><span>Chat</span></a>
                        @endif
                        <button type="button" class="is-close {{ $open === 'close' ? 'is-on' : '' }}" wire:click="openPanel({{ $t->id }}, 'close')"><i class="fas fa-check"></i><span>Close</span></button>
                    </div>

                    @if ($open === 'note')
                        <div class="mt-panel">
                            <textarea wire:model.defer="note.{{ $t->id }}" rows="3" maxlength="1000" placeholder="What did you find? e.g. fiber cut near the pole"></textarea>
                            <button type="button" class="mt-go" wire:click="addNote({{ $t->id }})" wire:loading.attr="disabled"><i class="fas fa-paper-plane"></i> Save note</button>
                        </div>
                    @elseif ($open === 'supplies')
                        <div class="mt-panel">
                            <select wire:model.defer="supplyItem.{{ $t->id }}">
                                <option value="">What did you use?</option>
                                @foreach ($items as $it)
                                    <option value="{{ $it->id }}">{{ $it->name }} ({{ $it->stockLabel() }} left)</option>
                                @endforeach
                            </select>
                            <div class="mt-row">
                                <input type="number" step="0.01" min="0" inputmode="decimal" wire:model.defer="supplyQty.{{ $t->id }}" placeholder="How much">
                                <button type="button" class="mt-go" wire:click="useSupply({{ $t->id }})" wire:loading.attr="disabled"><i class="fas fa-plus"></i> Add</button>
                            </div>
                        </div>
                    @elseif ($open === 'close')
                        <div class="mt-panel">
                            <label>What did you do? <em>*</em></label>
                            <textarea wire:model.defer="closeNote.{{ $t->id }}" rows="3" maxlength="500" placeholder="e.g. patch cord bodlaisi, speed thik ase"></textarea>
                            @error('closeNote.' . $t->id)<small class="mt-err">{{ $message }}</small>@enderror
                            <label class="mt-check"><input type="checkbox" wire:model="sendSms.{{ $t->id }}"> Send SMS to the client</label>
                            @if ($sendSms[$t->id] ?? true)
                                <textarea wire:model.defer="closeSms.{{ $t->id }}" rows="2" maxlength="300" placeholder="Empty = standard SMS: আপনার টিকেট (#{{ $t->id }}) সমাধান সম্পন্ন হয়েছে। ধন্যবাদ!"></textarea>
                                @if ($aiEnabled)
                                    <button type="button" class="mt-ai" wire:click="aiCloseSms({{ $t->id }})" wire:loading.attr="disabled" wire:target="aiCloseSms">
                                        <span wire:loading.remove wire:target="aiCloseSms"><i class="fas fa-magic"></i> Write the SMS with AI</span>
                                        <span wire:loading wire:target="aiCloseSms"><i class="fas fa-spinner fa-spin"></i> Writing…</span>
                                    </button>
                                @endif
                            @endif
                            <button type="button" class="mt-go is-close" wire:click="close({{ $t->id }})" wire:loading.attr="disabled" wire:target="close"
                                    onclick="confirm('Close ticket #{{ $t->id }}?') || event.stopImmediatePropagation()">
                                <i class="fas fa-check-circle"></i> Close ticket
                            </button>
                        </div>
                    @endif
                @endif

                @if ($t->timeline->count())
                    <ul class="mt-log">
                        @foreach ($t->timeline as $line)
                            <li><b>{{ $line->action }}</b> {{ \Illuminate\Support\Str::limit((string) $line->note, 90) }} <small>{{ $line->created_at->diffForHumans() }}</small></li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @empty
            <div class="mt-empty">
                <span><i class="fas {{ $tab === 'done' ? 'fa-mug-hot' : 'fa-check-double' }}"></i></span>
                <b>{{ $tab === 'done' ? 'Nothing closed yet today' : 'No tickets for you right now' }}</b>
                <p>{{ $tab === 'done' ? 'Tickets you close today show here.' : 'New tickets the office assigns to you appear here.' }}</p>
            </div>
        @endforelse
    @endif

    <div class="mt-toasts" id="mtToasts" aria-live="polite"></div>

    <style>
        .mt-page{--navy:#13224F;--brand:#E5267B;--ink:#1B2540;--muted:#6B7591;--line:#E6E9F2;--soft:#F5F7FC;max-width:640px;margin:0 auto;padding:4px 2px 90px;font-family:"Plus Jakarta Sans","Hind Siliguri",system-ui,sans-serif;color:var(--ink)}
        .mt-head{background:var(--navy);color:#fff;border-radius:22px;padding:18px;margin-bottom:12px;position:relative;overflow:hidden}
        .mt-head::before{content:"";position:absolute;width:220px;height:220px;border-radius:50%;background:#E5267B;filter:blur(70px);opacity:.35;right:-80px;top:-110px}
        .mt-head small{color:#C9D0E8;font-size:12.5px;position:relative}
        .mt-head h1{font-family:"Outfit",sans-serif;font-size:24px;font-weight:800;margin:2px 0 14px;color:#fff!important;position:relative}
        .mt-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;position:relative}
        .mt-stats div{background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.14);border-radius:14px;padding:10px;text-align:center;display:grid}
        .mt-stats b{font-family:"Outfit",sans-serif;font-size:24px;line-height:1.1}
        .mt-stats span{font-size:11.5px;color:#C9D0E8;font-weight:600}
        .mt-stats .is-late b{color:#FF8A80}.mt-stats .is-good b{color:#5EE0A1}

        .mt-tabs{display:flex;background:#fff;border:1px solid var(--line);border-radius:14px;padding:4px;gap:4px;margin-bottom:12px;position:sticky;top:64px;z-index:5;box-shadow:0 10px 20px -18px rgba(19,34,79,.6)}
        .mt-tabs button{flex:1;border:0;background:transparent;border-radius:10px;padding:10px;font-weight:700;color:var(--muted);font-size:14px}
        .mt-tabs button em{font-style:normal;font-size:11.5px;background:rgba(19,34,79,.08);border-radius:999px;padding:1px 8px;margin-left:4px}
        .mt-tabs button.is-on{background:var(--navy);color:#fff}
        .mt-tabs button.is-on em{background:rgba(255,255,255,.2)}

        .mt-card{background:#fff;border:1px solid var(--line);border-left:5px solid #94A3B8;border-radius:18px;padding:14px;margin-bottom:12px;display:grid;gap:10px;box-shadow:0 12px 26px -24px rgba(19,34,79,.6);animation:mtIn .3s ease both}
        .mt-card.is-high{border-left-color:#E0483F}.mt-card.is-medium{border-left-color:#F7931E}.mt-card.is-low{border-left-color:#16A36A}
        .mt-card.is-late{background:linear-gradient(180deg,#FFF6F5,#fff 40%)}
        .mt-top{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
        .mt-id{font-family:"Outfit",sans-serif;font-weight:800;color:#1E6FD9;font-size:17px}
        .mt-type{font-weight:700;font-size:14px;flex:1}
        .mt-prio{font-size:11.5px;font-weight:800;padding:3px 9px;border-radius:999px;background:#EEF0F5;color:var(--muted)}
        .mt-prio.is-high{background:#FEE4E2;color:#B42318}.mt-prio.is-medium{background:#FFF1DE;color:#B54708}.mt-prio.is-low{background:#E8F8F0;color:#0E7A4D}
        .mt-time{font-size:13px;font-weight:700;color:var(--muted)}
        .mt-card.is-late .mt-time{color:#E0483F}
        .mt-time.is-done{color:#16A36A}
        .mt-client b{font-size:16.5px;display:block}
        .mt-client small{color:var(--muted);font-size:12.5px}
        .mt-client p{margin:6px 0 0;font-size:14px;line-height:1.45}
        .mt-client p i{color:var(--brand);margin-right:4px}
        .mt-desc{margin:0;padding:10px 12px;border-radius:12px;background:var(--soft);font-size:14px;line-height:1.5}
        .mt-contact{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
        .mt-cbtn{height:46px;border-radius:13px;display:inline-flex;align-items:center;justify-content:center;gap:7px;font-weight:700;font-size:14px;text-decoration:none!important;border:1px solid var(--line)}
        .mt-cbtn.is-call{background:#16A36A;color:#fff!important;border-color:#16A36A}
        .mt-cbtn.is-wa{background:#E9FBF0;color:#128C4A!important;border-color:#BFEBD5}
        .mt-cbtn.is-map{background:#EEF4FF;color:#1E6FD9!important;border-color:#C9DCFB}
        .mt-used{display:flex;flex-wrap:wrap;gap:6px;align-items:center;font-size:12.5px}
        .mt-used > span{color:var(--muted);font-weight:700}
        .mt-used em{font-style:normal;background:var(--soft);border:1px solid var(--line);border-radius:999px;padding:3px 4px 3px 10px;display:inline-flex;align-items:center;gap:4px}
        .mt-used em button{border:0;background:#FEE4E2;color:#B42318;border-radius:50%;width:20px;height:20px;line-height:1;font-weight:800}
        .mt-actions{display:grid;grid-template-columns:repeat(auto-fit,minmax(52px,1fr));gap:6px}
        .mt-actions .mt-chat{text-decoration:none}
        .mt-actions button,.mt-actions .mt-chat{height:54px;border:1px solid var(--line);background:#fff;border-radius:13px;display:grid;place-items:center;align-content:center;gap:2px;color:var(--navy);font-size:12px;font-weight:700}
        .mt-actions button i{font-size:15px}
        .mt-actions button.is-on{border-color:var(--navy);background:var(--soft)}
        .mt-actions button.is-close{background:var(--brand);border-color:var(--brand);color:#fff}
        .mt-panel{display:grid;gap:8px;padding:12px;border-radius:14px;background:var(--soft);border:1px solid var(--line);animation:mtIn .25s ease both}
        .mt-panel label{font-size:13px;font-weight:700;color:var(--muted);margin:0}
        .mt-panel label em{color:var(--brand);font-style:normal}
        .mt-panel textarea,.mt-panel select,.mt-panel input[type=number]{width:100%;border:1px solid var(--line);border-radius:12px;padding:10px 12px;font-size:16px;background:#fff;font-family:inherit}
        .mt-panel select,.mt-panel input[type=number]{height:48px}
        .mt-row{display:flex;gap:8px}.mt-row input{flex:1}
        .mt-check{display:flex!important;gap:8px;align-items:center;color:var(--ink)!important;font-weight:600!important}
        .mt-check input{width:20px;height:20px}
        .mt-go{height:48px;border:0;border-radius:12px;background:var(--navy);color:#fff;font-weight:700;padding:0 18px;display:inline-flex;align-items:center;justify-content:center;gap:8px}
        .mt-go.is-close{background:#16A36A;width:100%}
        .mt-go[disabled]{opacity:.7}
        .mt-ai{height:42px;border:0;border-radius:12px;color:#fff;font-weight:700;background:linear-gradient(90deg,#7A4DE0,#E5267B)}
        .mt-err{color:#C9362D;font-weight:600}
        .mt-log{list-style:none;margin:0;padding:8px 0 0;border-top:1px dashed var(--line);display:grid;gap:4px;font-size:12.5px;color:var(--muted)}
        .mt-log b{color:var(--ink)}
        .mt-empty{display:grid;justify-items:center;text-align:center;gap:6px;padding:40px 16px;background:#fff;border:1px solid var(--line);border-radius:18px}
        .mt-empty > span{width:60px;height:60px;border-radius:18px;display:grid;place-items:center;background:rgba(22,163,106,.1);color:#16A36A;font-size:24px}
        .mt-empty.is-warn > span{background:rgba(247,147,30,.14);color:#E07B0B}
        .mt-empty p{color:var(--muted);margin:0;max-width:380px}
        .mt-toasts{position:fixed;left:50%;bottom:18px;transform:translateX(-50%);z-index:2000;display:grid;gap:8px;width:min(92vw,520px)}
        .mt-toast{padding:12px 16px;border-radius:14px;color:#fff;font-weight:600;font-size:14px;box-shadow:0 16px 30px -16px rgba(0,0,0,.5);animation:mtIn .25s ease both}
        .mt-toast.is-success{background:#16A36A}.mt-toast.is-warning{background:#E07B0B}.mt-toast.is-error{background:#E0483F}.mt-toast.is-info{background:var(--navy)}
        .mt-locate{display:inline-flex;align-items:center;gap:8px;min-height:40px;margin-top:8px;padding:8px 14px;border:1.5px dashed #F0A7C8;border-radius:11px;background:#FEF4F9;color:#B81860;font-size:13px;font-weight:700}
        .mt-locate.is-set{border:1.5px solid #CDEBD8;background:#F0FAF4;color:#137A3E}
        .mt-locate:disabled{opacity:.7}
        @keyframes mtIn{from{opacity:.001;transform:translateY(6px)}to{opacity:1;transform:none}}
        @media (prefers-reduced-motion:reduce){.mt-page *{animation:none!important}}
    </style>

    <script>
        // asks the phone for a few seconds and keeps the most accurate reading
        window.mtLocate = function (btn, ticketId, had) {
            if (btn.disabled) return;
            var say = function (m) { window.dispatchEvent(new CustomEvent('mt-toast', { detail: { type: 'error', message: m } })); };
            if (!navigator.geolocation || !window.isSecureContext) { say('This phone cannot share its location here. Open the panel with https://.'); return; }
            if (had && !confirm('Are you at the client\'s house now? This replaces the saved location.')) return;
            var label = btn.querySelector('span'), before = label.textContent, best = null, done = false, watch;
            btn.disabled = true; label.textContent = 'Finding your location…';
            function finish(err) {
                if (done) return; done = true;
                navigator.geolocation.clearWatch(watch);
                btn.disabled = false; label.textContent = before;
                if (!best) { say(err && err.code === 1 ? 'Location is blocked. Allow it for this site in the browser settings.' : 'No location found. Turn GPS on, go outside and try again.'); return; }
                window.livewire.find(btn.closest('[wire\\:id]').getAttribute('wire:id')).call('saveLocation', ticketId, best.latitude, best.longitude, best.accuracy);
            }
            watch = navigator.geolocation.watchPosition(function (p) {
                if (!best || p.coords.accuracy < best.accuracy) best = p.coords;
                if (best.accuracy <= 15) finish();
            }, finish, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
            setTimeout(finish, 12000);
        };
        window.addEventListener('mt-toast', function (e) {
            var box = document.getElementById('mtToasts');
            if (!box) return;
            var el = document.createElement('div');
            el.className = 'mt-toast is-' + (e.detail.type || 'info');
            el.textContent = e.detail.message;
            box.appendChild(el);
            setTimeout(function () { el.remove(); }, 4500);
        });
    </script>
</div>
