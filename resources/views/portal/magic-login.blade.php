{{-- Məktubdakı birdəfəlik linkin səhifəsi. Səhifənin AÇILMASI heç nəyi dəyişmir:
     token yalnız düymə ilə işlənir (bax AuthController::showMagicLogin). Avtomatik
     göndərmə (JS submit) ƏLAVƏ ETMƏ — skanerlər skripti də işlədir. --}}
<x-public-layout
    :title="t('portal.login_title').' — Archi CRM'"
    :description="t_or('portal.login_meta_description', 'Archi CRM müştəri portalına giriş.')"
    page="login"
    :lang="app()->getLocale()"
    :smooth="false"
    :nav="[]"
>
    <section class="login">
        <x-public.login-art />

        <div class="login-panel">
            <p class="eyebrow mono-s" data-intro-fade><span class="sq" aria-hidden="true"></span>{{ t_or('portal.client_portal', 'Müştəri portalı') }}</p>
            <h1 class="h-login" data-intro-lines>{{ t('portal.login_title') }}</h1>

            {{-- `action` qəsdən yoxdur: forma olduğu ünvana gedir, imza sorğuda dəyişməz qalır. --}}
            <form method="post" class="lform" data-magic-confirm>
                @csrf
                <p class="lform-hint">{{ t_or('portal.magic_hint', 'Salam, '.$clientUser->name.'! Portala daxil olmaq üçün düyməni basın.', ['name' => $clientUser->name]) }}</p>
                <x-public.btn type="submit" variant="ink" class="pbtn--block" data-submit>{{ t('portal.login_button') }}</x-public.btn>
                <p class="lform-foot">{{ t_or('portal.magic_note', 'Link yalnız bir dəfə işləyir.') }}</p>
            </form>
        </div>
    </section>
</x-public-layout>
