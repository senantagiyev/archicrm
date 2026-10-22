// Generates resources/images/pixel-mask.svg — a 20-frame "pixel dither" sprite
// used as a CSS mask for the public-site button / nav hover fill.
//
//   node scripts/pixel-mask.mjs
//
// Each frame is 240×60 units made of 10-unit "pixels" (24×6 cells). Frame 0 is
// empty, frame 19 is full, and every frame is a superset of the previous one, so
// stepping `mask-position` 0% → 100% with `steps(19)` reads as a dissolve fill.
// The fill order sweeps left → right with noise (tweak SWEEP / seed below).
import { writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

const FRAMES = 20;
const COLS = 24;
const ROWS = 6;
const CELL = 10;
const W = COLS * CELL;
const H = ROWS * CELL;
const SWEEP = 0.55; // 0 = pure random dither, 1 = hard left→right wipe

let seed = 7;
const rand = () => ((seed = (seed * 16807) % 2147483647) - 1) / 2147483646;

const cells = [];
for (let y = 0; y < ROWS; y++) {
    for (let x = 0; x < COLS; x++) {
        cells.push({ x, y, rank: (x / (COLS - 1)) * SWEEP + rand() * (1 - SWEEP) });
    }
}
cells.sort((a, b) => a.rank - b.rank);

let paths = '';
for (let f = 0; f < FRAMES; f++) {
    const count = Math.round((f / (FRAMES - 1)) * cells.length);
    let d = '';
    for (let i = 0; i < count; i++) {
        const c = cells[i];
        d += `M${f * W + c.x * CELL} ${c.y * CELL}h${CELL}v${CELL}h-${CELL}z`;
    }
    if (d) paths += `<path d="${d}"/>`;
}

const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${W * FRAMES}" height="${H}" viewBox="0 0 ${W * FRAMES} ${H}" preserveAspectRatio="none" shape-rendering="crispEdges" fill="#000">${paths}</svg>\n`;

const out = fileURLToPath(new URL('../resources/images/pixel-mask.svg', import.meta.url));
writeFileSync(out, svg);
console.log(`pixel-mask.svg: ${FRAMES} frames, ${(svg.length / 1024).toFixed(1)} KB`);
