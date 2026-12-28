{{-- bKash / Nagad instructions of this ISP, shown to its clients in the client portal (App\Services\PaymentGuide). --}}
@php
    $pg = app(\App\Services\PaymentGuide::class);
    $pay = $pg->settings($selectedIsp);
@endphp
<div class="tab-pane fade" id="payguide" role="tabpanel">
    <div class="settings-card">
        <div class="settings-card-header">
            <div>
                <h5>How clients pay: <span class="text-primary">{{ $selectedIsp->isp_name }}</span></h5>
                <p>Shown step by step to this ISP's clients in the <a href="{{ route('portal.login') }}" target="_blank" rel="noopener">client portal</a>, with their own customer ID and due amount filled in.</p>
            </div>
        </div>
        <div class="settings-card-body">
            @foreach (\App\Services\PaymentGuide::METHODS as $m => $info)
                @php $v = fn ($f) => old("pay.$m.$f", $pay[$m][$f]); @endphp
                <div class="border rounded p-3 mb-3" style="border-left:4px solid {{ $info['color'] }} !important">
                    <div class="form-check form-switch mb-3">
                        <input type="hidden" name="pay[{{ $m }}][on]" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="pay_{{ $m }}_on" name="pay[{{ $m }}][on]" value="1" @if ($v('on')) checked @endif>
                        <label class="form-check-label fw-bold" for="pay_{{ $m }}_on">{{ $info['label_en'] }}</label>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label" for="pay_{{ $m }}_type">How they pay</label>
                            <select class="form-control" id="pay_{{ $m }}_type" name="pay[{{ $m }}][type]">
                                @foreach (\App\Services\PaymentGuide::TYPES as $t => $label)<option value="{{ $t }}" @if ($v('type') === $t) selected @endif>{{ $label[0] }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="pay_{{ $m }}_number">{{ $info['label_en'] }} number</label>
                            <input type="text" inputmode="tel" class="form-control" id="pay_{{ $m }}_number" name="pay[{{ $m }}][number]" value="{{ $v('number') }}" placeholder="01XXXXXXXXX">
                            <div class="helper-text">Check it twice: clients send money here. Not used for Pay Bill.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="pay_{{ $m }}_biller">Name in the app (Pay Bill only)</label>
                            <input type="text" class="form-control" id="pay_{{ $m }}_biller" name="pay[{{ $m }}][biller]" value="{{ $v('biller') }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="pay_{{ $m }}_steps">Your own steps (optional, one per line)</label>
                            <textarea class="form-control" rows="3" id="pay_{{ $m }}_steps" name="pay[{{ $m }}][steps]" placeholder="Leave empty for the ready-made Bangla steps">{{ $v('steps') }}</textarea>
                            <div class="helper-text">{id} = customer ID, {amount} = what is due, {number} = the number above.</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</div>
