{{-- Activity tab of the client profile: bills, payments, advance / deposit and account events, newest first.
     Needs $activity (ClientProfileService::activity) and $billing. --}}
@php
    $cur = $billing['currency'];
    $lastDay = null;
@endphp

@if(empty($activity))
    <div class="cp-empty">
        <i class="fas fa-stream"></i>
        <p>Nothing has happened on this account yet.</p>
    </div>
@else
    <ol class="cp-feed">
        @foreach($activity as $event)
            @php($day = $event['date']->format('Y-m-d'))
            @if($day !== $lastDay)
                @php($lastDay = $day)
                <li class="cp-feed-day">
                    {{ $event['date']->isToday() ? 'Today' : ($event['date']->isYesterday() ? 'Yesterday' : $event['date']->format('d M Y')) }}
                </li>
            @endif
            <li class="cp-feed-item">
                <span class="cp-feed-ico tone-{{ $event['tone'] }}"><i class="fas {{ $event['icon'] }}"></i></span>
                <div class="cp-feed-body">
                    <div class="cp-feed-title">{{ $event['title'] }}</div>
                    @if($event['detail'])
                        <div class="cp-feed-detail">{{ $event['detail'] }}</div>
                    @endif
                </div>
                @if($event['amount'] !== null)
                    <span class="cp-feed-amount tone-{{ $event['tone'] }}">{{ $cur }}{{ number_format($event['amount'], 2) }}</span>
                @endif
            </li>
        @endforeach
    </ol>
@endif
