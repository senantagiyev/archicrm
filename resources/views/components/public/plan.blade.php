@php
    /*
     * ARCHI — orijinal mənzil planı (viewBox 640×480, 1 vahid = 20 mm).
     * Qruplar «Proses» bölməsinin 5 addımına uyğundur: data-step="1…5".
     * JS-siz / reduced-motion-da plan tam çəkilmiş görünür.
     */
    $walls = [
        // exterior (x, y, w, h)
        [60, 60, 80, 10], [220, 60, 110, 10], [410, 60, 170, 10],
        [60, 410, 90, 10], [230, 410, 70, 10], [350, 410, 110, 10], [520, 410, 60, 10],
        [60, 70, 10, 100], [60, 250, 10, 160],
        [570, 70, 10, 130], [570, 260, 10, 150],
        // interior
        [297, 70, 6, 160], [70, 227, 120, 6], [236, 227, 64, 6],
        [440, 70, 6, 90], [440, 200, 6, 50],
        [446, 250, 54, 6], [540, 250, 30, 6],
    ];
    $windows = [
        ['h', 140, 220, 60], ['h', 330, 410, 60], ['h', 150, 230, 410], ['h', 460, 520, 410],
        ['v', 170, 250, 60], ['v', 200, 260, 570],
    ];
    $rooms = [
        // Otaq adları — t_or('public.landing.plan_*'), açar yoxdursa AZ.
        [t_or('public.landing.plan_bedroom', 'YATAQ OTAĞI'), 70, 70, 227, 157, 183, 150],
        [t_or('public.landing.plan_kitchen', 'MƏTBƏX'), 303, 70, 137, 180, 371, 150],
        [t_or('public.landing.plan_bathroom', 'HAMAM'), 446, 70, 124, 180, 508, 150],
        [t_or('public.landing.plan_living', 'QONAQ OTAĞI'), 70, 233, 370, 177, 255, 330],
        [t_or('public.landing.plan_kids', 'UŞAQ OTAĞI'), 446, 256, 124, 154, 508, 340],
    ];
