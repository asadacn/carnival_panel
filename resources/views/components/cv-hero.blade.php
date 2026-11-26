{{-- Brand page header (navy band like the dashboard and the public site).
     <x-cv-hero title="Clients" bn="ক্লায়েন্ট" subtitle="..." :chips="[['icon'=>'fa-user-check','text'=>'219 active','tone'=>'green','href'=>'?status=active']]">
        ...action buttons (use class cv-hbtn / cv-hbtn is-primary)...
     </x-cv-hero> --}}
@props(['title', 'bn' => null, 'subtitle' => null, 'icon' => 'fa-users', 'chips' => []])
<div {{ $attributes->merge(['class' => 'cv-page-hero']) }}>
    {{-- glow lives in its own clipped layer so dropdowns in the actions are not cut off --}}
    <span class="cv-ph-bg" aria-hidden="true">
        <span class="cv-ph-splash" style="width:300px;height:300px;background:#E5267B;left:-110px;top:-150px"></span>
        <span class="cv-ph-splash" style="width:260px;height:260px;background:#F7931E;right:10%;bottom:-190px"></span>
    </span>
    <div class="cv-ph-copy">
        <h1><span class="cv-ph-ic"><i class="fas {{ $icon }}"></i></span>{{ $title }}@if ($bn)<small>{{ $bn }}</small>@endif</h1>
        @if ($subtitle)<p>{{ $subtitle }}</p>@endif
        @if (count($chips))
            <div class="cv-ph-chips">
                @foreach ($chips as $chip)
                    @php $tag = !empty($chip['href']) ? 'a' : 'span'; @endphp
                    <{{ $tag }} class="cv-ph-chip is-{{ $chip['tone'] ?? 'plain' }}" @if (!empty($chip['href'])) href="{{ $chip['href'] }}" @endif>
                        @if (!empty($chip['icon']))<i class="fas {{ $chip['icon'] }}"></i>@endif{{ $chip['text'] }}
                    </{{ $tag }}>
                @endforeach
            </div>
        @endif
    </div>
    @if (trim($slot))
        <div class="cv-ph-actions">{{ $slot }}</div>
    @endif
</div>

@once
<style>
    .cv-ph-bg{position:absolute;inset:0;border-radius:inherit;overflow:hidden;pointer-events:none}
    .cv-page-hero{position:relative;z-index:2;background:#13224F;border-radius:20px;padding:22px 26px;margin-bottom:18px;display:flex;flex-wrap:wrap;gap:18px;justify-content:space-between;align-items:center;color:#fff;animation:cvPhUp .5s cubic-bezier(.2,.7,.2,1) both}
    .cv-ph-splash{position:absolute;border-radius:50%;filter:blur(64px);opacity:.36;pointer-events:none}
    .cv-ph-copy{position:relative;display:grid;gap:8px;min-width:0}
    .cv-page-hero h1{font-family:"Outfit","Hind Siliguri",system-ui,sans-serif;font-weight:800;font-size:clamp(22px,2.2vw,30px);letter-spacing:-.01em;color:#fff!important;margin:0;display:flex;align-items:center;gap:12px;flex-wrap:wrap}
    .cv-page-hero h1 small{font-family:"Hind Siliguri",sans-serif;font-size:15px;font-weight:600;color:#FF8CC0}
    .cv-ph-ic{width:40px;height:40px;border-radius:12px;display:inline-grid;place-items:center;background:#E5267B;font-size:16px;box-shadow:0 10px 22px -10px rgba(229,38,123,.9)}
    .cv-page-hero p{margin:0;color:#C9D0E8;font-size:14px}
    .cv-ph-chips{display:flex;flex-wrap:wrap;gap:7px;margin-top:2px}
    .cv-ph-chip{display:inline-flex;align-items:center;gap:7px;font-size:12.5px;font-weight:700;padding:5px 11px;border-radius:999px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.16);color:#fff!important;text-decoration:none!important;transition:background .2s}
    a.cv-ph-chip:hover{background:rgba(255,255,255,.2)}
    .cv-ph-chip i{font-size:11px}
    .cv-ph-chip.is-green i{color:#5EE0A1}.cv-ph-chip.is-red i{color:#FF8A80}.cv-ph-chip.is-amber i{color:#FFC93C}.cv-ph-chip.is-sky i{color:#8EC2FF}.cv-ph-chip.is-brand i{color:#FF8CC0}
    .cv-ph-actions{position:relative;display:flex;flex-wrap:wrap;gap:8px;align-items:center}
    .cv-hbtn{display:inline-flex;align-items:center;gap:8px;height:42px;padding:0 16px;border-radius:12px;font-weight:700;font-size:14px;text-decoration:none!important;color:#fff!important;background:rgba(255,255,255,.1)!important;border:1px solid rgba(255,255,255,.2)!important;box-shadow:none!important;transition:background .2s,transform .3s cubic-bezier(.2,.7,.2,1)}
    .cv-hbtn:hover{background:rgba(255,255,255,.2)!important;transform:translateY(-2px)}
    .cv-hbtn.is-primary{background:#E5267B!important;border-color:#E5267B!important;box-shadow:0 12px 24px -12px rgba(229,38,123,.95)!important}
    .cv-hbtn.is-primary:hover{background:#C21766!important}
    .cv-hbtn.dropdown-toggle::after{margin-left:2px}
    .cv-page-hero .dropdown-menu{z-index:1050}
    @keyframes cvPhUp{from{opacity:.001;transform:translateY(10px)}to{opacity:1;transform:none}}
    @media (prefers-reduced-motion:reduce){.cv-page-hero{animation:none}}
    @media (max-width:640px){.cv-page-hero{padding:18px}.cv-ph-actions{width:100%}}
</style>
@endonce
