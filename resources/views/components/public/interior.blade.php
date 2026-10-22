@php
    /*
     * ARCHI — orijinal interyer kəsiyi (bir nöqtəli perspektiv, viewBox 600×600).
     * «Eskiz → render»: xətt qatı həmişə görünür; render qatı SVG <mask> ilə
     * scroll-a bağlı açılır (mürəkkəb aşağı «axır»). Maskın ilkin forması TAM
     * örtükdür — JS-siz və reduced-motion-da render görünür.
     */
    $vp = [300, 290];
    $floor = [];
    for ($x0 = 20; $x0 <= 580; $x0 += 40) {
        $t = (450 - $vp[1]) / (520 - $vp[1]);
        $floor[] = [$x0, 520, round($vp[0] + ($x0 - $vp[0]) * $t, 1), 450];
    }
@endphp
<svg {{ $attributes->merge(['class' => 'interior']) }} viewBox="0 0 600 600" fill="none" aria-hidden="true" focusable="false">
    <defs>
        <pattern id="int-wood" width="40" height="8" patternUnits="userSpaceOnUse">
            <rect width="40" height="8" fill="#d8d2c4"/>
            <line x1="0" y1="7.5" x2="40" y2="7.5" stroke="#b7b0a2"/>
            <line x1="22" y1="0" x2="22" y2="8" stroke="#c2bcae"/>
        </pattern>
        <pattern id="int-hatch" width="5" height="5" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
            <rect width="5" height="5" fill="#e9e9e2"/>
            <line x1="0" y1="0" x2="0" y2="5" stroke="#9f9f98"/>
        </pattern>
        <clipPath id="int-window"><rect x="180" y="170" width="240" height="210"/></clipPath>
        <filter id="int-ragged" x="-10%" y="-10%" width="120%" height="140%">
            <feTurbulence type="fractalNoise" baseFrequency=".045 .055" numOctaves="4" seed="3" result="n"/>
            <feDisplacementMap in="SourceGraphic" in2="n" scale="46" xChannelSelector="R" yChannelSelector="G"/>
            <feGaussianBlur stdDeviation="1.2"/>
            <feComponentTransfer><feFuncA type="linear" slope="2.4" intercept="-.6"/></feComponentTransfer>
        </filter>
        <mask id="int-mask" maskUnits="userSpaceOnUse" x="0" y="0" width="600" height="600">
            <path d="M-40 -40H640V700Q300 760 -40 700Z" fill="#fff" filter="url(#int-ragged)" data-ink-path/>
        </mask>
    </defs>

    <g class="int-render" mask="url(#int-mask)">
        <path d="M20 60H580L480 130H120Z" fill="#efefe8"/>
        <path d="M20 60L120 130V450L20 520Z" fill="#d9d9d1"/>
        <path d="M580 60L480 130V450L580 520Z" fill="#d1d1c9"/>
        <rect x="120" y="130" width="360" height="320" fill="#e6e6df"/>
        <path d="M20 520L120 450H480L580 520Z" fill="url(#int-wood)"/>
        <g clip-path="url(#int-window)">
            <rect x="180" y="170" width="240" height="210" fill="#ecece6"/>
            <circle cx="350" cy="262" r="74" fill="#fdfe00"/>
            <path d="M180 330Q240 300 300 322T420 312V380H180Z" fill="#cfcfc7"/>
        </g>
        <path d="M300 170L240 450H360Z" fill="#fdfe00" opacity=".12"/>
        <path d="M170 490H430L460 515H140Z" fill="url(#int-hatch)"/>
        <rect x="140" y="395" width="200" height="85" fill="#1c1c1b"/>
        <rect x="128" y="410" width="16" height="70" fill="#2a2a29"/>
        <rect x="336" y="410" width="16" height="70" fill="#2a2a29"/>
        <path d="M280 170H320L312 150H288Z" fill="#1c1c1b"/>
        <rect x="380" y="466" width="100" height="10" fill="#9e9e97"/>
        <rect x="442" y="440" width="34" height="40" fill="#5b5b57"/>
        <path d="M459 440C440 410 430 380 446 360C452 392 458 410 459 440ZM459 440C470 404 488 386 500 380C494 404 480 424 459 440ZM459 440C458 400 462 372 470 350C478 380 470 414 459 440Z" fill="#2b2b2a"/>
    </g>

    <g class="int-lines">
        <path d="M20 60H580V520H20Z" pathLength="100"/>
        <path d="M120 130H480V450H120Z" pathLength="100"/>
        <line x1="20" y1="60" x2="120" y2="130" pathLength="100"/>
        <line x1="580" y1="60" x2="480" y2="130" pathLength="100"/>
        <line x1="20" y1="520" x2="120" y2="450" pathLength="100"/>
        <line x1="580" y1="520" x2="480" y2="450" pathLength="100"/>
        @foreach ($floor as [$x1, $y1, $x2, $y2])
            <line x1="{{ $x1 }}" y1="{{ $y1 }}" x2="{{ $x2 }}" y2="{{ $y2 }}" class="s" pathLength="100"/>
        @endforeach
        <path d="M180 170H420V380H180Z" pathLength="100"/>
        <line x1="260" y1="170" x2="260" y2="380" class="s" pathLength="100"/>
        <line x1="340" y1="170" x2="340" y2="380" class="s" pathLength="100"/>
        <line x1="180" y1="230" x2="420" y2="230" class="s" pathLength="100"/>
        <rect x="134" y="196" width="32" height="56" class="s" pathLength="100"/>
        <line x1="300" y1="60" x2="300" y2="150" class="s" pathLength="100"/>
        <path d="M280 170H320L312 150H288Z" pathLength="100"/>
        <path d="M170 490H430L460 515H140Z" class="s" pathLength="100"/>
        <path d="M140 395H340V480H140Z" pathLength="100"/>
        <line x1="140" y1="435" x2="340" y2="435" class="s" pathLength="100"/>
        <path d="M128 410H144V480H128Z" pathLength="100"/>
        <path d="M336 410H352V480H336Z" pathLength="100"/>
        <path d="M380 466H480V476H380ZM390 476V500M470 476V500" pathLength="100"/>
        <path d="M442 440H476V480H442Z" pathLength="100"/>
        <path d="M459 440C440 410 430 380 446 360C452 392 458 410 459 440ZM459 440C470 404 488 386 500 380C494 404 480 424 459 440ZM459 440C458 400 462 372 470 350C478 380 470 414 459 440Z" class="s" pathLength="100"/>
    </g>
</svg>
