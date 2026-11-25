{{-- Carnival town illustration: tower, fibre lines, homes and bazar. Needs the .wave/.flow/.win/.l-en/.l-bn styles of the page that includes it. --}}
<svg viewBox="0 0 560 460" role="img" aria-label="Illustration of a town connected by fibre lines to a Carnival tower sending Wi-Fi signal to homes and shops">
    {{-- paint splash background, echoing the logo --}}
    <circle cx="300" cy="210" r="190" fill="#FCE9F2"/>
    <circle cx="140" cy="120" r="70" fill="#FFC93C" opacity=".45"/>
    <circle cx="470" cy="110" r="54" fill="#1E6FD9" opacity=".18"/>
    <circle cx="440" cy="330" r="80" fill="#F7931E" opacity=".22"/>
    <circle cx="96" cy="300" r="40" fill="#22B573" opacity=".22"/>
    <circle cx="190" cy="70" r="10" fill="#E5267B"/><circle cx="520" cy="210" r="7" fill="#F7931E"/><circle cx="70" cy="200" r="6" fill="#1E6FD9"/>

    {{-- sun --}}
    <circle cx="420" cy="92" r="34" fill="#FFC93C"/>

    {{-- ground --}}
    <path d="M20 380 C 130 350, 250 368, 340 360 S 500 344, 548 358 L548 420 Q548 440 528 440 L40 440 Q20 440 20 420Z" fill="#13224F"/>
    <path d="M20 400 C 150 386, 300 402, 548 384 L548 420 Q548 440 528 440 L40 440 Q20 440 20 420Z" fill="#0F1B3D"/>

    {{-- tower --}}
    <g>
        <path d="M282 360 L300 150 L318 360" fill="none" stroke="#13224F" stroke-width="6" stroke-linejoin="round"/>
        <path d="M288 300 L312 300 M291 250 L309 250 M294 200 L306 200 M286 330 L314 270 M314 330 L286 270 M289 290 L311 230 M311 290 L289 230" stroke="#13224F" stroke-width="3"/>
        <circle cx="300" cy="142" r="11" fill="#E5267B"/>
        <circle class="wave"    cx="300" cy="142" r="34" fill="none" stroke="#E5267B" stroke-width="4"/>
        <circle class="wave w2" cx="300" cy="142" r="34" fill="none" stroke="#F7931E" stroke-width="4"/>
        <circle class="wave w3" cx="300" cy="142" r="34" fill="none" stroke="#1E6FD9" stroke-width="4"/>
    </g>

    {{-- fibre lines with moving data --}}
    <path id="f1" d="M300 352 C 250 352, 200 340, 150 318" fill="none" stroke="#E5267B" stroke-width="3" class="flow"/>
    <path id="f2" d="M300 352 C 360 352, 420 340, 455 310" fill="none" stroke="#1E6FD9" stroke-width="3" class="flow"/>
    <path id="f3" d="M300 352 C 280 370, 230 380, 210 378" fill="none" stroke="#F7931E" stroke-width="3" class="flow"/>
    <circle r="5" fill="#E5267B"><animateMotion dur="2.6s" repeatCount="indefinite"><mpath href="#f1"/></animateMotion></circle>
    <circle r="5" fill="#1E6FD9"><animateMotion dur="3s" repeatCount="indefinite" begin=".6s"><mpath href="#f2"/></animateMotion></circle>
    <circle r="5" fill="#F7931E"><animateMotion dur="2.2s" repeatCount="indefinite" begin="1s"><mpath href="#f3"/></animateMotion></circle>

    {{-- house left --}}
    <g transform="translate(78 250)">
        <rect x="0" y="40" width="120" height="86" rx="6" fill="#FFFFFF"/>
        <path d="M-10 46 L60 0 L130 46Z" fill="#E5267B"/>
        <rect x="18" y="62" width="26" height="24" rx="4" fill="#FFC93C" class="win"/>
        <rect x="76" y="62" width="26" height="24" rx="4" fill="#FFC93C" class="win d2"/>
        <rect x="47" y="90" width="26" height="36" rx="4" fill="#13224F"/>
    </g>
    {{-- shop right --}}
    <g transform="translate(392 238)">
        <rect x="0" y="30" width="120" height="102" rx="6" fill="#FFFFFF"/>
        <rect x="-6" y="18" width="132" height="22" rx="6" fill="#1E6FD9"/>
        <path d="M0 40 h20 v10 a10 10 0 0 1 -20 0Z M20 40 h20 v10 a10 10 0 0 1 -20 0Z M40 40 h20 v10 a10 10 0 0 1 -20 0Z M60 40 h20 v10 a10 10 0 0 1 -20 0Z M80 40 h20 v10 a10 10 0 0 1 -20 0Z M100 40 h20 v10 a10 10 0 0 1 -20 0Z" fill="#F7931E"/>
        <rect x="14" y="70" width="50" height="40" rx="4" fill="#FFC93C" class="win d3"/>
        <rect x="76" y="70" width="30" height="62" rx="4" fill="#13224F"/>
        <text class="l-en" x="60" y="34" text-anchor="middle" font-family="Outfit,sans-serif" font-weight="700" font-size="12" fill="#FFFFFF" letter-spacing="1.5">BAZAR</text>
        <text class="l-bn" x="60" y="35" text-anchor="middle" font-family="Hind Siliguri,sans-serif" font-weight="700" font-size="14" fill="#FFFFFF">বাজার</text>
    </g>
    {{-- small hut middle-left --}}
    <g transform="translate(186 330)">
        <rect x="0" y="20" width="54" height="44" rx="4" fill="#FFFFFF"/>
        <path d="M-6 24 L27 0 L60 24Z" fill="#22B573"/>
        <rect x="16" y="32" width="20" height="16" rx="3" fill="#FFC93C" class="win d2"/>
    </g>

    {{-- person with phone --}}
    <g transform="translate(350 330)">
        <circle cx="18" cy="0" r="10" fill="#13224F"/>
        <path d="M6 14 Q18 8 30 14 L32 50 L4 50Z" fill="#F25C54"/>
        <path d="M6 50 L8 76 M30 50 L28 76" stroke="#13224F" stroke-width="7" stroke-linecap="round"/>
        <rect x="30" y="16" width="11" height="18" rx="2" fill="#13224F" transform="rotate(-15 35 25)"/>
        <path d="M44 6 a12 12 0 0 1 8 10 M48 0 a20 20 0 0 1 12 16" fill="none" stroke="#22B573" stroke-width="3" stroke-linecap="round"/>
    </g>

    {{-- trees --}}
    <g fill="#22B573"><circle cx="48" cy="352" r="18"/><circle cx="530" cy="340" r="15"/></g>
    <g stroke="#13224F" stroke-width="4"><path d="M48 366 V384"/><path d="M530 352 V370"/></g>
</svg>
