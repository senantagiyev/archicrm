// Ümumi mühit bayraqları — bütün ictimai modullar buradan oxuyur.
export const html = document.documentElement;

export const env = {
    page: html.dataset.page || '',
    // Inline <head> skripti `rm` sinfini qoyur; JS-də də yoxlayırıq.
    rm: html.classList.contains('rm') || window.matchMedia('(prefers-reduced-motion: reduce)').matches,
    // Kursor, CAD baxışı, maqnit düymə — yalnız dəqiq göstərici + hover.
    fine: window.matchMedia('(any-hover: hover) and (any-pointer: fine)').matches,
    smooth: !html.hasAttribute('data-no-smooth'),
};

export const $ = (sel, root = document) => root.querySelector(sel);
export const $$ = (sel, root = document) => Array.from(root.querySelectorAll(sel));

export const store = {
    get(key) {
        try { return window.sessionStorage.getItem(key); } catch { return null; }
    },
    set(key, value) {
        try { window.sessionStorage.setItem(key, value); } catch { /* private mode */ }
    },
};

export const pad = (n, len = 4) => String(Math.max(0, Math.round(n))).padStart(len, '0');

// Sətir açılışı üçün ortaq SplitText parametrləri. Maskanın (.sl-mask) yuxarı/aşağı
// padding-i var (public.css) — Ü/Ö/İ nöqtələri və Ş/Ç quyruqları açılış zamanı
// kəsilmir, gizli vəziyyətdə isə maskadan «sızmır». Ona görə sürüşmə 110% yox, 150%-dir.
export const LINE_SPLIT = { type: 'lines', mask: 'lines', linesClass: 'sl', aria: 'none' };
export const LINE_FROM = 150;
