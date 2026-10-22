{{-- Mətnlər: t_or('public.entry.*', 'AZ ehtiyat mətni') — açarlar TranslationSeeder-dədir. --}}
@php
    $E = fn (string $key, string $az): string => t_or('public.entry.'.$key, $az);
    $portalCta = $E('cta', 'Portala daxil ol');
@endphp
<x-public-layout
    :title="$E('meta_title', 'Müştəri portalı — Archi CRM')"
    :description="$E('meta_description', 'Archi CRM müştəri portalı: layihənizin gedişi, brif, razılaşdırmalar və sənədlər bir yerdə.')"
    page="entry"
    :nav="[[$E('nav_home', 'Ana səhifə'), route('landing')]]"
    :cta="[$portalCta, route('portal.login')]"
>
    {{-- Büro komandasının girişi burada QƏSDƏN yoxdur: bu səhifə yalnız
         sifarişçi üçündür. Panel öz gizli ünvanından açılır. --}}
    <section class="entry" aria-labelledby="entry-title">
        <div class="entry-main">
            <i class="plus plus--tl"></i><i class="plus plus--bl"></i>
            <p class="eyebrow mono-s" data-intro-fade><span class="sq" aria-hidden="true"></span>{{ $E('eyebrow', 'Sifarişçi üçün') }}</p>
            <h1 id="entry-title" class="h-entry" data-intro-lines>{{ $E('title', 'Layihəniz haqqında hər şey bir yerdə.') }}</h1>
            <p class="lead entry-lead" data-intro-up>
                {{ $E('lead', 'Portalda brifi doldurursunuz, təqdim olunan variantları təsdiqləyirsiniz, mərhələləri, sənədləri və ödənişləri izləyirsiniz — dizaynerlə yazışma da elə buradadır.') }}
            </p>

            <div class="entry-act" data-intro-up>
                <x-public.btn :href="route('portal.login')" variant="yellow" :magnetic="true">{{ $portalCta }}</x-public.btn>
                <span class="mono-xs muted">{{ $E('login_hint', 'E-poçtla gələn link və ya menecerinizin verdiyi şifrə ilə') }}</span>
            </div>

            <p class="entry-note" data-intro-up>
                <span class="mono-xs">{{ $E('note_label', 'Qeyd') }}</span>
                {{ $E('note', 'Girişiniz yoxdursa, bürodakı menecerinizə yazın — sizə portal dəvəti göndərəcək.') }}
            </p>
        </div>

        {{-- Nə gözləyir — üç çertyoj kartı --}}
        <ul class="entry-cards">
            @foreach ([
                ['M8 4h8a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2M9.5 9h5M9.5 13h5M9.5 17h3', $E('card_brief', 'Brif'), $E('card_brief_text', 'Dizaynerin sizin üçün hazırladığı suallar — cavablar avtomatik saxlanılır, istənilən vaxt davam edə bilərsiniz.')],
                ['M22 11.1V12a10 10 0 1 1-5.9-9.1M22 4 12 14l-3-3', $E('card_approvals', 'Razılaşdırmalar'), $E('card_approvals_text', 'Smeta, konsept və materiallar sizə göndərilir; bir kliklə təsdiqləyir və ya şərhlə geri qaytarırsınız.')],
                ['M4 6h16M4 12h16M4 18h9', $E('card_stages', 'Mərhələlər və sənədlər'), $E('card_stages_text', 'Layihənin hansı mərhələdə olduğunu, faylları, ödəniş qrafikini və müəllif nəzarəti fotolarını görürsünüz.')],
            ] as $i => [$icon, $title, $text])
                <li class="bp-card" data-intro-card>
                    <span class="bp-idx mono-xs">[{{ sprintf('%02d', $i + 1) }}]</span>
                    <i class="bp-corner bp-corner--tl"></i><i class="bp-corner bp-corner--br"></i>
                    <svg class="bp-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $icon }}" pathLength="100"/></svg>
                    <div>
                        <h2 class="bp-title">{{ $title }}</h2>
                        <p class="bp-text">{{ $text }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    </section>

    <div class="entry-strip" aria-hidden="true">
        <span class="mono-xs">{{ $E('strip_portal', 'Portal · Archi CRM') }}</span>
        <span class="mono-xs">{{ $E('strip_flow', 'Brif → Razılaşdırma → Mərhələlər → Sənədlər') }}</span>
        <span class="mono-xs">AZ / RU / EN</span>
    </div>
</x-public-layout>
