@props([
    // Unikal prefiks — eyni səhifədə iki nüsxə olanda <pattern> id-ləri toqquşmasın.
    'id' => 'bldg',
    // all   — xətlər + «render» (doldurma, ştrix, kölgə)
    // lines — yalnız xətt çertyoju (loader-də istifadə olunur)
    'layers' => 'all',
    'hotspots' => false,
])
@php
    /*
     * ARCHI — orijinal fasad çertyoju (viewBox 960×520, 1 vahid = 20 mm).
     * Hər çəkilən element pathLength="100" daşıyır: JS stroke-dashoffset 100 → 0
     * ilə xətləri «qələmlə» çəkir. Sıra = çəkiliş sırası (yerdən yuxarı).
     */
    $out = [];
    $ln = function ($x1, $y1, $x2, $y2, $c = '') use (&$out) {
        $out[] = sprintf('<line x1="%s" y1="%s" x2="%s" y2="%s" pathLength="100"%s/>', $x1, $y1, $x2, $y2, $c ? " class=\"$c\"" : '');
    };
    $pt = function ($d, $c = '') use (&$out) {
        $out[] = sprintf('<path d="%s" pathLength="100"%s/>', $d, $c ? " class=\"$c\"" : '');
    };
    $rc = function ($x, $y, $w, $h, $c = '') use ($pt) {
        $pt("M{$x} {$y}h{$w}v{$h}h-{$w}z", $c);
    };
    $ci = function ($cx, $cy, $r, $c = '') use (&$out) {
        $out[] = sprintf('<circle cx="%s" cy="%s" r="%s" pathLength="100"%s/>', $cx, $cy, $r, $c ? " class=\"$c\"" : '');
    };

    // ground
    $ln(30, 470, 930, 470);
    // terrace plinth + stair + handrail
    $pt('M90 470V410H230');
    $pt('M120 470V460H138V450H156V440H174V430H192V420H210V410');
    $ln(112, 436, 222, 378, 's');
    $ln(116, 434, 116, 462, 's');
    $ln(220, 380, 220, 408, 's');
    // main block
    $pt('M230 470V152H470V470');
    $ln(244, 152, 244, 470);
    $ln(456, 152, 456, 470);
    $rc(222, 140, 256, 12);
    $ln(244, 305, 456, 305);
    $ln(244, 315, 456, 315);
    // upper glazing
    $rc(252, 160, 196, 140, 's');
    foreach ([301, 350, 399] as $x) {
        $ln($x, 160, $x, 300, 's');
    }
    $ln(252, 185, 448, 185, 's');
    // lower ribbon window
    $rc(270, 360, 160, 40, 's');
    foreach ([310, 350, 390] as $x) {
        $ln($x, 360, $x, 400, 's');
    }
    // roof railing + stair core
    $ln(236, 128, 464, 128, 's');
    for ($x = 236; $x <= 464; $x += 19) {
        $ln($x, 128, $x, 140, 's');
    }
    $rc(268, 104, 72, 36);
    $ln(318, 114, 318, 140, 's');
    // cantilever box + louvres
    $rc(440, 200, 320, 130);
    $ln(440, 212, 760, 212, 's');
    $ln(440, 318, 760, 318, 's');
    for ($x = 452; $x <= 748; $x += 12) {
        $ln($x, 212, $x, 318, 's');
    }
    // pilotis
    foreach ([600, 740] as $x) {
        $ln($x - 4, 330, $x - 4, 470);
        $ln($x + 4, 330, $x + 4, 470);
    }
    // pavilion
    $rc(610, 372, 252, 10);
    $ln(620, 382, 620, 470);
    $ln(840, 382, 840, 470);
    foreach ([664, 708, 752, 796] as $x) {
        $ln($x, 382, $x, 470, 's');
    }
    $ln(620, 400, 840, 400, 's');
    $ln(730, 400, 730, 470, 's');
    // people (scale figures)
    foreach ([[548, 1], [512, 0.9]] as [$x, $k]) {
        $hy = 470 - 42 * $k;
        $ci($x, $hy, 5 * $k, 's');
        $ln($x, $hy + 5 * $k, $x, 470 - 18 * $k, 's');
        $ln($x, 470 - 18 * $k, $x - 5 * $k, 470, 's');
        $ln($x, 470 - 18 * $k, $x + 5 * $k, 470, 's');
        $ln($x, $hy + 10 * $k, $x - 7 * $k, $hy + 22 * $k, 's');
        $ln($x, $hy + 10 * $k, $x + 7 * $k, $hy + 21 * $k, 's');
    }
    // trees
    foreach ([[60, 380, 40], [905, 372, 46]] as [$x, $cy, $r]) {
        $pt("M{$x} 470V".($cy + 20));
        $pt("M{$x} ".($cy + 50).'L'.($x - 16).' '.($cy + 24), 's');
        $pt("M{$x} ".($cy + 38).'L'.($x + 18).' '.($cy + 12), 's');
        $pt("M{$x} ".($cy + 25).'L'.($x - 8).' '.($cy + 4), 's');
        $ci($x, $cy, $r);
        $ci($x + 4, $cy - 6, $r * 0.62, 's');
    }
    // ground hatch
    for ($x = 40; $x <= 930; $x += 14) {
        $ln($x, 470, $x - 8, 480, 's');
    }
    // dimension string
    $ln(230, 500, 840, 500, 's');
    foreach ([230, 470, 600, 740, 840] as $x) {
        $ln($x - 4, 504, $x + 4, 496);
        $ln($x, 488, $x, 506, 's');
    }
    $lines = implode('', $out);
