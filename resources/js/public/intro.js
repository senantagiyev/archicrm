// Səhifə girişi (hər üç səhifə). Landing loader-i ayrıca chunk-dadır: loader.js.
import { gsap } from 'gsap';
import { SplitText } from 'gsap/SplitText';
import { html, $, $$, LINE_SPLIT, LINE_FROM } from './env.js';

const done = () => html.classList.remove('is-animating');

/** Çertyojun «qələmlə» çəkilişi (+ render qatının aşağıdan açılması). */
function drawBuilding(tl, svg, at = 0) {
    if (!svg) return;
    const lines = svg.querySelectorAll('.bldg-lines > *');
    tl.fromTo(lines, { strokeDasharray: 100, strokeDashoffset: 100 }, {
        strokeDashoffset: 0, duration: 1.1, ease: 'power1.out', stagger: { amount: 1.1 },
    }, at);
    tl.fromTo(svg.querySelector('.bldg-axes'), { opacity: 0 }, { opacity: 1, duration: 0.8 }, at + 0.3);
    const render = svg.querySelector('.bldg-render');
    if (render) {
        tl.fromTo(render, { clipPath: 'inset(100% 0% 0% 0%)' }, {
            clipPath: 'inset(0% 0% 0% 0%)', duration: 1.3, ease: 'expo.inOut',
        }, at + 1.0);
    }
    const hot = svg.querySelector('.bldg-hot');
    if (hot) tl.fromTo(hot, { opacity: 0 }, { opacity: 1, duration: 0.4 }, at + 2.1);
}

/** Bina tam çəkilmiş vəziyyətdə (loader-dən sonra; inline stil CSS-i üstələyir). */
export function finalizeBuilding(svg) {
    if (!svg) return;
    gsap.set(svg.querySelectorAll('.bldg-lines > *'), { strokeDasharray: 100, strokeDashoffset: 0 });
    gsap.set(svg.querySelector('.bldg-render'), { clipPath: 'inset(0% 0% 0% 0%)' });
    gsap.set([svg.querySelector('.bldg-axes'), svg.querySelector('.bldg-hot')].filter(Boolean), { opacity: 1 });
}

/**
 * Səhifənin giriş timeline-ı (dayandırılmış qaytarılır).
 * withDrawing=false — loader artıq binanı göstərib.
 */
export function buildIntro({ withDrawing = true } = {}) {
    const tl = gsap.timeline({ paused: true, onComplete: done });
    // Boş hədəf siyahısı GSAP xəbərdarlığı verir — yalnız mövcud elementlər.
    const ft = (targets, from, to, at) => { if (targets.length) tl.fromTo(targets, from, to, at); };

    ft($$('.hdr-logo, .hdr-menu, .hdr [data-intro-fade]'), { autoAlpha: 0 }, {
        autoAlpha: 1, duration: 0.9, ease: 'power3.out', stagger: 0.06,
    }, 0);

    $$('[data-rule="x"]').forEach((ln) => {
        tl.fromTo(ln, { scaleX: 0 }, { scaleX: 1, duration: 1.2, ease: 'none' }, 0);
    });

    $$('[data-intro-lines]').forEach((el) => {
        const split = SplitText.create(el, { ...LINE_SPLIT });
        tl.set(el, { autoAlpha: 1 }, 0.1);
        tl.from(split.lines, {
            yPercent: LINE_FROM, duration: 1, ease: 'power3.out', stagger: 0.09,
            onComplete: () => split.revert(),
        }, 0.15);
    });

    ft($$('main [data-intro-fade]'), { autoAlpha: 0 }, { autoAlpha: 1, duration: 0.8, ease: 'power2.out' }, 0.1);
    ft($$('[data-intro-bar]'), { scaleX: 0 }, { scaleX: 1, duration: 1, ease: 'expo.out' }, 0.75);
    ft($$('[data-intro-up]'), { autoAlpha: 0, y: 28 }, {
        autoAlpha: 1, y: 0, duration: 1, ease: 'power3.out', stagger: 0.1, clearProps: 'transform',
    }, 0.35);

    const cards = $$('[data-intro-card]');
    if (cards.length) {
        tl.fromTo(cards, { autoAlpha: 0, y: 36 }, {
            autoAlpha: 1, y: 0, duration: 1, ease: 'power3.out', stagger: 0.12, clearProps: 'transform',
        }, 0.3);
        tl.fromTo(cards.map((c) => c.querySelector('.bp-ico path')), { strokeDasharray: 100, strokeDashoffset: 100 }, {
            strokeDashoffset: 0, duration: 1.2, ease: 'power2.inOut', stagger: 0.12,
        }, 0.6);
    }

    if (withDrawing) {
        drawBuilding(tl, $('[data-hero-bldg]'), 0);
        drawBuilding(tl, $('[data-login-draw] .bldg'), 0.1);
    }

    return tl;
}
