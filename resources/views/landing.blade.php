{{-- Mətnlər: t_or('public.landing.*', 'AZ ehtiyat mətni') — açarlar TranslationSeeder-dədir
     (admin «Tərcümələr», qrup «public»). Açar bazada yoxdursa AZ mətni görünür. --}}
@php
    $L = fn (string $key, string $az): string => t_or('public.landing.'.$key, $az);
@endphp
<x-public-layout
    :title="$L('meta_title', 'Archi CRM — Dizayn bürosu üçün idarəetmə sistemi')"
    :description="$L('meta_description', 'Archi CRM — dizayn və memarlıq bürosu üçün idarəetmə sistemi. Layihələr, müştərilər, smeta və təsdiqlər bir yerdə.')"
    page="landing"
    :loader="true"
    footer="full"
    :nav="[
        [$L('nav_features', 'İmkanlar'), '#imkanlar'],
        [$L('nav_process', 'Proses'), '#proses'],
        [$L('nav_portal', 'Portal'), '#portal'],
    ]"
    :cta="[$L('cta', 'Daxil ol'), route('entry')]"
>
    @php
        $languagesNote = $L('languages_note', '3 dil · AZ / RU / EN');
        $modules = [
            $L('module_projects', 'Layihələr və mərhələlər'),
            $L('module_brief', 'Müştəri brifi'),
            $L('module_estimate', 'Smeta'),
            $L('module_payments', 'Ödənişlər'),
            $L('module_approvals', 'Təsdiqlər'),
            $L('module_chat', 'Layihə çatı'),
            $L('module_supervision', 'Müəllif nəzarəti'),
            $L('module_documents', 'Sənədlər'),
            $L('module_portal', 'Müştəri portalı'),
            'AZ / RU / EN',
        ];
        $features = [
            ['M4 20V8l8-5 8 5v12M9 20v-6h6v6', $L('module_projects', 'Layihələr və mərhələlər'), $L('feature_projects_text', 'Hər layihənin mərhələləri, tapşırıqları və son tarixləri var. Kim nə edir — aydın görünür.')],
            ['M8 4h8a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2M9.5 9h5M9.5 13h5M9.5 17h3', $L('module_brief', 'Müştəri brifi'), $L('feature_brief_text', 'Müştəriyə link göndərirsiniz. Sualları öz vaxtında doldurur, cavablar sistemdə saxlanılır.')],
            ['M12 3v18M17 7.5c0-1.5-2.2-2.5-5-2.5s-5 1-5 2.5S9.2 10 12 10s5 1 5 2.5-2.2 2.5-5 2.5-5-1-5-2.5', $L('feature_estimate_title', 'Smeta və ödənişlər'), $L('feature_estimate_text', 'Smeta, ödənişlər və qalıq borc bir səhifədədir. Hesablama avtomatik aparılır.')],
            ['M20 6 9 17l-5-5', $L('feature_approval_title', 'Müştəri təsdiqi'), $L('feature_approval_text', 'Qiyməti müştəriyə göndərirsiniz. O, «Razılaş» düyməsini basır — qərar tarixi ilə saxlanılır.')],
            ['M21 12a8 8 0 0 1-8 8H4l2-3a8 8 0 1 1 15-5M9 12h.01M13 12h.01M17 12h.01', $L('module_chat', 'Layihə çatı'), $L('feature_chat_text', 'Hər layihənin öz yazışması var. Komanda və müştəri eyni yerdə yazışır.')],
            ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M3 12h18M12 3c2.5 2.4 3.8 5.6 3.8 9S14.5 18.6 12 21c-2.5-2.4-3.8-5.6-3.8-9S9.5 5.4 12 3', $L('feature_languages_title', 'Üç dil'), $L('feature_languages_text', 'İnterfeys Azərbaycan, rus və ingilis dillərindədir. Hər istifadəçi öz dilini seçir.')],
        ];
        $steps = [
            [$L('step_brief', 'Brif'), $L('step_brief_text', 'Müştəriyə link göndərirsiniz. Suallara öz vaxtında cavab verir — cavablar layihənin içində saxlanılır.')],
            [$L('step_concept', 'Konsept'), $L('step_concept_text', 'Variantları portalda təqdim edirsiniz. Müştəri baxır, seçir və ya şərhlə geri qaytarır.')],
            [$L('step_estimate', 'Smeta'), $L('step_estimate_text', 'Smeta, ödənişlər və qalıq borc bir səhifədədir. Hesablama avtomatik aparılır.')],
            [$L('step_approval', 'Təsdiq'), $L('step_approval_text', 'Müştəri «Razılaş» düyməsini basır — qərar tarixi ilə birlikdə saxlanılır.')],
            [$L('step_supervision', 'Müəllif nəzarəti'), $L('step_supervision_text', 'Obyektə səfərlər, fotolar və qeydlər layihənin gündəliyində toplanır.')],
        ];
        $stepTitles = array_column($steps, 0);
        $portalLabel = $L('module_portal', 'Müştəri portalı');
    @endphp

    {{-- ═══ HERO ═══════════════════════════════════════════════════════ --}}
    <section class="hero" data-hero aria-labelledby="hero-title">
        <div class="hero-view" data-hero-view>
            <i class="ln ln-h ln--t" data-rule="x"></i><i class="ln ln-h ln--b" data-rule="x"></i>
            <i class="plus plus--tl"></i><i class="plus plus--tr"></i><i class="plus plus--bl"></i><i class="plus plus--br"></i>
            <span class="coord coord--tl mono-xs" aria-hidden="true">[0,0]</span>
            <span class="coord coord--tr mono-xs" aria-hidden="true">{{ $L('sheet_facade', 'Vərəq A-01 · Fasad') }}</span>
            <span class="coord coord--bl mono-xs" aria-hidden="true">M 1:100</span>
            <span class="coord coord--br mono-xs" aria-hidden="true" data-cad-size>A · B · C · D</span>

            <div class="hero-art cad" data-cad data-cad-label="{{ $L('cad_label', 'Seçim') }}" data-cursor="hidden">
                <x-public.building id="hero" class="hero-bldg" :hotspots="true" data-hero-bldg />
                <div class="cad-ui" aria-hidden="true">
                    <i class="cad-x"></i><i class="cad-y"></i>
                    <span class="cad-read mono-xs" data-cad-read>X:0000 Y:0000</span>
                    <span class="cad-tip mono-xs">{{ $L('cad_tip', 'Sürüklə — sahə seç') }}</span>
                    <div class="cad-sel" data-cad-sel></div>
                    <div class="cad-card" data-cad-card>
                        <span class="mono-xs" data-cad-dims>{{ $L('cad_label', 'Seçim') }}</span>
                        <p>{{ $L('cad_card', 'Qeydlər, şərhlər və təsdiqlər layihənin içində qalır.') }}</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="hero-strip">
            <div class="hero-h">
                <h1 id="hero-title" class="h-hero" data-intro-lines>{{ t_lines('public.landing.hero_title', "Daha güclü əlaqələr.\nDaha böyük layihələr.") }}</h1>
                <i class="hero-bar" aria-hidden="true" data-intro-bar></i>
            </div>
            <div class="hero-desc" data-intro-up>
                <p class="lead">{{ $L('hero_lead', 'Layihələr, müştərilər, smeta və təsdiqlər — memarlıq bürosunun bütün işi bir yerdə.') }}</p>
                <p class="mono-xs muted">{{ $languagesNote }}</p>
            </div>
        </div>

        <div class="ticker" aria-hidden="true">
            @foreach ([0, 1] as $copy)
                <ul class="ticker-track">
                    @foreach ($modules as $m)
                        <li><i class="ticker-dot"></i>{{ $m }}</li>
                    @endforeach
                </ul>
            @endforeach
        </div>
    </section>

    {{-- ═══ HAQQINDA — eskiz → render + scroll-la rənglənən mətn ═══════════ --}}
    <section class="intro sec" id="haqqinda" aria-labelledby="intro-title">
        <div class="intro-art" data-ink>
            <x-public.interior />
            <span class="coord coord--tl mono-xs" aria-hidden="true">{{ $L('section_cut', 'Kəsik 1–1') }}</span>
            <span class="coord coord--br mono-xs" aria-hidden="true">{{ $L('sketch_render', 'Eskiz → render') }}</span>
        </div>
        <div class="intro-text">
            <p class="sec-label mono-s" data-up><span>[02]</span> {{ $L('about_label', 'Sistem haqqında') }}</p>
            <h2 id="intro-title" class="sr-only">{{ $L('about_label', 'Sistem haqqında') }}</h2>
            <p class="scrub-text" data-scrub>{{ $L('about_text', 'Brifdən müəllif nəzarətinə qədər — layihənin hər addımı bir sistemdədir. Komanda tapşırıqları görür, müştəri öz portalından izləyir, qərarlar isə tarixi ilə saxlanılır.') }}</p>
            <a class="u-link mono-s" href="#proses">{{ $L('how_it_works', 'Necə işləyir') }} <span aria-hidden="true">→</span></a>
            <dl class="intro-meta">
                <div data-up><dt class="mono-xs">{{ $L('meta_for_whom', 'Kimin üçün') }}</dt><dd>{{ $L('meta_for_whom_value', 'Dizayn və memarlıq büroları') }}</dd></div>
                <div data-up><dt class="mono-xs">{{ $L('meta_participants', 'İştirakçılar') }}</dt><dd>{{ $L('meta_participants_value', 'Komanda və müştəri') }}</dd></div>
                <div data-up><dt class="mono-xs">{{ $L('meta_languages', 'Dillər') }}</dt><dd>AZ / RU / EN</dd></div>
            </dl>
        </div>
    </section>

    {{-- ═══ İMKANLAR ═══════════════════════════════════════════════════ --}}
    <section class="feats sec" id="imkanlar" aria-labelledby="feats-title">
        <div class="sec-head">
            <p class="sec-label mono-s" data-up><span>[03]</span> {{ $L('nav_features', 'İmkanlar') }}</p>
            <h2 id="feats-title" class="h-sec" data-lines>{{ $L('features_title', 'Büronun gündəlik işi üçün') }}</h2>
        </div>
        <ul class="feat-grid">
            @foreach ($features as $i => [$path, $title, $text])
                <li class="feat" data-up>
                    <span class="feat-idx mono-xs">[{{ sprintf('%02d', $i + 1) }}]</span>
                    <i class="feat-plus" aria-hidden="true"></i>
                    <svg class="feat-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $path }}" pathLength="100"/></svg>
                    <h3 class="feat-title">{{ $title }}</h3>
                    <p class="feat-text">{{ $text }}</p>
                </li>
            @endforeach
        </ul>
    </section>

    {{-- ═══ PROSES — pin-lənmiş 5 addım, plan scroll-la qurulur ════════════ --}}
    <section class="proc sec" id="proses" aria-labelledby="proc-title" data-proc>
        <div class="sec-head">
            <p class="sec-label mono-s" data-up><span>[04]</span> {{ $L('nav_process', 'Proses') }}</p>
            <h2 id="proc-title" class="h-sec" data-lines>{{ $L('process_title', 'Brifdən müəllif nəzarətinə qədər') }}</h2>
            <p class="sec-desc mono-xs" data-up>{{ implode(' → ', $stepTitles) }}</p>
        </div>
        <div class="proc-stage" data-proc-stage>
            <ol class="proc-steps">
                @foreach ($steps as $i => [$title, $text])
                    <li class="proc-step" data-proc-step>
                        <span class="proc-num" aria-hidden="true">{{ sprintf('%02d', $i + 1) }}<small>/05</small></span>
                        <h3 class="proc-title">{{ $title }}</h3>
                        <p class="proc-text">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
            <div class="proc-art">
                <x-public.plan data-proc-plan />
                <span class="coord coord--tl mono-xs" aria-hidden="true">{{ $L('plan_floor', 'Plan · 1-ci mərtəbə') }}</span>
                <span class="coord coord--br mono-xs" aria-hidden="true" data-proc-label>05 / {{ end($stepTitles) }}</span>
            </div>
            <div class="proc-bar" aria-hidden="true">
                @foreach ($stepTitles as $i => $title)
                    <span class="proc-tick" data-proc-tick><b>{{ sprintf('%02d', $i + 1) }}</b> {{ $title }}</span>
                @endforeach
                <i class="proc-progress" data-proc-progress></i>
            </div>
        </div>
    </section>

    {{-- ═══ PORTAL ═════════════════════════════════════════════════════ --}}
    <section class="portal sec" id="portal" aria-labelledby="portal-title">
        <div class="portal-text">
            <p class="sec-label mono-s" data-up><span>[05]</span> {{ $portalLabel }}</p>
            <h2 id="portal-title" class="h-sec" data-lines>{{ $L('portal_title', 'Müştəriniz üçün ayrıca portal.') }}</h2>
            <p class="lead" data-up>{{ $L('portal_lead', 'Müştəri sistemi öyrənmir — sadəcə linkə daxil olur.') }}</p>
            <ul class="portal-list">
                @foreach ([
                    $L('portal_point_1', 'Qeydiyyat yoxdur — e-poçtdakı linklə girir.'),
                    $L('portal_point_2', 'Layihənin gedişatını, sənədləri və ödənişləri görür.'),
                    $L('portal_point_3', 'Təsdiqlərini telefonundan verir.'),
                ] as $i => $item)
                    <li data-up><span class="mono-xs">{{ sprintf('%02d', $i + 1) }}</span>{{ $item }}</li>
                @endforeach
            </ul>
            <a class="u-link mono-s" href="{{ route('entry') }}">{{ $portalLabel }} <span aria-hidden="true">→</span></a>
        </div>

        <figure class="portal-demo" data-settle>
            <div class="sheet" aria-hidden="true">
                <div class="sheet-head mono-xs"><span>{{ $L('demo_head', 'Portal · Villa layihəsi') }}</span><span>{{ strtoupper(app()->getLocale()) }}</span></div>
                <div class="sheet-block">
                    <div class="sheet-row mono-xs"><span>{{ $L('demo_progress', 'Layihənin gedişatı') }}</span><span>68%</span></div>
                    <div class="sheet-track"><i class="demo-anim d-bar-fill"></i></div>
                </div>
                <div class="sheet-block demo-anim d-card">
                    <p class="sheet-title">{{ $L('demo_item', 'Yemək masası') }} <span class="sheet-price mono-s">850 AZN</span></p>
                    <p class="mono-xs muted">{{ $L('demo_waiting', 'Təsdiqinizi gözləyir') }}</p>
                    <div class="sheet-btns">
                        <span class="demo-anim d-btn-wait sheet-btn">{{ $L('demo_approve', 'Razılaş') }}</span>
                        <span class="demo-anim d-btn-done sheet-btn is-done">{{ $L('demo_approved', 'Razılaşdı ✓') }}</span>
                        <span class="demo-anim d-tap sheet-tap"></span>
                    </div>
                </div>
                <div class="sheet-chat demo-anim d-chat">
                    <span class="sheet-av">A</span>
                    <p>{{ $L('demo_chat', 'Təşəkkürlər. Sifarişi bu gün veririk.') }}</p>
                </div>
            </div>
            <figcaption class="mono-xs muted">{{ $L('demo_caption', 'Müştəri portalı — belə görünür') }}</figcaption>
        </figure>
    </section>

    {{-- ═══ CTA ════════════════════════════════════════════════════════ --}}
    <section class="cta sec" aria-labelledby="cta-title">
        <span class="coord coord--tl mono-xs" aria-hidden="true">[0,0]</span>
        <span class="coord coord--tr mono-xs" aria-hidden="true">[1,0]</span>
        <span class="coord coord--bl mono-xs" aria-hidden="true">[0,1]</span>
        <span class="coord coord--br mono-xs" aria-hidden="true">[1,1]</span>
        <h2 id="cta-title" class="h-cta" data-lines>{{ $L('cta_title', 'Büronuzun bütün işi bir yerdə.') }}</h2>
        <div class="cta-act" data-up>
            <x-public.btn :href="route('entry')" variant="ink" :magnetic="true">{{ $L('cta', 'Daxil ol') }}</x-public.btn>
            <span class="mono-xs muted">{{ $languagesNote }}</span>
        </div>
    </section>
</x-public-layout>
