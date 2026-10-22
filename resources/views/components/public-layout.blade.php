@props([
    'title',
    'description' => null,
    // landing | entry | login — JS modulları bu dəyərə görə işə düşür
    'page' => 'landing',
    // <html lang> — ötürülməsə cari dil (SetLocale: sessiyadakı `locale`)
    'lang' => null,
    // Yalnız landing: ilk ziyarətdə (sessiyada bir dəfə) çertyoj loader-i
    'loader' => false,
    // Lenis yumşaq scroll (login-də söndürülür)
    'smooth' => true,
    // [[label, href], …] — başlıqdakı mono xanalar
    'nav' => [],
    // [label, href] — sağdakı sarı xana
    'cta' => null,
    'footer' => 'min',
    // Çərçivə mətnləri (skip-link, aria, menyu, footer). Defolt — t('portal.*')
    // tərcümələri (açar yoxdursa AZ); səhifə istəsə öz mətnlərini ötürür.
    'labels' => [],
])
@php
    // Səhifələr arası «çərçivə» keçidi yalnız bu üç ictimai ünvan arasında işləyir.
    $publicPaths = collect([route('landing'), route('entry'), route('portal.login')])
        ->map(fn ($u) => parse_url($u, PHP_URL_PATH) ?: '/')
        ->implode(',');
    $bakuNow = now()->setTimezone('Asia/Baku');
    $lang = $lang ?: app()->getLocale();
    $labels = array_merge([
        'skip' => t_or('portal.skip_to_content', 'Əsas məzmuna keç'),
        'home' => t_or('portal.public_home_label', 'Ana səhifə'),
        'nav' => t_or('portal.public_main_nav', 'Əsas naviqasiya'),
        'menu' => t_or('portal.public_menu', 'Menyu'),
        'city' => t_or('portal.public_clock_city', 'Bakı'),
        'tagline' => t_or('portal.public_footer_tagline', 'Memarlıq bürosu üçün idarəetmə sistemi'),
        'lang' => t_or('public.lang_switch', 'Dil seçimi'),
    ], array_filter($labels));
    // Dil seçimi portaldakı ilə EYNİ mexanizmdir: POST /locale → sessiya → SetLocale.
    // Adi <form> + düymələr — JS-siz də işləyir; dil adları öz dilində qalır.
    $locales = ['az' => 'Azərbaycanca', 'ru' => 'Русский', 'en' => 'English'];
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" class="no-js" data-page="{{ $page }}" data-public-paths="{{ $publicPaths }}" @if ($loader) data-loader @endif @if (! $smooth) data-no-smooth @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <x-favicons />
    <title>{{ $title }}</title>
    @if ($description)
        <meta name="description" content="{{ $description }}">
    @endif
    <meta name="theme-color" content="#f4f4ee">
    {{-- Erkən bayraqlar: animasiya üçün gizlətmə YALNIZ html.js + .is-animating
         olduqda işləyir. JS-siz və reduced-motion-da hər şey dərhal görünür. --}}
    <script>
        (function (d, w) {
            var h = d.documentElement, ss = null;
            h.classList.remove('no-js'); h.classList.add('js');
            if (w.matchMedia && w.matchMedia('(prefers-reduced-motion: reduce)').matches) { h.classList.add('rm'); return; }
            h.classList.add('is-animating');
            try { ss = w.sessionStorage; } catch (e) {}
            var seen = false, wipe = false;
            // Keçid bayrağı yalnız HƏDƏF səhifədə və 8 s ərzində keçərlidir (transition.js).
            try {
                seen = !!(ss && ss.getItem('archi:loader'));
                var wf = ss && ss.getItem('archi:wipe');
                if (wf) { ss.removeItem('archi:wipe'); wf = JSON.parse(wf); wipe = !!wf && wf.p === w.location.pathname && Math.abs(Date.now() - wf.t) < 8000; }
            } catch (e) {}
            if (h.hasAttribute('data-loader') && !seen) h.classList.add('has-loader');
            else if (wipe) h.classList.add('is-entering');
            w.setTimeout(function () { if (!w.__archiPub) h.classList.remove('is-animating', 'has-loader', 'is-entering'); }, 4000);
        })(document, window);
    </script>
    @vite(['resources/css/app.css', 'resources/css/public.css', 'resources/js/public/main.js'])
    {{ $head ?? '' }}
