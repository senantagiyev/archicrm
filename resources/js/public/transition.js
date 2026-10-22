// Səhifə keçidi: vərəq çərçivəsi mərkəzdə kəsişməyə (+) qədər bağlanır, növbəti
// səhifədə yenidən açılır. Barba yoxdur — sadə overlay + sessionStorage bayrağı.
// Yalnız eyni mənbəli və data-public-paths siyahısındakı keçidlər tutulur;
// formalar, xarici və yeni tabda açılan keçidlər TOXUNULMUR.
//
// Bayraq `archi:wipe` = {"p": hədəf yol, "t": vaxt}. <head> skripti onu yalnız
// HƏMİN yolda və bir neçə saniyə ərzində qəbul edir — keçid yolda başqa səhifəyə
// yönləndirilsə (məs. daxil olmuş müştəri /portal/login → /portal), köhnə bayraq
// sonrakı ziyarətdə overlay açmır.
import { gsap } from 'gsap';
import { html, env, $, store } from './env.js';

const wipe = () => $('.wipe');
// Overlay səhifəni heç vaxt əbədi örtməsin: animasiya xətası, ləğv olunan
// naviqasiya (Esc, şəbəkə xətası) və ya bfcache-dən qayıdış — hamısı reset edir.
const ENTER_FAILSAFE_MS = 2500;
const LEAVE_NAV_MS = 1200;
const LEAVE_FAILSAFE_MS = 6000;
let leaveTimer = 0;

function reset() {
    window.clearTimeout(leaveTimer);
    html.classList.remove('is-entering');
    const el = wipe();
    if (!el) return;
    gsap.killTweensOf(el);
    el.classList.remove('is-on');
    el.style.removeProperty('--t');
    const tag = el.querySelector('[data-wipe-label]');
    if (tag) { gsap.killTweensOf(tag); tag.style.removeProperty('opacity'); }
}

/** Açılış — html.is-entering olduqda. Promise: keçid bitəndə həll olunur. */
export function playEnter() {
    if (!html.classList.contains('is-entering')) return Promise.resolve(false);
    const el = wipe();
    if (!el) { reset(); return Promise.resolve(false); }
    return new Promise((resolve) => {
        let guard = 0;
        const finish = () => { window.clearTimeout(guard); reset(); resolve(true); };
        guard = window.setTimeout(finish, ENTER_FAILSAFE_MS);
        try {
            gsap.fromTo(el, { '--t': '50%' }, {
                '--t': '0%',
                duration: 0.9,
                ease: 'power3.out',
                delay: 0.05,
                onComplete: finish,
            });
        } catch (err) {
            finish();
            throw err;
        }
    });
}

function go(href) {
    window.location.href = href;
    // Naviqasiya baş tutmadısa səhifəni yenidən aç (bfcache-də taymer dayanır,
    // qayıdışda pageshow onsuz da reset edir).
    window.clearTimeout(leaveTimer);
    leaveTimer = window.setTimeout(() => {
        reset();
        try { window.sessionStorage.removeItem('archi:wipe'); } catch { /* private mode */ }
    }, LEAVE_FAILSAFE_MS);
}

function leave(url, label) {
    store.set('archi:wipe', JSON.stringify({ p: url.pathname, t: Date.now() }));
    const el = wipe();
    if (!el) { go(url.href); return; }
    const tag = el.querySelector('[data-wipe-label]');
    if (tag) tag.textContent = label;
    el.classList.add('is-on');
    let gone = false;
    const navigate = () => { if (gone) return; gone = true; go(url.href); };
    // Tween hər hansı səbəbdən bitməsə də keçid baş tutur.
    window.setTimeout(navigate, LEAVE_NAV_MS);
    gsap.fromTo(el, { '--t': '0%' }, {
        '--t': '50%',
        duration: 0.7,
        ease: 'power2.in',
        onComplete() {
            if (tag) gsap.to(tag, { opacity: 1, duration: 0.2 });
            navigate();
        },
    });
}

export function initTransitions() {
    // bfcache: «geri/irəli» ilə yaddaşdan qayıdan səhifədə overlay açıq qalmasın.
    window.addEventListener('pageshow', (e) => { if (e.persisted) reset(); });
    if (env.rm) return;

    const paths = (html.dataset.publicPaths || '').split(',').filter(Boolean);

    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const a = e.target instanceof Element ? e.target.closest('a[href]') : null;
        if (!a || a.hasAttribute('download') || (a.target && a.target !== '_self')) return;

        const url = new URL(a.href, window.location.href);
        if (!['http:', 'https:'].includes(url.protocol)) return;
        if (url.origin !== window.location.origin || !paths.includes(url.pathname)) return;
        // Eyni səhifə (yalnız #hash) — keçid animasiyası lazım deyil.
        if (url.pathname === window.location.pathname && url.search === window.location.search) return;

        e.preventDefault();
        leave(url, url.pathname === '/' ? '/ ARCHI' : url.pathname);
    });
}
