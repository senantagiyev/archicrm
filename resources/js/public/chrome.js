// Başlıq, Bakı saatı, scroll irəliləyişi, kursor kvadratı, maqnit düymələr.
import { gsap } from 'gsap';
import { html, env, $, $$ } from './env.js';

/** Bakı vaxtı — mono xanada canlı saat. JS-siz server vaxtı qalır. */
export function initClock() {
    const el = $('[data-clock]');
    if (!el) return;
    const fmt = new Intl.DateTimeFormat('en-GB', {
        timeZone: 'Asia/Baku', hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
    });
    const tick = () => { el.textContent = fmt.format(new Date()); };
    tick();
    window.setInterval(tick, 1000);
}

/**
 * Scroll irəliləyişi xətti + aşağı scroll-da başlığı gizlətmə. Doğma scroll
 * hadisəsi (Lenis də pəncərəni sürüşdürür) — ScrollTrigger login / giris-də yüklənmir.
 */
export function initHeader() {
    const bar = $('.hdr-progress');
    const menu = $('.hdr-menu');
    let last = window.scrollY;
    let raf = 0;

    const update = () => {
        raf = 0;
        const y = window.scrollY;
        const max = document.documentElement.scrollHeight - window.innerHeight;
        if (bar) bar.style.transform = `scaleX(${max > 0 ? Math.min(1, Math.max(0, y / max)) : 0})`;
        if (y !== last) {
            const hide = y > last && y > 180 && !(menu && menu.open);
            html.classList.toggle('hdr-hidden', hide);
            last = y;
        }
    };
    window.addEventListener('scroll', () => { if (!raf) raf = requestAnimationFrame(update); }, { passive: true });
    window.addEventListener('resize', () => { if (!raf) raf = requestAnimationFrame(update); }, { passive: true });
    update();

    // Mobil menyuda keçid seçiləndə menyunu bağla.
    menu?.addEventListener('click', (e) => {
        if (e.target.closest('.hdr-menu-list a')) menu.open = false;
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && menu?.open) {
            menu.open = false;
            menu.querySelector('summary')?.focus();
        }
    });
}

/** Ləngiyərək izləyən sarı kvadrat (doğma kursor qalır). */
export function initCursor() {
    if (!env.fine || env.rm) return;
    const cursor = $('.cursor');
    if (!cursor) return;
    cursor.classList.add('is-ready', 'is-hidden');

    const xTo = gsap.quickTo(cursor, 'x', { duration: 0.45, ease: 'power3' });
    const yTo = gsap.quickTo(cursor, 'y', { duration: 0.45, ease: 'power3' });
    let first = true;

    window.addEventListener('pointermove', (e) => {
        if (e.pointerType !== 'mouse') return;
        if (first) {
            gsap.set(cursor, { x: e.clientX, y: e.clientY });
            first = false;
        }
        xTo(e.clientX);
        yTo(e.clientY);
        const t = e.target instanceof Element ? e.target : null;
        cursor.classList.toggle('is-hidden', !!t?.closest('[data-cursor="hidden"]'));
        cursor.classList.toggle('is-link', !!t?.closest('a, button, summary, label, [role="tab"], input'));
    }, { passive: true });

    document.documentElement.addEventListener('pointerleave', () => cursor.classList.add('is-hidden'));
}

/** Əsas CTA kursora doğru bir az «çəkilir». */
export function initMagnetic() {
    if (!env.fine || env.rm) return;
    $$('[data-magnetic]').forEach((el) => {
        const xTo = gsap.quickTo(el, 'x', { duration: 0.6, ease: 'power3' });
        const yTo = gsap.quickTo(el, 'y', { duration: 0.6, ease: 'power3' });
        el.addEventListener('pointermove', (e) => {
            const r = el.getBoundingClientRect();
            xTo((e.clientX - (r.left + r.width / 2)) * 0.22);
            yTo((e.clientY - (r.top + r.height / 2)) * 0.35);
        });
        el.addEventListener('pointerleave', () => { xTo(0); yTo(0); });
    });
}
