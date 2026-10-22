# İctimai səhifələrin yenidən dizaynı — icra qeydləri

Səhifələr: `/` (landing), `/giris` (entry), `/portal/login`. Üslub və hərəkət dili
`heron-analysis.md`-dəki Heron təhlilinə əsaslanır; bütün çertyojlar, mətnlər və kod
orijinaldır (Heron-un şəkil/SVG/JS-i istifadə olunmayıb). Filament, portalın daxili
səhifələri, controller və route-lar dəyişməyib.

## Fayllar

| Fayl | Nə edir |
|---|---|
| `resources/views/components/public-layout.blade.php` | Ortaq layout: erkən bayraq skripti, çərçivə, başlıq (Bakı saatı, mono xanalar, sarı CTA, mobil `<details>` menyu), footer, kursor, keçid overlay-i |
| `resources/views/components/public/building.blade.php` | Orijinal fasad çertyoju (PHP döngüləri ilə ~180 xətt, `pathLength=100`), `layers="lines"` loader üçün |
| `resources/views/components/public/plan.blade.php` | Mənzil planı, 5 addım qrupu (`data-step`) — «Proses» bölməsi |
| `resources/views/components/public/interior.blade.php` | İnteryer kəsiyi + SVG mask / turbulence filtri (eskiz → render) |
| `resources/views/components/public/loader.blade.php` | Landing loader-i |
| `resources/views/components/public/btn.blade.php` | `<x-public.btn>` — piksel doldurma, mətn yuvarlanması, ox dəyişməsi, yükləmə spinneri |
| `resources/css/public.css` | Bütün ictimai üslublar (tokenlər `:root`-da). `app.css` toxunulmayıb, yanında yüklənir |
| `resources/js/public/*.js` | **Nüvə** (hər üç səhifə, ~86 KB / 33 KB gzip): `main.js` (giriş), `env.js`, `chrome.js` (saat, başlıq — doğma scroll, kursor, maqnit), `transition.js`, `intro.js` (giriş sətirləri), `cad.js`. **Landing chunk-ı** (yalnız `/`, `main.js`-dən dinamik `import()`, ~75 KB / 28 KB gzip): `landing.js` (Lenis + ScrollTrigger), `scroll.js` (reveal-lər, scrub, mask, pin), `loader.js`. Chunk yalnız səhifədə scroll səhnəsi (`data-lines/up/scrub/ink/proc/settle`) və ya loader varsa yüklənir |
| `resources/images/pixel-mask.svg` | 20 kadrlıq piksel-dither sprite (generator: `node scripts/pixel-mask.mjs`) |
| `tests/Feature/PublicPagesRedesignTest.php` | Google Fonts yoxdur, `no-js` bayrağı, login forması müqaviləsi, reCAPTCHA qeydi |

Yeni npm asılılıqları: `gsap` (3.15 — SplitText, ScrollTrigger, CustomEase daxil), `lenis`,
`@fontsource-variable/geist`, `@fontsource-variable/geist-mono`, `@fontsource/geist`
(yalnız 700 — kontur vordmark üçün; variable şriftin üst-üstə düşən konturları
`-webkit-text-stroke`-da görünürdü). Şriftlər Vite ilə öz serverdən verilir. Geist və
Geist Mono `ə Ə ğ Ğ ı İ ş Ş ç Ç ö Ö ü Ü` və kiril hərflərini əhatə edir (brauzerdə yoxlanılıb).

## Effektlər

1. **Kağız + dən + vərəq çərçivəsi** — 8px kənar, 4 xətt, künclərdə «+».
2. **Loader** (yalnız landing, sessiyada bir dəfə — `sessionStorage['archi:loader']`): bina
   xətləri çəkilir, faiz sayğacı, sarı skan zolağı, modul jurnalı; ~2.6 s sonra xətt ikiyə
   bölünür və hero-nu açır (loader çertyoju hero-dakı binanın üstünə dəqiq qoyulur, ona görə
   zolaqda eskiz → render görünür). Klik / istənilən düymə 7× sürətləndirir.
3. **Qısa giriş** (təkrar ziyarət və digər səhifələr): bina xətləri çəkilir, render aşağıdan açılır,
   başlıq SplitText sətirləri maskadan qalxır, bloklar qalxır, xətlər «cızılır».
4. **Hero CAD baxışı**: kəsik nişangah, canlı `X:0000 Y:0000`, sürükləyib sahə seçmə
   (sarı yarımşəffaf çərçivə) və qeyd kartı. Login-də də var.
5. **Lenis** yumşaq scroll (yalnız landing) + `#keçidlər` üçün yumşaq scroll və fokus.
6. **Scroll reveal-lər**: sətir açılışı (`data-lines`), blok qalxması (`data-up`, batch),
   ikonların qələmlə çəkilməsi, portal maketinin «oturması».
7. **Rənglənən abzas** (`data-scrub`) — hərf-hərf boz → mürəkkəb; ekran oxuyucu üçün `sr-only` nüsxə.
8. **Eskiz → render** — interyer render qatı SVG maskla, turbulence kənarı ilə scroll-a bağlı açılır.
9. **Pin-lənmiş «Proses»** (≥1024px): 5 addım (Brif → Konsept → Smeta → Təsdiq → Müəllif
   nəzarəti), plan qurulur: oxlar → divarlar ekran kənarından uçur → ölçülər və örtüklər →
   otaqlar sarı ilə «təsdiqlənir» + möhür → mebel və obyekt nişanları. Aşağıda addım xanaları
   və irəliləyiş xətti. Mobil / reduced-motion: adi siyahı + tam plan.