@endphp
<svg {{ $attributes->merge(['class' => 'plan']) }} viewBox="0 0 640 480" fill="none" aria-hidden="true" focusable="false">
    {{-- 1 · Brif: sahə, oxlar --}}
    <g class="pl-step" data-step="1">
        <rect x="30" y="30" width="580" height="410" class="pl-dash" pathLength="100"/>
        @foreach ([1 => 60, 2 => 300, 3 => 443, 4 => 575] as $n => $x)
            <line x1="{{ $x }}" y1="22" x2="{{ $x }}" y2="448" class="pl-axis" pathLength="100"/>
            <circle cx="{{ $x }}" cy="12" r="9" class="pl-thin" pathLength="100"/>
            <text x="{{ $x }}" y="16" text-anchor="middle" class="pl-txt">{{ $n }}</text>
        @endforeach
        @foreach (['A' => 65, 'B' => 230, 'C' => 415] as $l => $y)
            <line x1="22" y1="{{ $y }}" x2="618" y2="{{ $y }}" class="pl-axis" pathLength="100"/>
            <text x="12" y="{{ $y + 4 }}" text-anchor="middle" class="pl-txt">{{ $l }}</text>
        @endforeach
    </g>

    {{-- 2 · Konsept: divarlar, qapılar, pəncərələr --}}
    <g class="pl-step" data-step="2">
        <g class="pl-walls">
            @foreach ($walls as [$x, $y, $w, $h])
                <rect x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $h }}" class="pl-wall"/>
            @endforeach
        </g>
        @foreach ($windows as [$o, $a, $b, $c])
            @foreach ([0, 5, 10] as $off)
                @if ($o === 'h')
                    <line x1="{{ $a }}" y1="{{ $c + $off }}" x2="{{ $b }}" y2="{{ $c + $off }}" class="pl-thin pl-draw" pathLength="100"/>
                @else
                    <line x1="{{ $c + $off }}" y1="{{ $a }}" x2="{{ $c + $off }}" y2="{{ $b }}" class="pl-thin pl-draw" pathLength="100"/>
                @endif
            @endforeach
        @endforeach
        <path d="M190 233V279M236 233A46 46 0 0 1 190 279" class="pl-thin pl-draw" pathLength="100"/>
        <path d="M300 410V360M350 410A50 50 0 0 0 300 360" class="pl-thin pl-draw" pathLength="100"/>
        <path d="M440 160H400M440 200A40 40 0 0 1 400 160" class="pl-thin pl-draw" pathLength="100"/>
        <path d="M500 256V296M540 256A40 40 0 0 1 500 296" class="pl-thin pl-draw" pathLength="100"/>
        @foreach ($rooms as [$name, , , , , $tx, $ty])
            <text x="{{ $tx }}" y="{{ $ty }}" text-anchor="middle" class="pl-txt pl-room">{{ $name }}</text>
        @endforeach
    </g>

    {{-- 3 · Smeta: ölçülər və döşəmə örtükləri --}}
    <g class="pl-step" data-step="3">
        <line x1="60" y1="44" x2="580" y2="44" class="pl-thin pl-draw" pathLength="100"/>
        @foreach ([60, 300, 443, 580] as $x)
            <line x1="{{ $x - 4 }}" y1="48" x2="{{ $x + 4 }}" y2="40" class="pl-ink pl-draw" pathLength="100"/>
        @endforeach
        <text x="180" y="38" text-anchor="middle" class="pl-txt">4800</text>
        <text x="371" y="38" text-anchor="middle" class="pl-txt">2860</text>
        <text x="511" y="38" text-anchor="middle" class="pl-txt">2740</text>
        <line x1="44" y1="60" x2="44" y2="420" class="pl-thin pl-draw" pathLength="100"/>
        @foreach ([60, 230, 420] as $y)
            <line x1="40" y1="{{ $y + 4 }}" x2="48" y2="{{ $y - 4 }}" class="pl-ink pl-draw" pathLength="100"/>
        @endforeach
        <text x="38" y="148" text-anchor="middle" class="pl-txt" transform="rotate(-90 38 148)">3400</text>
        <text x="38" y="328" text-anchor="middle" class="pl-txt" transform="rotate(-90 38 328)">3800</text>
        {{-- mətbəx və hamam — kafel şəbəkəsi, qonaq otağı — parket --}}
        @for ($x = 323; $x < 440; $x += 20)
            <line x1="{{ $x }}" y1="174" x2="{{ $x }}" y2="227" class="pl-pat pl-draw" pathLength="100"/>
        @endfor
        @for ($y = 186; $y < 227; $y += 20)
            <line x1="303" y1="{{ $y }}" x2="440" y2="{{ $y }}" class="pl-pat pl-draw" pathLength="100"/>
        @endfor
        @for ($y = 345; $y < 405; $y += 12)
            <line x1="76" y1="{{ $y }}" x2="290" y2="{{ $y }}" class="pl-pat pl-draw" pathLength="100"/>
        @endfor
        <g class="pl-tag"><rect x="318" y="160" width="40" height="14"/><text x="338" y="170" text-anchor="middle">M-02</text></g>
        <g class="pl-tag"><rect x="90" y="318" width="40" height="14"/><text x="110" y="328" text-anchor="middle">M-01</text></g>
        <g class="pl-tag"><rect x="488" y="160" width="40" height="14"/><text x="508" y="170" text-anchor="middle">M-03</text></g>
    </g>

    {{-- 4 · Təsdiq: otaqlar razılaşdırılır --}}
    <g class="pl-step" data-step="4">
        @foreach ($rooms as [, $x, $y, $w, $h])
            <rect x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $h }}" class="pl-ok"/>
        @endforeach
        <g class="pl-stamp">
            <rect x="420" y="434" width="160" height="34"/>
            <path d="M434 451l6 6 12-13" class="pl-ink"/>
            <text x="462" y="456">{{ t_or('public.landing.plan_approved', 'TƏSDİQLƏNDİ') }}</text>
        </g>
    </g>

    {{-- 5 · Müəllif nəzarəti: mebel + obyekt qeydləri --}}
    <g class="pl-step" data-step="5">
        <path d="M96 92h92v112H96zM96 92h92v22H96z" class="pl-thin pl-draw" pathLength="100"/>
        <path d="M244 78h44v140h-44z" class="pl-thin pl-draw" pathLength="100"/>
        <path d="M310 78h122v26H310zM406 104h26v60h-26z" class="pl-thin pl-draw" pathLength="100"/>
        <circle cx="356" cy="140" r="16" class="pl-thin pl-draw" pathLength="100"/>
        <path d="M100 360h150v36H100zM100 360h150v10H100z" class="pl-thin pl-draw" pathLength="100"/>
        <path d="M150 300h56v32h-56z" class="pl-thin pl-draw" pathLength="100"/>
        <path d="M512 80h48v96h-48z" class="pl-thin pl-draw" pathLength="100"/>
        <circle cx="470" cy="216" r="12" class="pl-thin pl-draw" pathLength="100"/>
        <path d="M480 300h72v94h-72zM480 300h72v18h-72z" class="pl-thin pl-draw" pathLength="100"/>
        @foreach ([[1, 214, 120], [2, 392, 300], [3, 520, 220]] as [$n, $x, $y])
            <g class="pl-pin" style="--i: {{ $n }}">
                <rect x="{{ $x - 9 }}" y="{{ $y - 9 }}" width="18" height="18"/>
                <text x="{{ $x }}" y="{{ $y + 4 }}" text-anchor="middle">{{ $n }}</text>
            </g>
        @endforeach
    </g>
</svg>
