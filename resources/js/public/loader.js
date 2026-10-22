// Landing-in ilk ziyarət loader-i (yalnız landing chunk-ı — login / giris yükləmir).
// Çertyoj DƏRHAL çəkilir (şrift tələb etmir); başlıq və jurnal mətni şriftlər
// hazır olanda girir — əks halda ilk ~0.8 s boş kağız görünürdü.
import { gsap } from 'gsap';
import { SplitText } from 'gsap/SplitText';
import { CustomEase } from 'gsap/CustomEase';
import { html, $, store, LINE_SPLIT, LINE_FROM } from './env.js';
import { finalizeBuilding } from './intro.js';

gsap.registerPlugin(CustomEase);
CustomEase.create('archiSplit', 'M0,0 C1,0 0.44,1 1,1');

// Loader nə olursa olsun bu müddətdən sonra çıxarılır (normal axın ~4–5 s).
const LOADER_FAILSAFE_MS = 8000;

/**
 * Mobil: modul jurnalı çertyojun ALTINA, başlıqla arasındakı boşluğa düşür
 * (əvvəl top: 64px idi və çertyoja yapışırdı). Yer çatmırsa ilk sətirlər
 * gizlənir — son modullar («Portal hazırdır») görünür qalır.
 */
function placeLogMobile(log, title, drawBottom) {
    if (!log || !window.matchMedia('(max-width: 767px)').matches) return;
    const GAP = 28;
    const top = Math.round(drawBottom + GAP);
    const room = (title ? title.offsetTop : log.offsetParent?.clientHeight ?? 0) - GAP - top;
    log.style.top = `${top}px`;
    const rows = Array.from(log.children);
    while (rows.length > 2 && log.offsetHeight > room) rows.shift().style.display = 'none';
}

/**
 * Loader: binanın xətt çertyoju + faiz sayğacı + skan xətti; sonda xətt ikiyə
 * bölünür və hero «vərəq» kimi açılır (eskiz → render). ~3 s, klik/düymə ilə keçilir.
 */
export function runLoader({ lenis, onReveal, fonts = Promise.resolve() }) {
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
    placeLogMobile(log, title, hr.bottom - lr.top);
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

    // Mətn: SplitText sətirləri şriftlə ölçülür — şriftləri gözləyir, çertyoju yox.
    const txt = gsap.timeline({ paused: true });
    let titleSplit = null;
    let splitting = false;
    let speed = 1;
    fonts.then(() => {
        if (splitting || finished || !title.isConnected) return;
        titleSplit = SplitText.create(title, { ...LINE_SPLIT });
        txt.set(title, { visibility: 'visible' }, 0)
            .from(titleSplit.lines, { yPercent: LINE_FROM, duration: 0.7, ease: 'power3.out', stagger: 0.06 }, 0)
            .to(log.children, { opacity: 1, duration: 0.25, ease: 'power3.out', stagger: 0.32 }, 0);
        txt.timeScale(speed).play();
    });

    const skip = () => { speed = 7; tl.timeScale(7); txt.timeScale(7); };
    const onKey = (e) => { if (!['Shift', 'Control', 'Alt', 'Meta'].includes(e.key)) skip(); };
    loader.addEventListener('click', skip);
    window.addEventListener('keydown', onKey);

    function split() {
        splitting = true;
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
            txt.kill();
            titleSplit?.revert();
        } catch { /* xəta loader qurularkən baş verib — dinləyicilər yoxdur */ }
    }
}