10. **Piksel-dither hover** (düymələr, başlıq xanaları): `mask-position` `steps(19)` keçidi —
    təmiz CSS; mətn yuvarlanması və ox dəyişməsi.
11. **Maqnit CTA**, **alt xətti çəkilən keçidlər**, kart hover-i (şəbəkə fonu, «+», künc işarələri).
12. **Kursor kvadratı** — sarı, tünd kontur, ləngiyərək izləyir; yalnız dəqiq göstərici.
13. **Səhifə keçidi** — çərçivə xətləri mərkəzdə «+»-a qədər bağlanır, növbəti səhifədə açılır.
    Yalnız eyni mənbəli və `data-public-paths` siyahısındakı keçidlər; formalar, xarici
    keçidlər, yeni tab, modifikator klikləri toxunulmur. bfcache-də sıfırlanır.
14. **Başlıq** aşağı scroll-da gizlənir, yuxarıda görünür; altında scroll irəliləyiş xətti.
15. **Canlı detallar**: Bakı saatı, modul tickeri (hover-də dayanır), «aşağı sürüşdür» işarəsi,
    nişanların nəbzi, kontur «ARCHI» vordmark (hərf hover-də dolur).
16. **Login**: tabların altında sürüşən sarı indikator (təmiz CSS `:has()`), CAD sahələri
    (mono etiket, fokusda sarı zolaq + künc işarələri), göndərmədə ASCII spinner.

## Proqressiv inkişaf və əlçatanlıq

- `<html class="no-js">`; `<head>`-dəki inline skript `js`, `rm`, `is-animating`,
  `has-loader`, `is-entering` siniflərini qoyur. Animasiya üçün gizlətmə YALNIZ bu siniflər
  altında olur; bundle yüklənməsə 4 s sonra (JS-də 9 s) hər şey açılır.
- JS-siz: bütün məzmun görünür, mobil menyu `<details>` ilə işləyir, login-də **hər iki forma**
  görünür (formalar serverdə gizlədilmir; aktiv olmayan panel inline skriptlə gizlənir).
- `prefers-reduced-motion`: loader, Lenis, keçidlər, scrub, pin, kursor yoxdur; demo və ticker statikdir.
- Skip-link, `:focus-visible` konturları, dekorativ SVG-lər `aria-hidden`, SplitText `aria: 'none'`
  (sətir bölgüsü sözləri bölmür; hərf bölgüsü üçün `sr-only` nüsxə).
- Login: `route('portal.login.password')`, `route('portal.login-link')`, bütün input adları,
  `data-recaptcha-form`, `data-login-tab/panel`, `old()`, `session('status')`, `$errors`,
  `t('portal.*')`, reCAPTCHA qeydi və inline reCAPTCHA axını olduğu kimi qalıb.

## Necə tənzimləmək

- Rənglər / ölçülər: `public.css` başındakı `:root` tokenləri (`--paper`, `--ink`, `--yellow`, `--fi`, `--hdr-h`, `--pad`).
- Loader müddəti: `loader.js` → `runLoader()` (çertyoj şrifti gözləmir, başlıq/jurnal gözləyir) (stagger `amount`, sayğac keyframe-ləri), sürətləndirmə `tl.timeScale(7)`.
  Yenidən görmək üçün: `sessionStorage.removeItem('archi:loader')`.
- Piksel doldurma: `scripts/pixel-mask.mjs`-də `SWEEP` (0 = təsadüfi dither, 1 = sərt soldan-sağa) → `node scripts/pixel-mask.mjs`.
- Pin uzunluğu: `scroll.js` → `processPin()` → `end: += innerHeight * 4`.
- Yeni ictimai səhifə: `<x-public-layout page="..." :nav="[...]" :cta="[...]">`; keçid animasiyası üçün
  marşrutu `public-layout.blade.php`-dəki `$publicPaths`-a əlavə et.
- Hərəkət atributları: `data-intro-lines`, `data-intro-up`, `data-intro-fade`, `data-intro-card`,
  `data-lines`, `data-up`, `data-scrub`, `data-settle`, `data-magnetic`, `data-cad`.

## Məlum məhdudiyyətlər

- Login səhifəsinin başlıq / skip-link / «Geri» mətnləri əvvəlki kimi Azərbaycan dilindədir
  (yeni tərcümə açarı əlavə edilməyib); dekorativ CAD etiketləri dildən asılı deyil.
- `₼` işarəsi Geist-də yoxdur — sistem şriftindən göstərilir.
- Piksel hover zamanı mətn rəngi 0.15 s-də dəyişir, doldurma 0.58 s çəkir — keçid anında
  hərflər qısa müddət qarışıq fonda görünür (Heron-dakı kimi).
- Pin bölməsi başlıq görünəndə (yuxarı scroll) onun altında 56px qalır.
- Ölçü, sahə və otaq adları çertyojun bəzəyidir; heç bir statistik göstərici, müştəri adı və ya rəy yoxdur.
