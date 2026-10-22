# Heron AI (heronaiapp.com) — Design and Motion Teardown for ArchiCRM

Source: https://heronaiapp.com/ (Awwwards Site of the Day, built by Bearplus). Analysed 2026-10-22 in a
live browser at 1440×900, 1024×768 and 375×812. Values come from computed styles, the site's inline
`<style>` blocks, the shared Webflow CSS, and runtime GSAP/ScrollTrigger introspection
(`gsap.globalTimeline`, `ScrollTrigger.getAll()`). The custom JS bundle
(`heronai-bp.netlify.app/main.js`, 290 KB, loaded by `config.js` via dynamic `import()`) is **obfuscated**
(string-array + rotating decoder), so the timelines below were read from the running GSAP instances rather than from source.

Goal: copy the *feel*, not the content or assets. Every effect below has a vanilla recipe at the end.

---

## 1. Overview and mood

- **"Architectural drawing sheet" metaphor.** The whole viewport is a drawing sheet: an 8px inset frame,
  1px grey hairlines dividing everything into cells, "+" registration marks at line crossings, dashed
  construction lines, mono-font coordinates (`[0,0]`, `[512,0]`, `X:713PX Y:308PX`), dimension lines.
- **Paper, graphite, safety orange.** Warm off-white paper with grain, near-black graphite text, one loud
  orange accent used sparingly (CTA, cursor square, annotations, active numbers).
- **Line art becomes rendering.** The recurring motif: a CAD line drawing is drawn stroke by stroke, then a
  shaded/hatched illustration is revealed over it (loader, intro section, CTA). This maps directly onto
  architecture: sketch → render.
- **Engineering-precise motion.** Short, mostly `power`/`expo` eases. Nothing bounces. Hover effects are
  pixel-dither fills and text rolls, not glows or shadows. Radius is 0 everywhere.
- **Tech stack:** Webflow + jQuery, Lenis 1.1.5 (wrapper mode), GSAP 3.12.5 + ScrollTrigger, SplitText 3.13
  + TextPlugin 3.13, Barba 2.10.3 (+prefetch), Swiper 11. Custom code is one Vite bundle.

---

## 2. Design tokens (paste-ready)

Unit system: `html { font-size: 0.5787037vw }` → **1rem = 10px at a 1728px design width** (fluid). Breakpoints:
`≤991px → 1.1990408vw` (1rem = 10px at 834px), `≤767px → 2.5445293vw` (1rem = 10px at 393px).
Every size below is in that rem. For ArchiCRM, either adopt the same fluid rem or clamp it
(`font-size: clamp(8px, 0.5787vw, 11px)`) so big monitors don't over-scale.

```css
:root {
  /* colour — exact values from the site */
  --paper:            #f5f5ee;  /* average of the 248px grain tile; luminance range 238–249 */
  --paper-solid:      #f5f5ed;  /* used as flat fill in button exit state */
  --ink:              #282828;  /* --content--primary: headings, active text, dark fills */
  --ink-2:            #414140;  /* --content--secondary */
  --ink-3:            #282828b8;/* --content--terriary (72% ink): body copy, nav idle */
  --granite:          #626260;
  --surface:          #72726f;  /* muted UI */
  --disabled:         #b4b4b0;  /* scrub-text start colour, disabled */
  --line:             #b3b3af;  /* ALL hairlines, borders, dashes, frame */
  --brand:            #fa3600;  /* --content--brand: CTA fill, numbers, annotation cards */
  --brand-cursor:     #dd6013;  /* the 6px cursor square (slightly warmer) */
  --selection-bg:     #e15c46;
  --white:            #ffffff;

  /* geometry */
  --border: max(1px, .1rem);           /* --size--border */
  --frame-inset: .8rem;                /* page frame + header offset */
  --pad-hero: calc(4.4rem + 1rem*2);   /* 6.4rem; 5.2rem ≤991, 4.4rem ≤767 */
  --screen-h: calc(100dvh - 1.6rem);   /* hero height inside the frame */
  --radius: 0;

  /* motion */
  --ease-out-quint: cubic-bezier(0.23, 1, 0.32, 1);    /* button/icon slides, 0.5s */
  --ease-snap:      cubic-bezier(0.625, 0.05, 0, 1);   /* colour on buttons, 0.3–0.48s */
  --ease-draw:      cubic-bezier(0.22, 1, 0.36, 1);    /* SVG stroke draw (CSS) */
  --ease-split:     cubic-bezier(1, 0, 0.44, 1);       /* loader scan-line split, 0.8s */
  --dur-ui: .4s;                                       /* colour/opacity transitions */

  /* transition engine vars (animated on <html> by GSAP) */
  --trans-percent: 0%;
  --mask-percent: 0%;
  --size--line: 0px;
}
::selection { background: var(--selection-bg); color: #fff; }
```

