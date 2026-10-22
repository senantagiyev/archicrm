<x-public-layout
    title="Archi CRM — Dizayn bürosu üçün idarəetmə sistemi"
    description="Archi CRM — dizayn və memarlıq bürosu üçün idarəetmə sistemi. Layihələr, müştərilər, smeta və təsdiqlər bir yerdə."
    page="landing"
    :loader="true"
    footer="full"
    :nav="[['İmkanlar', '#imkanlar'], ['Proses', '#proses'], ['Portal', '#portal']]"
    :cta="['Daxil ol', route('entry')]"
>
    @php
        $modules = ['Layihələr və mərhələlər', 'Müştəri brifi', 'Smeta', 'Ödənişlər', 'Təsdiqlər', 'Layihə çatı', 'Müəllif nəzarəti', 'Sənədlər', 'Müştəri portalı', 'AZ / RU / EN'];
        $features = [
            ['M4 20V8l8-5 8 5v12M9 20v-6h6v6', 'Layihələr və mərhələlər', 'Hər layihənin mərhələləri, tapşırıqları və son tarixləri var. Kim nə edir — aydın görünür.'],
            ['M8 4h8a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2M9.5 9h5M9.5 13h5M9.5 17h3', 'Müştəri brifi', 'Müştəriyə link göndərirsiniz. Sualları öz vaxtında doldurur, cavablar sistemdə saxlanılır.'],
            ['M12 3v18M17 7.5c0-1.5-2.2-2.5-5-2.5s-5 1-5 2.5S9.2 10 12 10s5 1 5 2.5-2.2 2.5-5 2.5-5-1-5-2.5', 'Smeta və ödənişlər', 'Smeta, ödənişlər və qalıq borc bir səhifədədir. Hesablama avtomatik aparılır.'],
            ['M20 6 9 17l-5-5', 'Müştəri təsdiqi', 'Qiyməti müştəriyə göndərirsiniz. O, «Razılaş» düyməsini basır — qərar tarixi ilə saxlanılır.'],
            ['M21 12a8 8 0 0 1-8 8H4l2-3a8 8 0 1 1 15-5M9 12h.01M13 12h.01M17 12h.01', 'Layihə çatı', 'Hər layihənin öz yazışması var. Komanda və müştəri eyni yerdə yazışır.'],
            ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18M3 12h18M12 3c2.5 2.4 3.8 5.6 3.8 9S14.5 18.6 12 21c-2.5-2.4-3.8-5.6-3.8-9S9.5 5.4 12 3', 'Üç dil', 'İnterfeys Azərbaycan, rus və ingilis dillərindədir. Hər istifadəçi öz dilini seçir.'],
        ];
        $steps = [
            ['Brif', 'Müştəriyə link göndərirsiniz. Suallara öz vaxtında cavab verir — cavablar layihənin içində saxlanılır.'],
            ['Konsept', 'Variantları portalda təqdim edirsiniz. Müştəri baxır, seçir və ya şərhlə geri qaytarır.'],
            ['Smeta', 'Smeta, ödənişlər və qalıq borc bir səhifədədir. Hesablama avtomatik aparılır.'],
            ['Təsdiq', 'Müştəri «Razılaş» düyməsini basır — qərar tarixi ilə birlikdə saxlanılır.'],
            ['Müəllif nəzarəti', 'Obyektə səfərlər, fotolar və qeydlər layihənin gündəliyində toplanır.'],
        ];
    @endphp

    {{-- ═══ HERO ═══════════════════════════════════════════════════════ --}}
    <section class="hero" data-hero aria-labelledby="hero-title">
        <div class="hero-view" data-hero-view>
            <i class="ln ln-h ln--t" data-rule="x"></i><i class="ln ln-h ln--b" data-rule="x"></i>
            <i class="plus plus--tl"></i><i class="plus plus--tr"></i><i class="plus plus--bl"></i><i class="plus plus--br"></i>
            <span class="coord coord--tl mono-xs" aria-hidden="true">[0,0]</span>
            <span class="coord coord--tr mono-xs" aria-hidden="true">Vərəq A-01 · Fasad</span>
            <span class="coord coord--bl mono-xs" aria-hidden="true">M 1:100</span>
            <span class="coord coord--br mono-xs" aria-hidden="true" data-cad-size>A · B · C · D</span>

            <div class="hero-art cad" data-cad data-cad-label="Seçim" data-cursor="hidden">
                <x-public.building id="hero" class="hero-bldg" :hotspots="true" data-hero-bldg />
                <div class="cad-ui" aria-hidden="true">
                    <i class="cad-x"></i><i class="cad-y"></i>
                    <span class="cad-read mono-xs" data-cad-read>X:0000 Y:0000</span>
                    <span class="cad-tip mono-xs">Sürüklə — sahə seç</span>
                    <div class="cad-sel" data-cad-sel></div>
                    <div class="cad-card" data-cad-card>
                        <span class="mono-xs" data-cad-dims>Seçim</span>
                        <p>Qeydlər, şərhlər və təsdiqlər layihənin içində qalır.</p>
                    </div>
                </div>
            </div>
        </div>

        <div class="hero-strip">
            <div class="hero-h">
                <h1 id="hero-title" class="h-hero" data-intro-lines>Daha güclü əlaqələr.<br>Daha böyük layihələr.</h1>
                <i class="hero-bar" aria-hidden="true" data-intro-bar></i>
            </div>
            <div class="hero-desc" data-intro-up>
                <p class="lead">Layihələr, müştərilər, smeta və təsdiqlər — memarlıq bürosunun bütün işi bir yerdə.</p>
                <p class="mono-xs muted">3 dil · AZ / RU / EN</p>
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
            <span class="coord coord--tl mono-xs" aria-hidden="true">Kəsik 1–1</span>
            <span class="coord coord--br mono-xs" aria-hidden="true">Eskiz → render</span>
        </div>
        <div class="intro-text">
            <p class="sec-label mono-s" data-up><span>[02]</span> Sistem haqqında</p>
            <h2 id="intro-title" class="sr-only">Sistem haqqında</h2>
            <p class="scrub-text" data-scrub>Brifdən müəllif nəzarətinə qədər — layihənin hər addımı bir sistemdədir. Komanda tapşırıqları görür, müştəri öz portalından izləyir, qərarlar isə tarixi ilə saxlanılır.</p>
            <a class="u-link mono-s" href="#proses">Necə işləyir <span aria-hidden="true">→</span></a>
            <dl class="intro-meta">
                <div data-up><dt class="mono-xs">Kimin üçün</dt><dd>Dizayn və memarlıq büroları</dd></div>
                <div data-up><dt class="mono-xs">İştirakçılar</dt><dd>Komanda və müştəri</dd></div>
                <div data-up><dt class="mono-xs">Dillər</dt><dd>AZ / RU / EN</dd></div>
            </dl>
        </div>
    </section>

    {{-- ═══ İMKANLAR ═══════════════════════════════════════════════════ --}}
    <section class="feats sec" id="imkanlar" aria-labelledby="feats-title">
        <div class="sec-head">
            <p class="sec-label mono-s" data-up><span>[03]</span> İmkanlar</p>
            <h2 id="feats-title" class="h-sec" data-lines>Büronun gündəlik işi üçün</h2>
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
            <p class="sec-label mono-s" data-up><span>[04]</span> Proses</p>
            <h2 id="proc-title" class="h-sec" data-lines>Brifdən müəllif nəzarətinə qədər</h2>
            <p class="sec-desc mono-xs" data-up>Brif → Konsept → Smeta → Təsdiq → Müəllif nəzarəti</p>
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
                <span class="coord coord--tl mono-xs" aria-hidden="true">Plan · 1-ci mərtəbə</span>
                <span class="coord coord--br mono-xs" aria-hidden="true" data-proc-label>05 / Müəllif nəzarəti</span>
            </div>
            <div class="proc-bar" aria-hidden="true">
                @foreach ($steps as $i => [$title])
                    <span class="proc-tick" data-proc-tick><b>{{ sprintf('%02d', $i + 1) }}</b> {{ $title }}</span>
                @endforeach
                <i class="proc-progress" data-proc-progress></i>
            </div>
        </div>
    </section>

    {{-- ═══ PORTAL ═════════════════════════════════════════════════════ --}}
    <section class="portal sec" id="portal" aria-labelledby="portal-title">
        <div class="portal-text">
            <p class="sec-label mono-s" data-up><span>[05]</span> Müştəri portalı</p>
            <h2 id="portal-title" class="h-sec" data-lines>Müştəriniz üçün ayrıca portal.</h2>
            <p class="lead" data-up>Müştəri sistemi öyrənmir — sadəcə linkə daxil olur.</p>
            <ul class="portal-list">
                @foreach ([
                    'Qeydiyyat yoxdur — e-poçtdakı linklə girir.',
                    'Layihənin gedişatını, sənədləri və ödənişləri görür.',
                    'Təsdiqlərini telefonundan verir.',
                ] as $i => $item)
                    <li data-up><span class="mono-xs">{{ sprintf('%02d', $i + 1) }}</span>{{ $item }}</li>
                @endforeach
            </ul>
            <a class="u-link mono-s" href="{{ route('entry') }}">Müştəri portalı <span aria-hidden="true">→</span></a>
        </div>

        <figure class="portal-demo" data-settle>
            <div class="sheet" aria-hidden="true">
                <div class="sheet-head mono-xs"><span>Portal · Villa layihəsi</span><span>AZ</span></div>
                <div class="sheet-block">
                    <div class="sheet-row mono-xs"><span>Layihənin gedişatı</span><span>68%</span></div>
                    <div class="sheet-track"><i class="demo-anim d-bar-fill"></i></div>
                </div>
                <div class="sheet-block demo-anim d-card">
                    <p class="sheet-title">Yemək masası <span class="sheet-price mono-s">850 AZN</span></p>
                    <p class="mono-xs muted">Təsdiqinizi gözləyir</p>
                    <div class="sheet-btns">
                        <span class="demo-anim d-btn-wait sheet-btn">Razılaş</span>
                        <span class="demo-anim d-btn-done sheet-btn is-done">Razılaşdı ✓</span>
                        <span class="demo-anim d-tap sheet-tap"></span>
                    </div>
                </div>
                <div class="sheet-chat demo-anim d-chat">
                    <span class="sheet-av">A</span>
                    <p>Təşəkkürlər. Sifarişi bu gün veririk.</p>
                </div>
            </div>
            <figcaption class="mono-xs muted">Müştəri portalı — belə görünür</figcaption>
        </figure>
    </section>

    {{-- ═══ CTA ════════════════════════════════════════════════════════ --}}
    <section class="cta sec" aria-labelledby="cta-title">
        <span class="coord coord--tl mono-xs" aria-hidden="true">[0,0]</span>
        <span class="coord coord--tr mono-xs" aria-hidden="true">[1,0]</span>
        <span class="coord coord--bl mono-xs" aria-hidden="true">[0,1]</span>
        <span class="coord coord--br mono-xs" aria-hidden="true">[1,1]</span>
        <h2 id="cta-title" class="h-cta" data-lines>Büronuzun bütün işi bir yerdə.</h2>
        <div class="cta-act" data-up>
            <x-public.btn :href="route('entry')" variant="ink" :magnetic="true">Daxil ol</x-public.btn>
            <span class="mono-xs muted">3 dil · AZ / RU / EN</span>
        </div>
    </section>
</x-public-layout>
