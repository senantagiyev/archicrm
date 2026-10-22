// Yalnız landing üçün ağır hissələr — main.js bunu dinamik import() ilə ayrıca
// chunk kimi yükləyir: Lenis, ScrollTrigger səhnələri (reveal, scrub, eskiz → render,
// pin-lənmiş «Proses») və ilk ziyarət loader-i. /giris və /portal/login bunu YÜKLƏMİR.
import { gsap } from 'gsap';
import { ScrollTrigger } from 'gsap/ScrollTrigger';
import Lenis from 'lenis';

import { env } from './env.js';

export { initScroll } from './scroll.js';
export { runLoader } from './loader.js';

gsap.registerPlugin(ScrollTrigger);

export function initLenis() {
    if (!env.smooth) return null;
    const lenis = new Lenis({ autoRaf: false, smoothWheel: true, lerp: 0.1 });
    lenis.on('scroll', ScrollTrigger.update);
    gsap.ticker.add((t) => lenis.raf(t * 1000));
    gsap.ticker.lagSmoothing(0);
    return lenis;
}

export const refresh = () => ScrollTrigger.refresh();
