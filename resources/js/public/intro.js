// Səhifə girişi (hər üç səhifə) və landing-in ilk ziyarət loader-i.
import { gsap } from 'gsap';
import { SplitText } from 'gsap/SplitText';
import { CustomEase } from 'gsap/CustomEase';
import { html, $, $$, store, LINE_SPLIT, LINE_FROM } from './env.js';

gsap.registerPlugin(CustomEase);
CustomEase.create('archiSplit', 'M0,0 C1,0 0.44,1 1,1');

const done = () => html.classList.remove('is-animating');
// Loader nə olursa olsun bu müddətdən sonra çıxarılır (normal axın ~4–5 s).
const LOADER_FAILSAFE_MS = 8000;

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
function finalizeBuilding(svg) {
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

/**
 * Loader: binanın xətt çertyoju + faiz sayğacı + skan xətti; sonda xətt ikiyə
 * bölünür və hero «vərəq» kimi açılır (eskiz → render). ~3 s, klik/düymə ilə keçilir.
 */
export function runLoader({ lenis, onReveal }) {
    const loader = $('[data-loader-el]');
    const heroSvg = $('[data-hero-bldg]');
    const view = $('[data-hero-view]');
    if (!loader || !heroSvg || !view) {
        html.classList.remove('has-loader');
        onReveal();
        return;
    }

    store.set('archi:loader', '1');

    // Sərt təhlükəsizlik toru: animasiya callback-ində xəta olsa və ya timeline
    // dayansa da loader səhifəni əbədi örtmür.
    let revealed = false;
    let finished = false;
    const reveal = () => { if (revealed) return; revealed = true; onReveal(); };
    const hard = window.setTimeout(() => {
        if (finished) return;
        try { gsap.killTweensOf(loader.querySelectorAll('*')); finalizeBuilding(heroSvg); } catch { /* davam */ }
        try { reveal(); } finally { finish(); }
    }, LOADER_FAILSAFE_MS);

    if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
    window.scrollTo(0, 0);
    lenis?.stop();

    const sheet = loader.querySelector('.loader-sheet');
    const draw = loader.querySelector('[data-loader-draw]');
    const scan = loader.querySelector('[data-loader-scan]');
    const pct = loader.querySelector('[data-loader-pct]');
    const line = loader.querySelector('.loader-line');
    const band = loader.querySelector('.loader-band');
    const title = loader.querySelector('[data-loader-title]');
    const log = loader.querySelector('[data-loader-log]');
    const [splitT, splitB] = loader.querySelectorAll('.loader-split');

    // Loader çertyojunu hero-dakı binanın üstünə dəqiq qoy — açılanda xətlər üst-üstə düşür.
    const lr = loader.getBoundingClientRect();
    const hr = heroSvg.getBoundingClientRect();
    Object.assign(draw.style, {
        left: `${hr.left - lr.left}px`, top: `${hr.top - lr.top}px`,
        width: `${hr.width}px`, height: `${hr.height}px`,
    });
    const scanY = Math.round(hr.top - lr.top + hr.height * 0.56);
    scan.style.top = `${scanY}px`;

    const counter = { v: 0 };
    const tl = gsap.timeline({ onComplete: split });
    tl.to(draw.querySelectorAll('.bldg-lines > *'), {
        strokeDashoffset: 0, duration: 1, ease: 'power1.out', stagger: { amount: 1.6 },
    }, 0);
    tl.to(draw.querySelector('.bldg-axes'), { opacity: 1, duration: 0.6 }, 0.4);
    tl.to(counter, {
        keyframes: [
            { v: 60, duration: 1.3, ease: 'power2.out' },
            { v: 100, duration: 1.2, ease: 'power3.out' },
        ],
        onUpdate() {
            pct.textContent = `${String(Math.round(counter.v)).padStart(3, '0')}%`;
            gsap.set([line, band], { scaleX: counter.v / 100 });
            gsap.set(pct, { x: (lr.width - 120) * (counter.v / 100) * 0.92 });
        },
    }, 0);
    tl.to(log.children, { opacity: 1, duration: 0.25, ease: 'power3.out', stagger: 0.32 }, 0.1);
    const titleSplit = SplitText.create(title, { ...LINE_SPLIT });
    tl.from(titleSplit.lines, { yPercent: LINE_FROM, duration: 0.7, ease: 'power3.out', stagger: 0.06 }, 0.1);

    const skip = () => tl.timeScale(7);
    const onKey = (e) => { if (!['Shift', 'Control', 'Alt', 'Meta'].includes(e.key)) skip(); };
    loader.addEventListener('click', skip);
    window.addEventListener('keydown', onKey);

    function split() {
        loader.removeEventListener('click', skip);
        window.removeEventListener('keydown', onKey);
        finalizeBuilding(heroSvg);

        const vr = view.getBoundingClientRect();
        const topT = vr.top - lr.top;
        const botT = vr.bottom - lr.top;
        const st = { a: scanY, b: scanY };
        gsap.set([splitT, splitB], { display: 'block', top: scanY });
        gsap.set(line, { opacity: 0 });

        gsap.timeline({ onComplete: finish })
            .to([pct, band], { autoAlpha: 0, duration: 0.3 }, 0)
            .to(st, {
                a: topT, b: botT, duration: 0.95, ease: 'archiSplit',
                onUpdate() {
                    sheet.style.setProperty('--a', `${st.a}px`);
                    sheet.style.setProperty('--b', `${st.b}px`);
                    splitT.style.top = `${st.a}px`;
                    splitB.style.top = `${st.b}px`;
                },
            }, 0)
            .to([title, log, loader.querySelector('.loader-meta'), loader.querySelector('.loader-hint')], {
                autoAlpha: 0, duration: 0.4,
            }, 0)
            .to([splitT, splitB], { backgroundColor: '#b5b5ae', duration: 0.6 }, 0.35)
            .add(reveal, 0.45)
            .to(sheet, { autoAlpha: 0, duration: 0.5, ease: 'power2.out' }, 0.8)
            .to([splitT, splitB], { autoAlpha: 0, duration: 0.35 }, 1.05);
    }

    function finish() {
        if (finished) return;
        finished = true;
        window.clearTimeout(hard);
        html.classList.remove('has-loader');
        loader.remove();
        lenis?.start();
        try {
            loader.removeEventListener('click', skip);
            window.removeEventListener('keydown', onKey);
            titleSplit.revert();
        } catch { /* xəta loader qurularkən baş verib — dinləyicilər yoxdur */ }
    }
}
