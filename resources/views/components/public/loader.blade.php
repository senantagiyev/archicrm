{{-- İlk ziyarət loader-i (sessiyada bir dəfə). Yalnız html.has-loader olduqda
     görünür — JS-siz / reduced-motion-da heç vaxt göstərilmir. Klik və ya
     istənilən düymə onu sürətlə bitirir. --}}
<div class="loader" data-loader-el aria-hidden="true">
    <div class="loader-sheet">
        <div class="loader-meta mono-xs">
            <span>ARCHI / CRM</span><span>{{ t_or('public.landing.sheet_facade', 'Vərəq A-01 · Fasad') }}</span><span>M 1:100</span>
        </div>
        <div class="loader-draw" data-loader-draw>
            <x-public.building id="ld" layers="lines" />
        </div>
        <p class="loader-title" data-loader-title>{{ t_lines('public.landing.loader_title', "Memarlıq\nbürosu üçün\nidarəetmə\nsistemi") }}</p>
        <ol class="loader-log mono-xs" data-loader-log>
            @foreach ([
                t_or('public.landing.module_projects_short', 'Layihələr'),
                t_or('public.landing.loader_clients', 'Müştərilər və brif'),
                t_or('public.landing.feature_estimate_title', 'Smeta və ödənişlər'),
                t_or('public.landing.module_approvals', 'Təsdiqlər'),
                t_or('public.landing.module_supervision', 'Müəllif nəzarəti'),
                t_or('public.landing.loader_ready', 'Portal hazırdır'),
            ] as $i => $row)
                <li><span>{{ sprintf('%03d', $i + 1) }}</span>{{ $row }}<em>OK</em></li>
            @endforeach
        </ol>
        <p class="loader-hint mono-xs">{{ t_or('public.landing.loader_skip', 'Keçmək üçün klikləyin') }}</p>
    </div>
    <div class="loader-scan" data-loader-scan>
        <i class="loader-band"></i>
        <i class="loader-line"></i>
        <span class="loader-pct mono-s" data-loader-pct>000%</span>
    </div>
    <i class="loader-split" data-split="t"></i>
    <i class="loader-split" data-split="b"></i>
</div>
