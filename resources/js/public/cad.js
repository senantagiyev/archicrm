// «CAD baxış pəncərəsi»: kəsik-kəsik nişangah xətləri, canlı X/Y oxunuşu,
// sürükləyib sahə seçmə (sarı çərçivə) və qeyd kartı. Yalnız dəqiq göstərici.
import { env, $$, pad } from './env.js';

export function initCad() {
    if (!env.fine) return;

    $$('[data-cad]').forEach((cad) => {
        const ui = cad.querySelector('.cad-ui');
        const read = cad.querySelector('[data-cad-read]');
        const sel = cad.querySelector('[data-cad-sel]');
        const card = cad.querySelector('[data-cad-card]');
        const dims = cad.querySelector('[data-cad-dims]');
        const label = cad.dataset.cadLabel || '';
        if (!ui) return;

        let rect = null;
        let raf = 0;
        let px = 0;
        let py = 0;
        let start = null;

        const measure = () => { rect = cad.getBoundingClientRect(); };
        const clamp = (v, max) => Math.min(Math.max(v, 0), max);
        const box = () => {
            const x = Math.min(start.x, px);
            const y = Math.min(start.y, py);
            return { x, y, w: Math.abs(px - start.x), h: Math.abs(py - start.y) };
        };

        const paint = () => {
            raf = 0;
            ui.style.setProperty('--x', `${px}px`);
            ui.style.setProperty('--y', `${py}px`);
            if (read) read.textContent = `X:${pad(px)} Y:${pad(py)}`;
            if (start && sel) {
                const b = box();
                Object.assign(sel.style, { left: `${b.x}px`, top: `${b.y}px`, width: `${b.w}px`, height: `${b.h}px` });
            }
        };

        const onMove = (e) => {
            if (e.pointerType !== 'mouse') return;
            if (!rect) measure();
            px = clamp(e.clientX - rect.left, rect.width);
            py = clamp(e.clientY - rect.top, rect.height);
            if (!raf) raf = requestAnimationFrame(paint);
        };

        cad.addEventListener('pointerenter', (e) => {
            if (e.pointerType !== 'mouse') return;
            measure();
            cad.classList.add('is-cad-on');
        });
        cad.addEventListener('pointerleave', () => {
            if (start) return;
            cad.classList.remove('is-cad-on');
        });
        cad.addEventListener('pointermove', onMove);

        cad.addEventListener('pointerdown', (e) => {
            if (e.pointerType !== 'mouse' || e.button !== 0) return;
            e.preventDefault();
            onMove(e);
            start = { x: px, y: py };
            cad.classList.remove('has-sel');
            cad.classList.add('is-selecting');
            cad.setPointerCapture?.(e.pointerId);
            paint();
        });

        const end = () => {
            if (!start) return;
            const b = box();
            start = null;
            cad.classList.remove('is-selecting');
            if (b.w < 16 || b.h < 16 || !card) return;
            if (dims) dims.textContent = `${label ? `${label} · ` : ''}${Math.round(b.w)} × ${Math.round(b.h)} px`;
            cad.classList.add('has-sel');
            const cw = card.offsetWidth || 220;
            const ch = card.offsetHeight || 70;
            card.style.left = `${Math.min(b.x + b.w + 8, rect.width - cw - 4)}px`;
            card.style.top = `${Math.min(b.y + b.h + 8, rect.height - ch - 4)}px`;
        };
        cad.addEventListener('pointerup', end);
        cad.addEventListener('pointercancel', end);

        window.addEventListener('scroll', () => { rect = null; }, { passive: true });
        window.addEventListener('resize', () => { rect = null; cad.classList.remove('has-sel'); });
    });
}