@endphp
<svg {{ $attributes->merge(['class' => 'bldg']) }} viewBox="0 0 960 520" fill="none" aria-hidden="true" focusable="false" preserveAspectRatio="xMidYMid meet">
    @if ($layers === 'all')
        <defs>
            <pattern id="{{ $id }}-conc" width="9" height="9" patternUnits="userSpaceOnUse">
                <rect width="9" height="9" fill="#e6e6df"/>
                <circle cx="2" cy="3" r=".7" fill="#a7a7a0"/>
                <circle cx="6.5" cy="7" r=".55" fill="#bcbcb5"/>
            </pattern>
            <pattern id="{{ $id }}-hatch" width="5" height="5" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                <rect width="5" height="5" fill="#ecece5"/>
                <line x1="0" y1="0" x2="0" y2="5" stroke="#a3a39c" stroke-width="1"/>
            </pattern>
            <pattern id="{{ $id }}-glass" width="14" height="14" patternUnits="userSpaceOnUse" patternTransform="rotate(-35)">
                <rect width="14" height="14" fill="#323230"/>
                <line x1="0" y1="0" x2="0" y2="14" stroke="#4a4a47" stroke-width="3"/>
            </pattern>
        </defs>
        <g class="bldg-render">
            <rect x="30" y="470" width="900" height="14" fill="url(#{{ $id }}-hatch)"/>
            <path d="M440 470H760L800 486H470Z" fill="#111" opacity=".18"/>
            <rect x="90" y="410" width="140" height="60" fill="url(#{{ $id }}-hatch)"/>
            <rect x="230" y="152" width="240" height="318" fill="url(#{{ $id }}-conc)"/>
            <rect x="230" y="152" width="14" height="318" fill="#cdcdc5"/>
            <rect x="456" y="152" width="14" height="318" fill="#cdcdc5"/>
            <rect x="252" y="160" width="196" height="140" fill="url(#{{ $id }}-glass)"/>
            <rect x="252" y="152" width="196" height="12" fill="#111" opacity=".35"/>
            <rect x="270" y="360" width="160" height="40" fill="url(#{{ $id }}-glass)"/>
            <rect x="222" y="140" width="256" height="12" fill="#a2a29b"/>
            <rect x="244" y="305" width="212" height="10" fill="#a2a29b"/>
            <rect x="268" y="104" width="72" height="36" fill="url(#{{ $id }}-conc)"/>
            <path d="M440 330H470V372Z" fill="#111" opacity=".22"/>
            <rect x="440" y="200" width="320" height="130" fill="#1c1c1b"/>
            <g stroke="#6f6f69" stroke-width="1">
                @for ($x = 452; $x <= 748; $x += 12)
                    <line x1="{{ $x }}" y1="212" x2="{{ $x }}" y2="318"/>
                @endfor
            </g>
            <rect x="596" y="330" width="8" height="140" fill="#1c1c1b"/>
            <rect x="736" y="330" width="8" height="140" fill="#1c1c1b"/>
            <rect x="620" y="382" width="220" height="88" fill="#d3d3cb"/>
            <path d="M632 470L672 400M676 470L708 414M764 470L796 414M808 470L836 421" stroke="#f4f4ee" stroke-width="2"/>
            <rect x="708" y="400" width="44" height="70" fill="#fdfe00"/>
            <rect x="610" y="372" width="252" height="10" fill="#a2a29b"/>
            <rect x="620" y="382" width="220" height="8" fill="#111" opacity=".2"/>
            <circle cx="60" cy="380" r="40" fill="url(#{{ $id }}-hatch)" opacity=".85"/>
            <circle cx="905" cy="372" r="46" fill="url(#{{ $id }}-hatch)" opacity=".85"/>
        </g>
    @endif
    <g class="bldg-axes">
        @foreach (['A' => 230, 'B' => 470, 'C' => 600, 'D' => 740] as $axis => $x)
            <line x1="{{ $x }}" y1="36" x2="{{ $x }}" y2="512"/>
            <circle cx="{{ $x }}" cy="24" r="10"/>
            <text x="{{ $x }}" y="28" text-anchor="middle">{{ $axis }}</text>
        @endforeach
        @foreach (['+6.60' => 140, '+3.30' => 305, '±0.00' => 470] as $label => $y)
            <line x1="14" y1="{{ $y }}" x2="946" y2="{{ $y }}" class="lvl"/>
            <text x="946" y="{{ $y - 5 }}" text-anchor="end">{{ $label }}</text>
        @endforeach
        <text x="350" y="494" text-anchor="middle">4800</text>
        <text x="535" y="494" text-anchor="middle">2600</text>
        <text x="670" y="494" text-anchor="middle">2800</text>
        <text x="790" y="494" text-anchor="middle">2000</text>
    </g>
    <g class="bldg-lines">{!! $lines !!}</g>
    @if ($hotspots)
        <g class="bldg-hot">
            <rect x="345" y="226" width="12" height="12"/>
            <rect x="684" y="430" width="12" height="12"/>
        </g>
    @endif
</svg>
