@php
    // Tərcümə + ehtiyat mətn: açar bazada hələ yoxdursa (TranslationSeeder işlədilməyib)
    // xam açar yox, Azərbaycan mətni görünür.
    $tx = function (string $key, string $fallback): string {
        $value = t($key);

        return is_string($value) && $value !== '' && $value !== $key ? $value : $fallback;
    };
@endphp
<x-public-layout
    :title="t('portal.login_title').' — Archi CRM'"
    :description="$tx('portal.login_meta_description', 'Archi CRM müştəri portalına giriş.')"
    page="login"
    :lang="app()->getLocale()"
    :smooth="false"
    :nav="[[$tx('portal.back', 'Geri'), route('entry')]]"
    :labels="[
        'skip' => $tx('portal.skip_to_content', 'Əsas məzmuna keç'),
        'home' => $tx('portal.public_home_label', 'Ana səhifə'),
        'nav' => $tx('portal.public_main_nav', 'Əsas naviqasiya'),
        'menu' => $tx('portal.public_menu', 'Menyu'),
        'city' => $tx('portal.public_clock_city', 'Bakı'),
        'tagline' => $tx('portal.public_footer_tagline', 'Memarlıq bürosu üçün idarəetmə sistemi'),
    ]"
>
    @php
        $recaptchaSiteKey = config('services.recaptcha.site_key');
        // Hansı tab açıq qalsın: link göndəriləndən sonra və ya link formasında
        // xəta olanda «Link ilə», qalan hallarda «Şifrə ilə».
        $mode = old('mode', session('status') ? 'link' : 'password');
        $mode = in_array($mode, ['password', 'link'], true) ? $mode : 'password';
    @endphp

    <section class="login">
        {{-- Sol: çərçivəli çertyoj — CAD kursoru + eskiz → render açılışı --}}
        <div class="login-art" aria-hidden="true">
            <i class="plus plus--tl"></i><i class="plus plus--tr"></i><i class="plus plus--bl"></i><i class="plus plus--br"></i>
            <span class="coord coord--tl mono-xs">ARCHI / Portal</span>
            <span class="coord coord--tr mono-xs">[0,0]</span>
            <span class="coord coord--bl mono-xs">M 1:100</span>
            <span class="coord coord--br mono-xs">A · B · C · D</span>
            <div class="login-draw cad" data-cad data-cursor="hidden" data-login-draw>
                <x-public.building id="login" class="login-bldg" :hotspots="true" />
                <div class="cad-ui">
                    <i class="cad-x"></i><i class="cad-y"></i>
                    <span class="cad-read mono-xs" data-cad-read>X:0000 Y:0000</span>
                    <div class="cad-sel" data-cad-sel></div>
                    <div class="cad-card" data-cad-card><span class="mono-xs" data-cad-dims></span></div>
                </div>
            </div>
        </div>

        {{-- Sağ: giriş forması --}}
        <div class="login-panel">
            <p class="eyebrow mono-s" data-intro-fade><span class="sq" aria-hidden="true"></span>{{ $tx('portal.client_portal', 'Müştəri portalı') }}</p>
            <h1 class="h-login" data-intro-lines>{{ t('portal.login_title') }}</h1>

            @if (session('status'))
                <div class="note note--ok" role="status">
                    <span class="mono-xs" aria-hidden="true">OK</span>
                    <p>{{ session('status') }}</p>
                </div>
            @endif

            @if ($errors->any())
                <div class="note note--err" role="alert" id="login-error">
                    <span class="mono-xs" aria-hidden="true">!</span>
                    <p>{{ $errors->first() }}</p>
                </div>
            @endif

            {{-- İki giriş yolu — eyni hesab, müştəri hansı rahatdırsa --}}
            <div class="ltabs" role="tablist" data-login-tabs data-intro-up>
                <button type="button" role="tab" id="tab-password" aria-controls="panel-password" data-login-tab="password" aria-selected="{{ $mode === 'password' ? 'true' : 'false' }}" tabindex="{{ $mode === 'password' ? '0' : '-1' }}" class="ltab">
                    <span class="mono-xs" aria-hidden="true">01</span>{{ t('portal.login_password_tab') }}
                </button>
                <button type="button" role="tab" id="tab-link" aria-controls="panel-link" data-login-tab="link" aria-selected="{{ $mode === 'link' ? 'true' : 'false' }}" tabindex="{{ $mode === 'link' ? '0' : '-1' }}" class="ltab">
                    <span class="mono-xs" aria-hidden="true">02</span>{{ t('portal.login_link_tab') }}
                </button>
                <i class="ltabs-ind" aria-hidden="true"></i>
            </div>

            {{-- Şifrə ilə --}}
            {{-- role="tabpanel" <form>-da icazəli deyil (ARIA in HTML) — panel sarğıdadır. --}}
            <div class="lpanel" id="panel-password" role="tabpanel" aria-labelledby="tab-password" data-login-panel="password">
            <form method="post" action="{{ route('portal.login.password') }}" class="lform" data-recaptcha-form>
                @csrf
                <input type="hidden" name="mode" value="password">
                <p class="lform-hint">{{ t('portal.login_password_hint') }}</p>
                <div class="field">
                    <label for="pw_email" class="field-label mono-xs">{{ t('portal.email') }}</label>
                    <input id="pw_email" name="email" type="email" required autocomplete="username" @if ($errors->any() && $mode === 'password') aria-invalid="true" aria-describedby="login-error" @endif
                        value="{{ old('mode') === 'password' ? old('email') : '' }}" class="field-input">
                </div>
                <div class="field">
                    <label for="pw_password" class="field-label mono-xs">{{ t('portal.password') }}</label>
                    <input id="pw_password" name="password" type="password" required autocomplete="current-password" class="field-input">
                </div>
                <label class="check">
                    <input type="checkbox" name="remember" value="1">
                    <span>{{ t('portal.remember_me') }}</span>
                </label>
                @if ($recaptchaSiteKey)
                    <input type="hidden" name="g-recaptcha-response" data-recaptcha-token>
                @endif
                <x-public.btn type="submit" variant="ink" class="pbtn--block" data-submit>{{ t('portal.login_button') }}</x-public.btn>
                <p class="lform-foot">{{ t('portal.login_no_password') }}</p>
            </form>
            </div>

            {{-- Link ilə (parolsuz) --}}
            <div class="lpanel" id="panel-link" role="tabpanel" aria-labelledby="tab-link" data-login-panel="link">
            <form method="post" action="{{ route('portal.login-link') }}" class="lform" data-recaptcha-form>
                @csrf
                <input type="hidden" name="mode" value="link">
                <p class="lform-hint">{{ t('portal.login_hint') }}</p>
                <div class="field">
                    <label for="link_email" class="field-label mono-xs">{{ t('portal.email') }}</label>
                    <input id="link_email" name="email" type="email" required autocomplete="email" @if ($errors->any() && $mode === 'link') aria-invalid="true" aria-describedby="login-error" @endif
                        value="{{ old('mode') === 'link' ? old('email') : '' }}" class="field-input">
                </div>
                @if ($recaptchaSiteKey)
                    <input type="hidden" name="g-recaptcha-response" data-recaptcha-token>
                @endif
                <x-public.btn type="submit" variant="ink" class="pbtn--block" data-submit>{{ t('portal.send_login_link') }}</x-public.btn>
                <p class="lform-foot">{{ t('portal.login_no_link') }}</p>
            </form>
            </div>

            @if ($recaptchaSiteKey)
                <p class="lform-captcha mono-xs">{{ $tx('portal.recaptcha_note', 'Bu sayt Google reCAPTCHA ilə qorunur.') }}</p>
            @endif

            <a class="u-link mono-s login-back" href="{{ route('entry') }}"><span aria-hidden="true">←</span> {{ $tx('portal.back', 'Geri') }}</a>
        </div>
    </section>

    <script>
        // Tab keçidi. Formalar serverdə GİZLƏDİLMİR — JS-siz ikisi də görünür və
        // işləyir; aktiv olmayan panel burada, ilk rənglənmədən əvvəl gizlənir.
        (() => {
            const tabs = document.querySelectorAll('[data-login-tab]');
            const panels = document.querySelectorAll('[data-login-panel]');
            const initial = @json($mode);
            panels.forEach((p) => { p.hidden = p.dataset.loginPanel !== initial; });
            const select = (tab) => {
                const mode = tab.dataset.loginTab;
                tabs.forEach((t) => {
                    t.setAttribute('aria-selected', t === tab ? 'true' : 'false');
                    t.tabIndex = t === tab ? 0 : -1;
                });
                panels.forEach((p) => { p.hidden = p.dataset.loginPanel !== mode; });
            };
            tabs.forEach((tab, i) => {
                tab.addEventListener('click', () => {
                    select(tab);
                    panels.forEach((p) => { if (!p.hidden) p.querySelector('input[type=email]')?.focus(); });
                });
                // WAI-ARIA tab nümunəsi: ox düymələri / Home / End tablar arasında keçir.
                tab.addEventListener('keydown', (e) => {
                    const last = tabs.length - 1;
                    const to = { ArrowRight: i === last ? 0 : i + 1, ArrowLeft: i === 0 ? last : i - 1, Home: 0, End: last }[e.key];
                    if (to === undefined) return;
                    e.preventDefault();
                    select(tabs[to]);
                    tabs[to].focus();
                });
            });
        })();
    </script>

    @if ($recaptchaSiteKey)
        <script src="https://www.google.com/recaptcha/api.js?render={{ $recaptchaSiteKey }}"></script>
        <script>
            // v3: görünməzdir; göndərmə anında hər forma üçün təzə token alınır.
            (() => {
                const key = @json($recaptchaSiteKey);
                document.querySelectorAll('[data-recaptcha-form]').forEach((form) => {
                    let ready = false;
                    form.addEventListener('submit', (e) => {
                        if (ready) return;
                        e.preventDefault();
                        grecaptcha.ready(() => {
                            grecaptcha.execute(key, { action: 'portal_login' }).then((token) => {
                                form.querySelector('[data-recaptcha-token]').value = token;
                                ready = true;
                                form.submit();
                            });
                        });
                    });
                });
            })();
        </script>
    @endif
</x-public-layout>