</head>
<body class="pub pub--{{ $page }}">
    <a class="skip" href="#main">{{ $labels['skip'] }}</a>

    {{-- Vərəq çərçivəsi: 8px kənar + 4 incə xətt + künclərdə «+» --}}
    <div class="frame" aria-hidden="true">
        <i class="frame-l frame-l--t"></i><i class="frame-l frame-l--b"></i>
        <i class="frame-l frame-l--l"></i><i class="frame-l frame-l--r"></i>
        <i class="plus plus--tl"></i><i class="plus plus--tr"></i><i class="plus plus--bl"></i><i class="plus plus--br"></i>
    </div>

    <header class="hdr" data-hdr>
        <div class="hdr-in">
            <a class="hdr-logo" href="{{ route('landing') }}">
                <span class="sr-only">{{ $labels['home'] }}: </span>
                <x-archi-logo />
            </a>
            <div class="hdr-cell hdr-clock" data-intro-fade>
                <span class="mono-xs">{{ $labels['city'] }}</span>
                <time class="mono-s" data-clock datetime="{{ $bakuNow->toIso8601String() }}">{{ $bakuNow->format('H:i:s') }}</time>
            </div>
            @if ($nav)
                <nav class="hdr-nav" aria-label="{{ $labels['nav'] }}">
                    @foreach ($nav as [$label, $href])
                        <a class="hdr-cell hdr-link" href="{{ $href }}" data-intro-fade>
                            <span class="pfill" aria-hidden="true"></span>
                            <span class="roll"><span class="roll-a">{{ $label }}</span><span class="roll-b" aria-hidden="true">{{ $label }}</span></span>
                            <i class="hdr-tick" aria-hidden="true"></i>
                        </a>
                    @endforeach
                </nav>
            @endif
            <form class="hdr-lang" method="post" action="{{ route('locale.switch') }}" data-intro-fade>
                @csrf
                <div class="hdr-lang-in" role="group" aria-label="{{ $labels['lang'] }}">
                    @foreach ($locales as $code => $native)
                        <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}"
                            class="hdr-cell hdr-link hdr-lang-btn{{ $code === $lang ? ' is-current' : '' }}"
                            @if ($code === $lang) aria-current="true" @endif>
                            <span class="pfill" aria-hidden="true"></span>
                            <span class="roll"><span class="roll-a">{{ strtoupper($code) }}</span><span class="roll-b" aria-hidden="true">{{ strtoupper($code) }}</span></span>
                            <span class="sr-only"> — {{ $native }}</span>
                        </button>
                    @endforeach
                </div>
            </form>
            @if ($cta)
                <a class="hdr-cta" href="{{ $cta[1] }}" data-intro-fade>
                    <span class="pfill" aria-hidden="true"></span>
                    <span class="roll"><span class="roll-a">{{ $cta[0] }}</span><span class="roll-b" aria-hidden="true">{{ $cta[0] }}</span></span>
                    <svg class="hdr-cta-arr" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 13 13 3M5 3h8v8"/></svg>
                </a>
            @endif
            @if ($nav || $cta)
                {{-- Mobil menyu: <details> — JS-siz də açılır --}}
                <details class="hdr-menu">
                    <summary class="hdr-cell"><span>{{ $labels['menu'] }}</span><i class="burger" aria-hidden="true"></i></summary>
                    <div class="hdr-menu-list">
                        @foreach ($nav as [$label, $href])
                            <a href="{{ $href }}">{{ $label }} <span aria-hidden="true">→</span></a>
                        @endforeach
                        @if ($cta)
                            <a href="{{ $cta[1] }}" class="is-cta">{{ $cta[0] }} <span aria-hidden="true">→</span></a>
                        @endif
                    </div>
                </details>
            @endif
        </div>
        <span class="hdr-progress" aria-hidden="true"></span>
    </header>

    @if ($loader)
        @include('components.public.loader')
    @endif

    <main id="main" class="pmain" tabindex="-1">
        {{ $slot }}
    </main>

    <footer class="pfoot">
        @if ($footer === 'full')
            <div class="pfoot-mark" aria-hidden="true" data-cursor="mark">
                @foreach (str_split('ARCHI') as $i => $ch)
                    <span class="pfoot-ch" style="--i: {{ $i }}">{{ $ch }}</span>
                @endforeach
            </div>
        @endif
        <div class="pfoot-row">
            <a href="{{ route('landing') }}" class="pfoot-logo"><span class="sr-only">{{ $labels['home'] }}: </span><x-archi-logo :sub="false" /></a>
            <p class="mono-s">© {{ date('Y') }} ARCHI · {{ $labels['tagline'] }}</p>
            <p class="mono-s pfoot-coord" aria-hidden="true">40.4093° N · 49.8671° E</p>
        </div>
    </footer>

    {{-- Kursorun ardınca gələn kvadrat (yalnız dəqiq göstərici + hover) --}}
    <div class="cursor" aria-hidden="true"><span class="cursor-sq"></span></div>

    {{-- Səhifə keçidi: çərçivə xətləri mərkəzdə kəsişməyə qədər bağlanır --}}
    <div class="wipe" aria-hidden="true">
        <div class="wipe-hole"></div>
        <i class="wipe-l wipe-l--t"></i><i class="wipe-l wipe-l--b"></i>
        <i class="wipe-l wipe-l--l"></i><i class="wipe-l wipe-l--r"></i>
        <span class="wipe-label mono-xs" data-wipe-label></span>
    </div>
</body>
</html>
