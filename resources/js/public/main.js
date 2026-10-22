// ARCHI ictimai səhifələri — giriş nöqtəsi (landing, /giris, /portal/login).
// Proqressiv inkişaf: JS-siz hər şey görünür; reduced-motion-da loader, Lenis,
// keçidlər və scroll-scrub YOXDUR — yalnız saat, CAD oxunuşu və forma vəziyyəti.
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import { SplitText } from 'gsap/SplitText';
import Lenis from 'lenis';

import { html, env, $, $$ } from './env.js';
import { initClock, initHeader, initCursor, initMagnetic } from './chrome.js';
import { initTransitions, playEnter } from './transition.js';
import { buildIntro, runLoader } from './intro.js';
import { initScroll } from './scroll.js';
import { initCad } from './cad.js';

window.__archiPub = true;
gsap.registerPlugin(ScrollTrigger, SplitText);

const cleanup = () => html.classList.remove('is-animating', 'has-loader', 'is-entering');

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

function initLenis() {
    if (!env.smooth) return null;
    const lenis = new Lenis({ autoRaf: false, smoothWheel: true, lerp: 0.1 });
    lenis.on('scroll', ScrollTrigger.update);
    gsap.ticker.add((t) => lenis.raf(t * 1000));
    gsap.ticker.lagSmoothing(0);
    return lenis;
}

/** Səhifədaxili #keçidlər: Lenis ilə yumşaq scroll + fokus hədəfə. */
function initAnchors(lenis) {
    document.addEventListener('click', (e) => {
        const a = e.target instanceof Element ? e.target.closest('a[href^="#"]') : null;
        if (!a) return;
        const id = a.getAttribute('href');
        const target = id && id.length > 1 ? document.getElementById(decodeURIComponent(id.slice(1))) : null;
        if (!target) return;
        e.preventDefault();
        const offset = -($('.hdr')?.offsetHeight ?? 56) - 8;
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

    if (env.rm) {
        cleanup();
        initAnchors(null);
        return;
    }

    const lenis = initLenis();
    initAnchors(lenis);
    initHeader();
    initCursor();
    initMagnetic();

    await fontsReady();

    if (html.classList.contains('has-loader')) {
        const intro = buildIntro({ withDrawing: false });
        runLoader({ lenis, onReveal: () => intro.play() });
    } else {
        const intro = buildIntro();
        const entering = playEnter();
        gsap.delayedCall(html.classList.contains('is-entering') ? 0.3 : 0.05, () => intro.play());
        entering.then(() => ScrollTrigger.refresh());
    }

    initScroll();
    ScrollTrigger.refresh();

    // Təhlükəsizlik toru: nə olursa olsun 9 s sonra gizlədilən heç nə qalmasın.
    // (Loader-in öz sərt taymeri var — intro.js → LOADER_FAILSAFE_MS; bu, ehtiyatdır.)
    window.setTimeout(cleanup, 9000);
}

boot().catch((err) => {
    cleanup();
    console.error('[archi] public boot failed', err);
});
