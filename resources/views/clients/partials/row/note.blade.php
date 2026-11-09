{{-- "Latest note" cell of /clients (the CSS for .lc-* lives in clients/index.blade.php). --}}
@php
    $latest = $client->latestComment;
    $types  = [
        'note'    => ['bg' => '#e0e7ff', 'color' => '#3730a3', 'icon' => '📝'],
        'info'    => ['bg' => '#dbeafe', 'color' => '#1d4ed8', 'icon' => 'ℹ️'],
        'success' => ['bg' => '#d1fae5', 'color' => '#065f46', 'icon' => '✅'],
        'alert'   => ['bg' => '#fee2e2', 'color' => '#991b1b', 'icon' => '⚠️'],
    ];
    $tc = $latest ? ($types[$latest->type] ?? $types['note']) : null;
@endphp
@if($latest)
    <div class="lc-cell js-open-notes" role="button" tabindex="0"
         data-id="{{ $client->id }}" data-name="{{ $client->name }}" title="Click to view all notes">
        <div class="lc-badge" style="background: {{ $tc['bg'] }}; color: {{ $tc['color'] }};">{{ $tc['icon'] }}</div>
        <div class="lc-content">
            <span class="lc-body">{{ \Illuminate\Support\Str::limit($latest->body, 55) }}</span>
            <span class="lc-meta">{{ $latest->author_name }} · {{ $latest->time_ago }}</span>
        </div>
    </div>
@else
    <span class="cl-none">—</span>
@endif