**Grain texture.** Not a CSS noise filter: `body, .bg-global { background-image: url(bg.svg); background-repeat: repeat; }`
where `bg.svg` is a 124×124 SVG wrapping a 248×248 base64 PNG (2× for retina) of paper noise, avg `#f5f5ee`.
Every opaque panel (header, dropdown, cards, cookie banner, loader) also gets `.bg-global` so the grain is
continuous and panels never look "flat white". Recreate: export a 248px seamless noise PNG (≈3% luminance
variance on #f5f5ee) and tile at 124px.

**Hover grid pattern** (`--bg-grid`): 64×64 SVG, 0.5px `#b3b3af` lines at 24% opacity forming a square with
gaps at corners + 1px corner dots, used at `background-size: 6.4rem` behind cards on hover.

**Dashed line**: `border.svg` 1×16 with `stroke-dasharray="1 3 10 3"` (dot-dash "centre line" pattern, like
CAD), tiled `repeat-y` at `0.1rem 1.6rem` (horizontal variant `1.6rem 0.1rem`).

---

## 3. Typography

Fonts: **BT Grotesk** (400/500/600/700 + italics) for everything; **Geist Mono 500** for labels, nav, buttons.

| Role | Family | Size | Line-height | Tracking | Weight | Case |
|---|---|---|---|---|---|---|
| Body (`.body`) | BT Grotesk | 1.6rem | 1.3 | -0.02em | 500 | — , colour `--ink-3` |
| H1 (`.heading.h1`) hero | BT Grotesk | 5.6rem | 1.0 | -0.02em | 700 | UPPER |
| H2 | BT Grotesk | 4.8rem | 1.0 | -0.02em | 600 | UPPER |
| H3 (section titles) | BT Grotesk | 4.0rem (3.2 ≤991, 2.4 ≤767) | 1.0 | -0.02em | 600 | UPPER |
| H4 | BT Grotesk | 3.2rem | 1.0 (1.2 ≤991) | -0.02em | 600 | UPPER |
| H5 / H6 | BT Grotesk | 2.8 / 2.4rem | 1.0 / 1.1 | -0.02em | 600 | UPPER |
| txt-20 / 24 / 32 | BT Grotesk | 2.0 / 2.4 / 3.2rem | 1.2 / – / 1.1 | -0.02em | 500 | — |
| Mono label (`.txt-font-mono.txt-14`) | Geist Mono | 1.4rem | 1.4 (1.1 mobile) | 0 | 500 | UPPER |
| Mono small (txt-12 / txt-10) | Geist Mono | 1.2 / 1.0rem | 1.3 | 0 | 500 | UPPER |

Rules: `font-kerning: none; -webkit-font-smoothing: antialiased;` on html. Headlines are always uppercase
and set solid (lh 1.0). Line-split masks use `margin: -0.2em 0` (first line -0.1em top, last -0.1em bottom) so
`overflow:hidden` masks don't clip ascenders. A "trim-textbox" utility uses
`--trim-top: calc(-0.5lh + 0.42em)` / `--trim-bot: calc(-0.5lh + 0.58em)` to trim leading so text aligns
exactly to cell lines.

---

## 4. Layout / grid system

- **Page frame**: `.main-deco { position: fixed; inset: 0; padding: .8rem; pointer-events: none; z-index: 100000 }`
  contains four absolutely positioned 1px lines (top/bot/left/right). Content scrolls *inside* the frame
  (`.main-inner` is the Lenis wrapper, `overflow:hidden`, height = viewport − 1.6rem).
- **12-col grid**: `.grid { display:grid; grid-template-columns: repeat(12, minmax(1px,1fr)); column-gap: 2rem }`.
- **Cells, not cards.** Sections are split by `.line` elements (absolute, `background: var(--line)`,
  1px thick, `pointer-events:none`) positioned `top/bot/left/right` inside each cell — not CSS borders. This
  lets every line be animated (scaleX/scaleY draw) and lets "+" markers sit on crossings.
- **"+" markers**: two 1px lines (`.home-hero-img-plus-line` vertical + horizontal) ~1.2rem long centred on
  intersections at the hero corners. Some markers animate: `[data-anim="plus"]` rotates 45°→0° in
  `steps(1)` every 0.8s (ticking crosshair).
- **Header**: `position: fixed; top/left/right: .8rem`. Left: logo cell (padding 1.2rem 0 1.2rem 3.2rem,
  isometric-box icon + wordmark). Right: equal-width mono cells (≈16.4rem each) PRODUCT / PRICING /
  RESOURCES / ABOUT + orange CONTACT US cell with a → arrow bottom-right. Cells separated by 1px lines;
  dropdown indicator = tiny corner "◢" glyph (`.header-menu-item-ic`, 0.6rem) at bottom-right.
- **Hero**: height `100dvh - 1.6rem`, padding-top 6.4rem. Big illustration centred in a framed area with
  "+" at all 4 corners; bottom strip = 3 cells: headline (padding 2.4rem 3.2rem, bottom-left), description
  (1.6rem padding) and "DISCOVER MORE →" mono link; under it a full-width ticker strip.
- Cookie banner: fixed bottom-right `.8rem`, width 72.15rem, padding `.6rem .8rem .6rem 1.6rem`,
  grain bg, mono orange "LEARN MORE", ACCEPT (orange fill) / REJECT (outline). Appears with
  `opacity 0→1 (0.4s)` + `translateY(5%)→0 (0.35s)`.

---

## 5. Loader (first load) — exact timeline

Structure (`.loading`, fixed, inset .8rem, z-index max): white sheet with grain; a centred **line-art
building elevation** (inline SVG, 64 `<line>`s); a full-width **orange scan line** with a mono `%` label at
its left end; bottom-left big uppercase 4-line statement (H4); bottom-right a mono "spec sheet"
(`TYPE : … / FOUNDED : … / LOCATION : …`) plus a boot log `001 INITIALIZE CORE SYSTEM … 010 START EXECUTION`;
a faint ruler crosshair with live coordinates (`1131 / 1131`).

Master timeline, duration **5.5s**, all children start at 0:

| Target | Tween | Duration / ease |
|---|---|---|
| 64 SVG lines of the drawing | `strokeDashoffset: len → 0` | 1.3s `power1.out`, `stagger: { amount: 3, from: "start" }` |
| Headline lines (7 split lines) | `yPercent: 100→0, opacity 0→1` | 0.5s `power2.out`, stagger 0.02 |
| `%` label | `opacity 0→1` | 0.6s `power2.out` |
| Counter object | keyframes: `0→60` (3s `power2.out`), `60→100` (2.5s `power3.out`); `onUpdate` writes the integer into the label and moves the scan line | 5.5s |
| 15 spec/boot-log rows | `opacity 0→1` | 0.25s `power3.out`, **stagger 0.3** (typewriter-ish cadence) |
| Boot log suffix | CSS spinner `content: '-' '\\' '|' '/'` via `steps(4)` 0.6s infinite (`.loading-more::after`) | — |

`onComplete` (≈5.5s) → **"scan-line split" reveal**:
1. `%` label fades `opacity→0` 0.4s `power2.out`.
2. The single orange line becomes two: `.item-top` tweens `y → -(distance to hero top)`, `.item-bot` →
   `+(distance to hero bottom)`, both **0.8s `cubic-bezier(1,0,0.44,1)`** and colour `#fa3600 → #b3b3af`.
   In `onUpdate`, the rendered hero image's `clip-path: polygon(...)` is set to the band between the two
   lines, so the shaded illustration is revealed as a horizontal slot that opens up/down from the scan
   line over the line drawing. The two lines land exactly where the hero frame's top/bottom hairlines are,
   so they *become* the frame (then `.loading` gets `.loaded` → `display:none`).
3. Simultaneously the loader text and line-art fade out (see screenshots 3–6).
4. Page intro (fires on loader end and on every Barba enter):
   - Header logo, each nav cell, mono texts: `opacity 0→1`, 1s `power3` (`power3.out`), clearProps.
   - Hero frame lines: vertical `scaleY 0→1`, horizontal `scaleX 0→1`, **1.2s ease `none`**,
     `transformOrigin: top left` (some `bottom right`) — the frame is "ruled" in with a pen.
   - Hero deco backgrounds / border: `opacity 0→1` 1s `power3`.
   - Hero bottom work strip: `opacity 0, y: 2.67rem → 0`, 1s `power3`.
   - Hero H1 lines: SplitText line reveal (§6).

Total perceived intro ≈ 7.3s. On mobile the loader is the same, stacked vertically.

---

## 6. Text reveal patterns (4 reusable presets)

All presets are created with ScrollTrigger in the `.main-inner` scroller; most are `once: true`.

1. **Line rise (default for every heading/paragraph)** — SplitText `type: "lines"`, each line wrapped in
   `.bp-mask-line-mask { overflow:hidden }`. `from {autoAlpha:0, yPercent:100}` → `to {autoAlpha:1, yPercent:0}`,
   **0.8s `power2.out`, stagger 0.02**. Trigger `start: "top+=55% bottom"` (element's 55% point hits the
   viewport bottom; hero/header items use 40–65%). After completion the split is reverted.
2. **Fade-up block** (buttons, forms, numbers, small texts) — `from {opacity:0, y: 2.67rem}` (≈26.7px at
   1440) → `{opacity:1, y:0}`, **1s `power3`**, `clearProps: "all"`, `immediateRender: true`.
3. **Image settle** (`.home-why-item-img-inner`, CTA image, footer logo, team photos) — `to {scale:1, autoAlpha:1}`
   from a slightly larger/smaller hidden state, **1.6s `expo.out`**, `overwrite:true`, trigger `top+=45% bottom`.
4. **Scroll-scrubbed ink-colour text** (intro paragraph "THE REPETITIVE PARTS OF MODELLING…") — SplitText
   chars (127 chars). `fromTo color: #b3b3af → #282828`, each 0.5s, **stagger 0.03**, scrubbed
   (`scrub: true`, `start: "center bottom+=10%"`, `end: "center top+=40%"`). Reading progress = scroll.
5. (bonus) **Keyframed colour flash** used on smaller label groups: `keyframes: { color: [start, mid, end], easeEach: "power2.in" }`,
   1s (0.8s on fast mode), stagger 0.08 (0.03 fast).

---

## 7. Scroll effects per section (home page)

Lenis: `new Lenis({ wrapper: '.main-inner', content: <container>, smoothWheel: true, syncTouch: true,
smoothTouch: false, infinite: false })` (default lerp 0.1). `lenis.on('scroll', ScrollTrigger.update)`;
`gsap.ticker.lagSmoothing(0)`. While |velocity| > 0.1 a class is removed from the container and re-added
150ms after scrolling stops (disables hover effects during scroll). Every section wrapper also has a
lazy-init ScrollTrigger `start: "clamp(top bottom+=50%)", end: "bottom top-=50%"` with `onEnter/onEnterBack`
that builds the section's heavy animations only when within half a viewport (perf).

| Section | What happens |
|---|---|
| **Header** | Hides on scroll down: `.header.on-hide .header-inner { transform: translateY(-101%) }` (0.4s). `.on-scroll`: logo wordmark slides out `translateX(-100%)` leaving only the icon; on logo hover it slides back. |
| **Hero** | Static after intro. Interactive "CAD viewport" (see §8). Bottom ticker strip: mono items "◎ LESS BUSYWORK ◎ FASTER ITERATIONS ◎ FEWER MISTAKES" with small gear icons, infinite horizontal loop. |
| **Intro** (`.home-intro`) | Left: **ink-mask reveal** — line drawing (base `<img>`) with the rendered image on top inside an SVG `<mask>`; mask path animates from `M0 1 Q500 2 1000 1 L1000 0 L0 0Z` (flat) to `M0 1000 Q500 1250 1000 1000 …` (curved belly 25% deeper in the middle), **scrubbed** between `data-start="35"` / `data-end="55"` (% of viewport). The path is run through `feTurbulence (fractalNoise, baseFrequency .045 .055, 4 octaves) → feDisplacementMap scale 100 → feGaussianBlur 1.8 → feComponentTransfer alpha slope 2.2 intercept -0.6`, giving a ragged "wet ink bleeding down" edge. A big orange circle (sun) sits behind. Right: char colour-scrub paragraph (§6.4), then "LEARN MORE →" underline link, then client logo row (Swiper loop with prev/next control cells). |
| **Problems** (4 cards) | Line rise on the heading; 4 equal cells with isometric line icons (CSS stroke draw `stroke-dasharray: var(--path-length)`, ease `--ease-draw`, 1s, delays ~1.45s; dashed flows loop). Hover (§8). |
| **Map** (`.home-map-wrap`, **6300px tall, pinned**) | 1) Centred H3 statements swap: "RIGHT THERE WITH YOU" → "FOR THE WHOLE DESIGN" (colour scrub grey→ink, fade between). 2) A floor plan assembles: 13 wall `<path>`s start off-screen (`translate(±100vw, …)`, `translate(…, ±100dvh)` per nth-child) and fly into place, scrubbed, light grey → solid ink. 3) Doors, stairs, furniture fade in; 4) dimension lines and mono measurements draw in; 5) plan slides left, a right panel expands (`width: 55.65rem`) with "RUN AN AGENT NATIVELY IN YOUR MODEL" and a 4-row feature list; orange numbered markers pop on the plan (`fadeLoop` 1.5s pulse scale .95↔1, opacity .7↔1). A small dark caption card bottom-left ("INTRODUCTION" + text + "SCROLL TO CONTINUE" + progress bar) updates per step. |
| **Platform** | Two product cards (Chat Widget, Dashboard) with UI mockups; numbers fade-up (1s power3), headings line-rise, images line-reveal; dashed lines draw `width 0 → full` 1.2s `power1.out`. |
| **Why** (sticky zig-zag) | Items alternate columns (`nth-child(2n+1) → grid-column 2/3`), each sticky, divided by a centre vertical line. Each has a dark full-width label bar ("OBSERVE", "ADVISE", "LEARN") and a looping **5s CSS keyframe "demo"** inside the image (box reveal, icon bg swap, dots loading, check pop `scale 0→1.15→1`, border pulse to orange). A horizontal orange progress line with a dot connects to the active item. Images settle with 1.6s expo.out. |
| **Use cases** | Swiss/Bauhaus collage: orange circle + orange vertical bar + B&W architectural photo; accordion of roles (ARCHITECTS, INTERIOR DESIGNERS…), active row number turns orange, "+" icon's vertical stroke `scale(0)` to become "−" (0.4s), `grid-template-rows` 0fr→1fr (0.4s). |
| **CTA** | Blueprint coordinate labels at cell corners (`[0,0]`, `[512,0]`, `[1365,0]`, `[0,385]`), centred "SEE WHAT HERON CAN DO IN YOUR MODEL" + orange CTA; perspective line drawing below with ink-circle reveal (mask variant `circle`, `data-start=85 data-end=75`). Texts fade-up 1s power3; image 1.6s expo.out. |
| **Footer** | Rendered building, 4-col info grid, newsletter input (focus → orange border), giant outlined **wordmark drawn as a construction drawing** (letters as outlines with guide lines/nodes). Hovering a letter fills it with ink (`.footer-logo-path` opacity 0→1, 0.5s `--ease-out-quint`) with a ragged ink edge. Isometric logo outline right. Copyright row, links. |

