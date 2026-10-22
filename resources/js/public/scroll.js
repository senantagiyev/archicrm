// Scroll effektləri: sətir açılışı, blokların qalxması, rənglənən mətn,
// eskiz → render mürəkkəb maskası və pin-lənmiş «Proses» bölməsi.
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import { SplitText } from 'gsap/SplitText';
import { html, $, $$, pad, LINE_SPLIT, LINE_FROM } from './env.js';

/** Başlıq sətirləri maskadan qalxır; bitəndə split geri qaytarılır. */
function lineReveals() {
    $$('[data-lines]').forEach((el) => {
        const split = SplitText.create(el, { ...LINE_SPLIT });
        gsap.from(split.lines, {
            yPercent: LINE_FROM,
            duration: 1,
            ease: 'power3.out',
            stagger: 0.08,
            scrollTrigger: { trigger: el, start: 'top 86%', once: true },
            onComplete: () => split.revert(),
        });
    });
}

/** Bloklar aşağıdan qalxır (bir anda görünənlər pilləli). */
function fadeUps() {
    const items = $$('[data-up]');
    if (!items.length) return;
    gsap.set(items, { autoAlpha: 0, y: 28 });
    ScrollTrigger.batch(items, {
        start: 'top 92%',
        once: true,
        onEnter: (batch) => gsap.to(batch, {
            autoAlpha: 1, y: 0, duration: 1, ease: 'power3.out', stagger: 0.08, clearProps: 'transform',
        }),
    });

    // İmkan ikonları qələmlə çəkilir.
    $$('.feat-grid').forEach((grid) => {
        const paths = $$('.feat-ico path', grid);
        gsap.set(paths, { strokeDasharray: 100, strokeDashoffset: 100 });
        ScrollTrigger.create({
            trigger: grid,
            start: 'top 80%',
            once: true,
            onEnter: () => gsap.to(paths, { strokeDashoffset: 0, duration: 1.4, ease: 'power2.inOut', stagger: 0.12 }),
        });
    });

    $$('[data-settle]').forEach((el) => {
        gsap.from(el, {
            scale: 0.94, autoAlpha: 0, duration: 1.6, ease: 'expo.out',
            scrollTrigger: { trigger: el, start: 'top 80%', once: true },
        });
    });
}

/** Bir abzas: scroll-la hərf-hərf boz → mürəkkəb. Ekran oxuyucu üçün ayrıca nüsxə. */
function scrubText() {
    $$('[data-scrub]').forEach((el) => {
        const copy = document.createElement('p');
        copy.className = 'sr-only';
        copy.textContent = el.textContent;
        el.before(copy);
        el.setAttribute('aria-hidden', 'true');

        const split = SplitText.create(el, { type: 'words,chars', aria: 'none' });
        gsap.fromTo(split.chars, { color: '#a3a39c' }, {
            color: '#111111',
            ease: 'none',
            stagger: 0.03,
            scrollTrigger: { trigger: el, start: 'top 82%', end: 'bottom 42%', scrub: true },
        });
    });
}

/** Eskiz → render: SVG mask yolu scroll-a bağlı aşağı «axır». */
function inkWipe() {
    const art = $('[data-ink]');
    const path = $('[data-ink-path]');
    if (!art || !path) return;
    const st = { y: -60, b: 0 };
    const set = () => path.setAttribute('d', `M-40 -40H640V${st.y.toFixed(1)}Q300 ${(st.y + st.b).toFixed(1)} -40 ${st.y.toFixed(1)}Z`);
    set();
    gsap.to(st, {
        y: 690, b: 180, ease: 'none', onUpdate: set,
        scrollTrigger: { trigger: art, start: 'top 72%', end: 'bottom 55%', scrub: 0.6 },
    });

    const lines = $$('.int-lines > *', art);
    gsap.fromTo(lines, { strokeDasharray: 100, strokeDashoffset: 100 }, {
        strokeDashoffset: 0, duration: 1.4, ease: 'power1.out', stagger: { amount: 0.9 },
        scrollTrigger: { trigger: art, start: 'top 85%', once: true },
    });
}

