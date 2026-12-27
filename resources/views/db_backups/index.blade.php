@extends('layouts.app')

@section('title', 'Database backup')

@section('content')
@php $size = fn ($b) => $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : number_format(max(1, $b / 1024)) . ' KB'; @endphp
<div class="bk-page">
    <x-cv-hero title="Database backup" bn="ডাটাবেজ ব্যাকআপ" icon="fa-database"
        subtitle="A copy of everything in the panel, made by itself every night. Only admins see this page.">
        <form method="POST" action="{{ route('db-backups.store') }}" onsubmit="this.querySelector('button').disabled=true">
            @csrf<button type="submit" class="cv-hbtn is-primary"><i class="fas fa-save"></i> Back up now</button>
        </form>
    </x-cv-hero>

    @if (session('bk_ok'))<div class="bk-flash" role="status"><i class="fas fa-check-circle"></i> {{ session('bk_ok') }}</div>@endif
    @if ($errors->any())<div class="bk-flash is-bad" role="alert"><i class="fas fa-exclamation-triangle"></i> {{ $errors->first() }}</div>@endif
    @if ($late)<div class="bk-flash is-bad" role="alert"><i class="fas fa-exclamation-triangle"></i> No good backup in the last {{ \App\Services\DatabaseBackups::LATE_HOURS }} hours.</div>@endif

    <h2>Where the backups are</h2>
    @forelse ($places as $p)
        <div class="bk-place {{ $p['late'] ? 'is-late' : '' }}">
            <i class="fas {{ $p['late'] ? 'fa-exclamation-circle' : 'fa-check-circle' }}"></i>
            <div>
                <b>{{ $p['place'] }}</b>
                <p>
                    @if ($p['ok_at'])
                        Last backup {{ $p['ok_at']->format('d M Y, g:i A') }} ({{ $p['ok_at']->diffForHumans() }}), {{ $size($p['size'] ?? 0) }}, {{ number_format($p['rows'] ?? 0) }} rows in {{ $p['tables'] ?? 0 }} tables
                    @else
                        No good backup yet
                    @endif
                </p>
                @if (!empty($p['error']))<p class="bk-err">Last try failed: {{ $p['error'] }}</p>@endif
            </div>
        </div>
    @empty
        <p class="bk-muted">No backup yet. Press Back up now to make the first one.</p>
    @endforelse
    <p class="bk-muted">The hosting server makes one every night at 2:30 AM. The office PC keeps its own copy, made once a day while it is on.</p>

    <h2>Files on this machine</h2>
    <p class="bk-muted">{{ $here }}. The newest of each day is kept for {{ \App\Services\DatabaseBackups::KEEP_DAYS }} days, and one a month for {{ \App\Services\DatabaseBackups::KEEP_MONTHS }} months.</p>
    @if ($files->isEmpty())
        <p class="bk-muted">No files here yet.</p>
    @else
        <div class="bk-files">
            @foreach ($files as $f)
                <div class="bk-file">
                    <span><b>{{ $f['at']->format('d M Y, g:i A') }}</b><small>{{ $size($f['size']) }}</small></span>
                    <a href="{{ route('db-backups.download', $f['name']) }}" class="bk-btn" download><i class="fas fa-download"></i> Download</a>
                </div>
            @endforeach
        </div>
    @endif

    <div class="bk-note">
        <h2>Keep in mind</h2>
        <ul>
            <li>A backup holds every client's phone, address and password. Keep a downloaded file private.</li>
            <li>To restore, open phpMyAdmin, make a new empty database and import the .sql.gz file there first. Importing into the live database replaces everything entered since the backup.</li>
            <li>Uploaded pictures (logos, receipts) are not in it, only the data.</li>
        </ul>
    </div>
</div>

<style>
    .bk-page{--navy:#13224F;--brand:#E5267B;--ink:#1B2540;--muted:#5F6985;--line:#E6E9F2;font-family:"Plus Jakarta Sans","Hind Siliguri",system-ui,sans-serif;color:var(--ink);padding:6px 4px 30px}
    .bk-page h2{font-size:17px;font-weight:800;color:var(--navy);margin:22px 0 10px}
    .bk-page form{margin:0}.bk-page p{margin:0}.bk-muted{color:var(--muted);margin-bottom:10px!important}
    .bk-flash{display:flex;gap:10px;align-items:center;padding:12px 16px;border-radius:14px;margin-bottom:12px;font-weight:600;background:#E8F8F0;color:#0E7A4D;border:1px solid #BFEBD5;overflow-wrap:anywhere}
    .bk-flash.is-bad{background:#FFF4E5;color:#8A4A00;border-color:#FFD9A8}
    .bk-place{display:flex;gap:14px;background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px 16px;margin-bottom:10px;overflow-wrap:anywhere}
    .bk-place > i{font-size:20px;color:#16A36A;margin-top:2px}.bk-place.is-late > i,.bk-err{color:#C9362D}
    .bk-files{background:#fff;border:1px solid var(--line);border-radius:14px}
    .bk-file{display:flex;gap:12px;justify-content:space-between;align-items:center;padding:10px 16px}.bk-file + .bk-file{border-top:1px solid var(--line)}
    .bk-file b,.bk-file small{display:block}.bk-file small{color:var(--muted);font-size:12.5px}
    .bk-btn{display:inline-flex;gap:8px;align-items:center;min-height:40px;padding:0 14px;border-radius:10px;border:1px solid var(--line);font-weight:700;color:var(--navy)!important;text-decoration:none!important;flex:none}
    .bk-btn:hover{border-color:var(--brand)}
    .bk-note ul{margin:0;padding-left:20px;line-height:1.7;max-width:75ch}
</style>
@endsection