---

## 8. Hover / click / cursor effects

**Custom cursor (desktop, `(any-hover:hover) and (any-pointer:fine)` only).** Native cursor stays visible.
A fixed full-screen layer `.cursor` (z-index 999, pointer-events none) holds `.cursor-main` (0×0) moved with
`transform: translate(x,y)` toward the pointer with a lerp ≈0.08–0.1 per frame (measured: 234px → 171px in
60ms), and `.cursor-inner`: a **0.6rem solid orange square** (`#dd6013`, `transition: .4s`). Hidden over
`[data-cursor="hidden"]` zones (hero image, rulers, sliders, loader) where a contextual cursor takes over.

**Hero "CAD viewport" interaction** (the signature effect):
- Hover: dashed crosshair guides (full-height vertical + full-width horizontal) through the pointer, a
  mono readout `X:713PX / Y:308PX` next to it, and a dark tooltip box "CLICK AND DRAG YOUR MOUSE TO SEE
  VIOLATIONS" (ink bg, white mono 1rem). Orange **dimension rulers** on the right and bottom edges measure
  pointer→edge (`.home-hero-ruler-item` lines clipped with `clip-path: polygon(... var(--clip-half) ...)`).
- Drag: draws a translucent orange **marquee selection rectangle** (like selecting in Revit/AutoCAD).
- Release: an orange annotation card pops (mono code "IBC 1015.2" + "GUARDRAIL REQUIRED FOR FALL PROTECTION"),
  `.home-hero-img-deco.active` expands its bg box to 100%×100% and fades the content in. Numbered
  orange squares sit on the drawing as hotspots.

