// ARCHI ictimai səhifələri — giriş nöqtəsi (landing, /giris, /portal/login).
// Proqressiv inkişaf: JS-siz hər şey görünür; reduced-motion-da loader, Lenis,
// keçidlər və scroll-scrub YOXDUR — yalnız saat, CAD oxunuşu və forma vəziyyəti.
//
// Bundle bölgüsü: bu fayl (nüvə) hər üç səhifədə yüklənir — çərçivə/başlıq, keçid,
// kursor, CAD, giriş sətirləri (SplitText). Lenis, ScrollTrigger səhnələri və loader
// YALNIZ landing-də, ayrıca chunk kimi gəlir (landing.js → dinamik import()).
import { gsap } from 'gsap';
import { SplitText } from 'gsap/SplitText';

import { html, env, $, $$ } from './env.js';
import { initClock, initHeader, initCursor, initMagnetic } from './chrome.js';
import { initTransitions, playEnter } from './transition.js';
import { buildIntro } from './intro.js';
import { initCad } from './cad.js';

window.__archiPub = true;
gsap.registerPlugin(SplitText);

const cleanup = () => html.classList.remove('is-animating', 'has-loader', 'is-entering');

// Landing chunk-ı lazımdırmı: scroll səhnələri və ya loader olan səhifə.
// Yükləmə modul icra olunan kimi başlayır — şriftlərlə paralel gedir.
const SCROLL_SCENES = '[data-lines], [data-up], [data-scrub], [data-ink], [data-proc], [data-settle]';
const landingChunk = !env.rm && (html.classList.contains('has-loader') || document.querySelector(SCROLL_SCENES))
    ? import('./landing.js').catch((err) => {
        console.error('[archi] landing chunk failed', err);
        return null;
    })
    : Promise.resolve(null);

/** Login: göndərmə zamanı düymədə ASCII «spinner». reCAPTCHA axınına toxunmur. */
function initLoginForms() {
    const reset = () => $$('[data-submit].is-loading').forEach((b) => {
        b.classList.remove('is-loading');
        b.removeAttribute('aria-busy');
    });
    $$('[data-recaptcha-form]').forEach((form) => {
        form.addEventListener('submit', () => {
            const btn = form.querySelector('[data-submit]');
            if (!btn) return;
            btn.classList.add('is-loading');
            btn.setAttribute('aria-busy', 'true');
            window.setTimeout(reset, 12000);
        });
    });
    window.addEventListener('pageshow', (e) => { if (e.persisted) reset(); });
}

/** Səhifədaxili #keçidlər: (varsa) Lenis ilə yumşaq scroll + fokus hədəfə. */
function initAnchors(getLenis) {
    document.addEventListener('click', (e) => {
        const a = e.target instanceof Element ? e.target.closest('a[href^="#"]') : null;
        if (!a) return;
        const id = a.getAttribute('href');
        const target = id && id.length > 1 ? document.getElementById(decodeURIComponent(id.slice(1))) : null;
        if (!target) return;
        e.preventDefault();
        const offset = -($('.hdr')?.offsetHeight ?? 56) - 8;
        const lenis = getLenis();
        if (lenis) lenis.scrollTo(target, { offset, duration: 1.4 });
        else target.scrollIntoView({ behavior: env.rm ? 'auto' : 'smooth' });
        history.pushState(null, '', id);
        if (!target.hasAttribute('tabindex')) target.setAttribute('tabindex', '-1');
        target.focus({ preventScroll: true });
    });
}

const fontsReady = () => Promise.race([
    document.fonts?.ready ?? Promise.resolve(),
    new Promise((r) => setTimeout(r, 1500)),
]);

async function boot() {
    initClock();
    initLoginForms();
    initTransitions();
    initCad();

    let lenis = null;
    initAnchors(() => lenis);

    if (env.rm) {
        cleanup();
        return;
    }

    initHeader();
    initCursor();
    initMagnetic();

    const fonts = fontsReady();

    if (html.classList.contains('has-loader')) {
        // Loader: çertyoj şriftləri GÖZLƏMİR — chunk gələn kimi çəkilməyə başlayır;
        // yalnız mətn (loader başlığı, jurnal, hero sətirləri) şriftləri gözləyir.
        const landing = await landingChunk;
        if (!landing) {
            cleanup();
            return;
        }
        lenis = landing.initLenis();
        // GSAP timeline «thenable»-dır — promise-dən birbaşa qaytarılsa, promise
        // (dayandırılmış) timeline-ın BİTMƏSİNİ gözləyərdi. Ona görə obyektə bükülür.
        const intro = fonts.then(() => ({ tl: buildIntro({ withDrawing: false }) }));
        landing.runLoader({ lenis, fonts, onReveal: () => intro.then(({ tl }) => tl.play()) });
        await fonts;
        landing.initScroll();
        landing.refresh();
    } else {
        const [landing] = await Promise.all([landingChunk, fonts]);
        if (landing) lenis = landing.initLenis();
        const intro = buildIntro();
        const entering = playEnter();
        gsap.delayedCall(html.classList.contains('is-entering') ? 0.3 : 0.05, () => intro.play());
        if (landing) {
            entering.then(() => landing.refresh());
            landing.initScroll();
            landing.refresh();
        }
    }

    // Təhlükəsizlik toru: nə olursa olsun 9 s sonra gizlədilən heç nə qalmasın.
    // (Loader-in öz sərt taymeri var — loader.js → LOADER_FAILSAFE_MS; bu, ehtiyatdır.)
    window.setTimeout(cleanup, 9000);
}

boot().catch((err) => {
    cleanup();
    console.error('[archi] public boot failed', err);
});