/** «Proses»: ≥1024px-də pin; 5 addım, plan addım-addım qurulur. */
function processPin() {
    const sec = $('[data-proc]');
    if (!sec) return;

    const mm = gsap.matchMedia();
    mm.add('(min-width: 1024px)', () => {
        const stage = $('[data-proc-stage]', sec);
        const steps = $$('[data-proc-step]', sec);
        const ticks = $$('[data-proc-tick]', sec);
        const progress = $('[data-proc-progress]', sec);
        const label = $('[data-proc-label]', sec);
        const plan = $('[data-proc-plan]', sec);
        const group = (n) => $(`.pl-step[data-step="${n}"]`, plan);
        const draws = (n, sel = '[pathLength]') => $$(sel, group(n));
        const titles = steps.map((s) => s.querySelector('.proc-title')?.textContent.trim() ?? '');

        sec.classList.add('is-pinned');
        let active = -1;
        const setActive = (i) => {
            if (i === active) return;
            active = i;
            ticks.forEach((t, k) => t.classList.toggle('is-active', k === i));
            if (label) label.textContent = `${pad(i + 1, 2)} / ${titles[i]}`;
        };

        gsap.set(steps, { autoAlpha: 0, yPercent: 6 });
        gsap.set(steps[0], { autoAlpha: 1, yPercent: 0 });
        setActive(0);

        const walls = $$('.pl-wall', plan);
        const tl = gsap.timeline({
            defaults: { ease: 'none' },
            scrollTrigger: {
                trigger: stage,
                start: 'top top+=8',
                end: () => `+=${window.innerHeight * 4}`,
                pin: true,
                scrub: 0.6,
                anticipatePin: 1,
                invalidateOnRefresh: true,
                // Pin zamanı başlıq gizli qalır (bax: public.css → html.hdr-pinned).
                onToggle(self) { html.classList.toggle('hdr-pinned', self.isActive); },
                onUpdate(self) {
                    setActive(Math.min(4, Math.floor(self.progress * 5)));
                    if (progress) gsap.set(progress, { scaleX: self.progress });
                },
            },
        });

        // addım mətnləri
        steps.forEach((step, i) => {
            if (!i) return;
            tl.to(steps[i - 1], { autoAlpha: 0, yPercent: -6, duration: 0.25 }, i - 0.1)
                .fromTo(step, { autoAlpha: 0, yPercent: 6 }, { autoAlpha: 1, yPercent: 0, duration: 0.25 }, i);
        });

        // 1 · Brif
        // 1-ci addım scroll-scrub DEYİL: bölmə görünəndə çəkilir ki, pin başlamamış
        // vərəq boş qalmasın. (Kəsik xətlərin öz dash naxışı var — onlar çəkilmir.)
        const brief = gsap.timeline({ paused: true })
            .fromTo($$('.pl-dash, .pl-axis', group(1)), { autoAlpha: 0 }, { autoAlpha: 1, duration: 0.6, stagger: 0.05 }, 0)
            .fromTo(draws(1, 'circle'), { strokeDasharray: 100, strokeDashoffset: 100 }, { strokeDashoffset: 0, duration: 0.6, stagger: 0.06 }, 0.3)
            .fromTo($$('text', group(1)), { autoAlpha: 0 }, { autoAlpha: 1, duration: 0.4, stagger: 0.04 }, 0.4);
        ScrollTrigger.create({ trigger: stage, start: 'top 75%', once: true, onEnter: () => brief.play() });
        tl.to({}, { duration: 1 }, 0);
        // 2 · Konsept — divarlar ekran kənarından uçub gəlir
        tl.fromTo(walls, {
            x: (i) => [-700, 700, 0, 0][i % 4],
            y: (i) => [0, 0, -520, 520][i % 4],
            opacity: 0,
        }, { x: 0, y: 0, opacity: 1, duration: 0.6, ease: 'power2.out', stagger: 0.015 }, 1)
            .fromTo(draws(2, '.pl-draw'), { strokeDasharray: 100, strokeDashoffset: 100 }, { strokeDashoffset: 0, duration: 0.3, stagger: 0.01 }, 1.55)
            .fromTo($$('.pl-room', group(2)), { autoAlpha: 0 }, { autoAlpha: 1, duration: 0.2, stagger: 0.04 }, 1.7);
        // 3 · Smeta
        tl.fromTo(draws(3), { strokeDasharray: 100, strokeDashoffset: 100 }, { strokeDashoffset: 0, duration: 0.5, stagger: 0.01 }, 2.05)
            .fromTo([...$$('text', group(3)).filter((t) => !t.closest('.pl-tag')), ...$$('.pl-tag', group(3))], { autoAlpha: 0 }, { autoAlpha: 1, duration: 0.2, stagger: 0.04 }, 2.4);
        // 4 · Təsdiq
        tl.fromTo($$('.pl-ok', group(4)), { opacity: 0 }, { opacity: 0.55, duration: 0.25, stagger: 0.08 }, 3.05)
            .fromTo($('.pl-stamp', group(4)), { autoAlpha: 0, scale: 1.25, transformOrigin: '50% 50%' }, { autoAlpha: 1, scale: 1, duration: 0.25, ease: 'back.out(2)' }, 3.55);
        // 5 · Müəllif nəzarəti
        tl.fromTo(draws(5), { strokeDasharray: 100, strokeDashoffset: 100 }, { strokeDashoffset: 0, duration: 0.5, stagger: 0.03 }, 4.05)
            .fromTo($$('.pl-pin', group(5)), { autoAlpha: 0, scale: 0, transformOrigin: '50% 50%' }, { autoAlpha: 1, scale: 1, duration: 0.2, ease: 'back.out(2.5)', stagger: 0.08 }, 4.5)
            .to({}, { duration: 0.25 }, 4.75);

        return () => {
            sec.classList.remove('is-pinned');
            html.classList.remove('hdr-pinned');
            ticks.forEach((t) => t.classList.remove('is-active'));
        };
    });
}

export function initScroll() {
    lineReveals();
    fadeUps();
    scrubText();
    inkWipe();
    processPin();
}