**Pixel-dither fill (buttons and nav cells)** — the main hover language:
- `.btn-fill-bg` (ink or brand coloured) is masked with `pixel-mask.svg`: a sprite of **20 frames** (each
  240×60 viewBox, 10-unit "pixels", `shape-rendering: crispEdges`) whose pixel coverage increases frame
  by frame (dither dissolve). `mask-size: 2000% 100%`, and GSAP tweens
  **`maskPosition: "0% 0" → "100% 0"`, 0.58s, `ease: steps(19)`** — a stepped 8-bit dissolve fill.
- Text colour in parallel: `color → #fff` (or `#fa3600`), **0.15s `circ.in`**.
- Label roll: two copies of the label; `.label-top` `translateY(0 → -100%)`, `.label-bot`
  `translateY(100% → 0)`; icon `.icon-top` `translateX(0 → 100%)`, `.icon-bot` `(-100% → 0)` (arrow slides
  out right and a new one slides in from left). Transitions 0.5s `--ease-out-quint`.
- A 1px dotted divider before the icon (`.btn-fill-icon::before`, built from 5 stacked linear-gradients)
  changes colour 0.48s `--ease-snap`.
- Exit: class `is-fill-exiting` swaps the bg to brand/paper and reverses; `is-fill-resetting` kills transitions.
- Nav cell: idle `--ink-3` text on paper; hover → dither-fills **ink (#282828)**, text white, and two
  0.6rem corner glyphs swap (`.header-menu-item-ic.top` slides in from top-right, `.bot` slides out,
  0.5s `--ease-out-quint`). The orange cursor square stays visible on the dark cell. CONTACT US cell
  dither-fills from orange to the same family. Current page: small 0.6rem ink square at right, pointer-events none.
- Dropdown: `grid-template-rows: 0fr → 1fr` + `opacity 0 → 1`, 0.4s ease; bordered list rows,
  hover rows fill ink.

**Other hovers**
- `.btn-bg-hover`: `::after` fill slides `translateY(102% → 0)`, 0.5s `--ease-out-quint`; label copies roll vertically.
- `.btn-control-hover` (slider arrows): fill slides horizontally `translateX(102% → 0)` by `data-direct`.
- `.hover-un` underline links: `.line-anim-inner-hover` `scaleX(0 → 1)`, origin left in / right out, 0.6s ease.
- `.btn-dot`: label rolls up and four corner ticks (`.btn-ic.top.left` etc.) translate into the corners
  (like crop marks closing on the button).
- Problem card (≥992px): icon colour → ink, "+" marker `scale(0 → 1)`, grid-pattern bg `opacity 0 → 1`
  (0.4s), orange dot appears, title `translateX(2rem)`.
- FAQ/accordion rows: number → brand colour, hover rule line opacity 1, "+" vertical stroke `scale(0)` on open.
- Pointer "ink pulse" on ink-mask images: SVG mask circle `r: 0 → radius` 0.55s on enter; a pulse ring to
  `r × 1.05`, opacity 0.2, 0.45s; leave `r → 0` 0.8s. Durations become 0 under reduced motion.

---

## 9. Page transition (Barba 2.10.3)

One transition `default-transition`, `sync: false`. It reuses the **page frame** — no overlay colour:

1. **Leave** (0.8s, `power1.in`): on `<html>` tween `--trans-percent: 0% → 50%`, `--mask-percent: 0% → 50%`,
   `--size--line: 0 → 1`. CSS: `.main { clip-path: inset(var(--mask-percent)) }` so the page shrinks
   into the centre, while the four frame lines ride the same value
   (`.line-horizital.top { top: calc(var(--trans-percent) - var(--size--line)/2) }`, etc.) — the sheet's
   border closes in until only a **crosshair** (two hairlines crossing at centre) remains.
2. Swap containers.
3. **Enter** (0.8s, `power1.out`): `--trans-percent: 50% → 100%`, `--mask-percent: 50% → 0%` — the lines keep
   travelling outward to the opposite edges while the new page's clip opens from the centre.
4. Page intro (header fade 1s power3, frame lines scale-draw 1.2s none, page-specific hero timeline with
   `delay: 0.3`, e.g. About: items `autoAlpha` 0.8s, deco items 0.6s stagger 0.05–0.1, an SVG path
   `stroke: transparent → #282828` 1s). Lenis is re-created for the new container.
Total ≈ 1.6s + intro. Prefetch plugin loads pages on hover.

---

## 10. Micro-interactions and details

- **Ticker** (hero bottom, about logos): CSS `@keyframes marqueeLeft { to { transform: translateX(-100%) } }`,
  **30s linear infinite**, duplicated list; `marqueeRight` mirrors it.
- **Counter**: loader % (0→60→100 eased, see §5). Mono numbers in brackets elsewhere (`[01]`, `[02]`).
- **Live coordinates**: loader ruler and hero readout show pointer X/Y in px, mono 1rem.
- **Stepped animations as "machine" flavour**: `[data-anim="plus"]` rotate 45°↔0° `steps(1)` 0.8s;
  spinner `- \ | /` `steps(4)` 0.6s; pixel dither `steps(19)`.
- **Looping demos** inside cards use CSS keyframes on a shared `--why-cycle: 5s` so they stay in sync.
- **Awwwards "Site of the Day" ribbon**: fixed vertical tab on the right edge, orange "W." square on top.
  (ArchiCRM: don't copy; optionally a vertical mono "v2.0 / status" tab in the same position.)
- **Cookie banner**: grain panel, mono labels, ACCEPT = brand fill button, REJECT = outline (border →
  ink on hover 0.4s).
- **Focus**: inputs → `border-color: var(--brand)`; adjacent submit button border follows
  (`.input:focus + button`). Error state = brand border. No visible custom focus ring on nav — **ArchiCRM
  must add one** (see §11).
- **Mobile (≤767)**: header = logo cell + "MENU" cell + hamburger (2 lines collapse to one "−" with
  `scale(0)` 0.4s); menu drops below as full-width bordered rows revealed by `clip-path: inset()`; active
  row = ink fill. Text `<br>`s in headings removed, cards become Swiper slides, problem/why active slide
  gets the hover state, many vertical lines hidden, dashed variants shown instead. Custom cursor off.

---

## 11. Reduced motion and accessibility notes

- Only partial handling: CSS `@media (prefers-reduced-motion: reduce)` disables the "why" card keyframe
  loops; the pointer-ink component reads `matchMedia` and uses 0 durations. The loader, Lenis, Barba
  transition and scroll scrubs ignore it. **ArchiCRM must do better** (below).
- Cursor and hero interaction are gated to `(any-hover: hover) and (any-pointer: fine)`.
- Heavy section animations are lazily built per section (`clamp(top bottom+=50%)`).
- Concerns to fix in our version: no skip for the 5.5s loader on repeat visits; mono 1rem (10px) labels
  are too small for CRM UI; `--ink-3` (72% #282828 on #f5f5ee ≈ #616161) is fine (~5.9:1), but `#b4b4b0` grey text is
  ~1.9:1 — only use for decorative/pre-scrub states; orange `#fa3600` on paper ≈3.5:1 → use for large
  text/fills only, not small body links.

---

## 12. Key screenshots (described)

1. **Loader at ~1.5s** — white sheet, a building elevation half-drawn in thin grey strokes, an orange
   hairline across the full width at mid-height with a small orange "NN%" counter at its left, bottom-left "DESIGNED BY …" in
   4 bold uppercase lines, bottom-right a mono spec table and a growing boot log.
2. **Loader at ~5.6s (split)** — scan line has split into two orange/grey lines moving apart; between them a
   band of the shaded, hatched building (with trees) is visible, outside it still line-art.
3. **Hero settled** — framed sheet with "+" at corners, hatched concrete house centred, two small orange
   squares as hotspots; bottom-left "AN AI AGENT THAT WORKS INSIDE YOUR DESIGN TOOLS"; header cells top-right.
4. **Hero hover/drag** — dashed crosshair guides, X/Y readout, dark tooltip, orange rulers on right/bottom,
   orange translucent marquee box, then an orange annotation card with a code reference.
5. **Intro** — tall line-drawn tower on the left with ink bleeding down into a rendered image and a big
   orange sun circle; right a paragraph turning from grey to black as you scroll.
6. **Map pinned section** — a floor plan whose thick black walls fly in from the screen edges, then gains
   furniture, dimension strings and orange numbered markers; a right panel slides in with a feature list.
7. **Page transition mid-way** — page clipped to a small centred rectangle, frame lines converging to a
   crosshair on an empty paper sheet.
8. **Footer** — giant outlined "HERON AI" drawn like a construction drawing, one letter filled black under
   the cursor with a ragged ink edge.

---

## 13. Recipe for ArchiCRM (prioritised)

Stack: GSAP 3.13 (core, ScrollTrigger, SplitText are all free since 3.13 — load from
`cdn.jsdelivr.net/npm/gsap@3.13.0/dist/…`), Lenis 1.1.x, optional Barba 2 for the public site only
(the portal/login should use plain navigation + the same leave/enter animation on `pagehide`/load).
Wrap everything in a reduced-motion gate:

```js
const RM = matchMedia('(prefers-reduced-motion: reduce)').matches;
const FINE = matchMedia('(any-hover:hover) and (any-pointer:fine)').matches;
gsap.defaults({ ease: 'power2.out', duration: 0.8 });
if (RM) gsap.globalTimeline.timeScale(100); // or skip timelines and set end states
```

**P0 — the identity (do these first)**

1. **Paper + grain + hairline cells.** Tokens from §2; `.bg-global` on every opaque surface; layout lines
   as absolutely positioned 1px `<i class="ln ln-h|ln-v">` (not borders) so they can animate.
2. **Inset page frame** `.frame{position:fixed;inset:0;padding:.8rem;pointer-events:none}` with 4 lines,
   "+" markers at corners. Scroll content inside it (Lenis wrapper) or just in the body with the frame on top.
3. **Typography system**: BT Grotesk alternative (e.g. "Inter Tight"/"Neue Haas" licence check; free: "Space
   Grotesk" is too quirky — prefer "Inter Tight 600/700" or "Archivo") + Geist Mono (free, Vercel). Uppercase
   solid headlines, lh 1, -0.02em; mono UPPER labels 12–14px.
4. **Line-rise reveal** (every heading):
   ```js
   gsap.utils.toArray('[data-reveal=lines]').forEach(el => {
     const s = SplitText.create(el, { type: 'lines', mask: 'lines' }); // 3.13 has built-in mask
     gsap.from(s.lines, { yPercent: 100, autoAlpha: 0, duration: .8, ease: 'power2.out', stagger: .02,
       scrollTrigger: { trigger: el, start: 'top+=55% bottom', once: true }, onComplete: () => s.revert() });
   });
   ```
5. **Fade-up blocks**: `gsap.from(el,{opacity:0,y:'2.67rem',duration:1,ease:'power3.out',clearProps:'all',scrollTrigger:{trigger:el,start:'top+=40% bottom',once:true}})`.
6. **Header nav as mono cells** with **pixel-dither hover fill**:
   ```css
   .cell-bg{position:absolute;inset:0;background:var(--ink);mask:url(/img/pixel-mask.svg) 0 0/2000% 100% no-repeat}
   ```
   ```js
   const tl = gsap.timeline({ paused:true })
     .to(bg, { maskPosition:'100% 0', duration:.58, ease:'steps(19)' })
     .to(cell, { color:'#fff', duration:.15, ease:'circ.in' }, 0);
   cell.onmouseenter = () => tl.play(); cell.onmouseleave = () => tl.reverse();
   ```
   Build our own 20-frame sprite (20 × 240×60 groups of 10px squares with increasing coverage; generate with
   a small Node script). CSS-only fallback: `transition: background-size` is NOT stepped — use
   `animation: dither .58s steps(19) forwards` on `mask-position`.
7. **Label roll + arrow swap buttons**: two stacked spans; `.is-on .top{transform:translateY(-100%)} .is-on .bot{transform:none}`,
   `transition: transform .5s cubic-bezier(.23,1,.32,1)`; arrow: `translateX(100%)` out, `(-100%→0)` in.
8. **Frame-collapse page transition** (public site + login → portal):
   ```css
   html{--t:0%;--m:0%} .page{clip-path:inset(var(--m))}
   .frame .top{top:var(--t)} .frame .bot{bottom:var(--t)} .frame .l{left:var(--t)} .frame .r{right:var(--t)}
   ```
   ```js
   leave: () => gsap.fromTo('html',{'--t':'0%','--m':'0%'},{'--t':'50%','--m':'50%',duration:.8,ease:'power1.in'}),
   enter: () => gsap.fromTo('html',{'--t':'50%','--m':'50%'},{'--t':'100%','--m':'0%',duration:.8,ease:'power1.out'})
   ```
   For non-Barba pages: run `leave` on link click then `location = href`; run `enter` on `DOMContentLoaded`.

**P1 — the "architect" signature**

9. **Loader: draw-the-elevation + counter + scan-line split** (landing only; skip if `sessionStorage.seen`
   or RM; cap at ~3s for us):
   ```js
   const lines = svg.querySelectorAll('line,path'); lines.forEach(l=>{const L=l.getTotalLength(); l.style.strokeDasharray=L; l.style.strokeDashoffset=L});
   const c={v:0}; const tl=gsap.timeline({onComplete:split})
     .to(lines,{strokeDashoffset:0,duration:1.3,ease:'power1.out',stagger:{amount:1.8}},0)
     .to(c,{keyframes:[{v:60,duration:1.6,ease:'power2.out'},{v:100,duration:1.2,ease:'power3.out'}],
        onUpdate:()=>{pct.textContent=Math.round(c.v)+'%'; scan.style.top=…}},0)
     .to(logRows,{opacity:1,duration:.25,ease:'power3.out',stagger:.18},0);
   function split(){ gsap.to(top,{y:-dTop,backgroundColor:'#b3b3af',duration:.8,ease:'cubic-bezier(1,0,.44,1)',
     onUpdate:()=>render.style.clipPath=`inset(${topY}px 0 ${H-botY}px 0)`}); gsap.to(bot,{y:dBot,…}); }
   ```
   Use an ArchiCRM project elevation (our own line SVG + our own hatched render).
10. **Frame lines "ruled in"** after load: `gsap.from('.ln-h',{scaleX:0,transformOrigin:'0 0',duration:1.2,ease:'none'}); gsap.from('.ln-v',{scaleY:0,…})`.
11. **Sketch → render ink wipe** (project cards / hero on portal entry): SVG `<mask>` path tween
    `d: "M0 1 Q500 2 1000 1 L1000 0 L0 0Z" → "M0 1000 Q500 1250 1000 1000 L1000 0 L0 0Z"` with the
    turbulence/displacement filter in §7 (`baseFrequency .045 .055`, `scale 100`), `scrub:true`,
    `start:'top 65%'`, `end:'top 45%'`. No MorphSVG needed — both paths have identical commands, tween
    `attr:{d}` directly or interpolate numbers in `onUpdate`.
12. **CAD crosshair on hero/login illustration**: on `pointermove` set `--x/--y` on the container; dashed
    guides `left:var(--x)` / `top:var(--y)`; mono readout `X:${x}PX Y:${y}PX`; rulers to right/bottom edges
    via `clip-path: polygon(var(--x) 0, 100% 0, 100% 100%, var(--x) 100%)`. Optional drag-to-select
    rectangle (`rgba(250,54,0,.25)` fill, 1px brand border) that reveals a dummy "issue" card — great
    metaphor for a CRM ("select an area → see tasks/RFIs").
13. **Lagging square cursor**: 6px `--brand-cursor` square, lerp 0.1 per rAF, only on fine pointers, hide
    over `[data-cursor=hidden]`; keep the native cursor.
14. **Scroll-scrubbed ink-colour paragraph** (one statement per page): SplitText chars,
    `fromTo(chars,{color:'#b3b3af'},{color:'#282828',stagger:.03,scrollTrigger:{trigger:p,start:'center bottom+=10%',end:'center top+=40%',scrub:true}})`.
15. **Image settle**: `gsap.from(img,{scale:1.08,autoAlpha:0,duration:1.6,ease:'expo.out',scrollTrigger:{trigger:img,start:'top+=45% bottom',once:true}})`.
16. **Lenis** in the public site only: `new Lenis({ smoothWheel:true, syncTouch:true })`;
    `lenis.on('scroll',ScrollTrigger.update); gsap.ticker.add(t=>lenis.raf(t*1000)); gsap.ticker.lagSmoothing(0)`.
    Do NOT use it in the CRM app shell (breaks inner scroll containers/tables).

**P2 — polish**

17. **Header hide/show** on scroll direction (`translateY(-101%)`, 0.4s) + logo wordmark collapses to icon.
18. **Dropdown** with `grid-template-rows:0fr→1fr` + opacity 0.4s; current item marked with a 6px ink square.
19. **Mono ticker** strip (30s linear marquee) with project stats ("◎ 128 ACTIVE PROJECTS ◎ 3 412 DRAWINGS
    ◎ 0 MISSED DEADLINES") — pause on hover and under RM.
20. **Accordion "+"→"−"** by scaling the vertical stroke to 0 (0.4s), active number in brand.
21. **Card hover**: grid-pattern background fades in (0.4s), "+" marker scales in, title nudges `2rem`.
22. **Stepped "machine" micro-motion**: rotating "+" (`steps(1)` 0.8s), ASCII spinner `- \ | /` for
    loading states in the portal (e.g. while saving) — cheap and on-brand.
23. **Floor-plan assembly** (optional showcase on landing): wall paths start translated off-screen per
    nth-child and scrub to 0 inside a pinned section (`pin:true, end:'+=300%'`), then furniture fades,
    then dimension strings draw (`strokeDashoffset`).
24. **Inputs** (login): bottom/full 1px `--line` border, focus → brand border, error → brand border +
    mono error text; submit button shares the focused border colour.
25. **Cookie/notice panels** as grain panels bottom-right with mono actions (reuse for portal toasts).

**Apply to the three ArchiCRM surfaces**
- *Public landing*: 1–10, 11 on project imagery, 12 on hero, 14, 15, 16, 17, 19, 23.
- *Portal entry page* (client chooses project / signs in): frame + cells (1–3), short 2s loader variant
  (elevation draw + split, once per session), 8 for navigation, 12 on the hero drawing, 6/7 for actions.
- *Login pages*: split layout — left a framed drawing with CAD crosshair (12) and sketch→render ink
  wipe (11) on load; right a cell-based form (24) with pixel-dither submit (6) and label roll (7); success
  → frame-collapse transition (8) into the app. No Lenis, no cursor trailer on mobile, everything off
  under reduced motion (show final states, keep 150ms opacity fades only).
