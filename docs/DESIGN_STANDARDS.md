# Friction Design System (Matte Tactical Broadcast)

## Philosophy
Crisp, matte, studio-broadcast UI with proportional density across every viewport — from mobile phones (`390×844`) and laptops (`1366×768` / `1440×900`) to `1080p`, `2K` (`2560×1440`), and `4K` (`3840×2160`) TVs. No glossy sheen, no neon bloom, no stock Bootstrap blue panels.

## Self-Hosted Typography (Bundled via `@fontsource` + Vite)
- **Wordmark (`font-title`)**: `Saira Stencil One` (`<x-brand-logo />`)
- **Display Headings (`fx-display`)**: `Barlow Condensed` (600, 700, 800)
- **Body / UI (`font-sans`)**: `Plus Jakarta Sans` (400, 500, 600, 700)
- **Telemetry / Scores / Codes (`fx-tabular`)**: `JetBrains Mono` (500, 700, 800, `tabular-nums`)

## Matte Surface & Color Tokens (`resources/css/app.css`)
- **Canvas**: `#090b10` (`bg-canvas`, with subtle `32px` `.fx-grid-bg`)
- **Primary Card**: `#10131b` (`.fx-card`, `1px solid rgba(255,255,255,0.08)`, `10px` radius)
- **Elevated Subcard**: `#161a25` (`.fx-subcard`, `8px` radius)
- **Accents**:
  - **Signal Cyan** (`#38bdf8`): Primary actions & active turn focus
  - **Safe Emerald** (`#10b981`): Positive points (`+1` to `+10`), start game, connected status (kept off Top-10 card borders so player colors never clash)
  - **Friction Crimson** (`#f03744`): Friction Zone (`#11`–`#15`), penalties, destructive actions
  - **Double Gold** (`#f5b82e`): `2×` multiplier badges, timers, leader highlight

## Viewport Scaling Rules
- **GM / Admin views**: Single compact `56px` (`h-14`) header, `max-w-[1400px]` / `max-w-[1440px]` centered container so controls fit cleanly on `1366×768` laptops and never stretch across `2K`/`4K` desktops.
- **Presentation TV views**: `html.present-scale` applies `font-size: clamp(10px, min(0.8333vw, 1.4815vh), 36px)` so all `rem`-sized layouts scale identically across `768p`, `1080p`, `2K`, and `4K` with zero clipping and zero dead margins.
- **Player views**: Single-column `max-w-lg` mobile-first layout designed to fit above the fold on `390×844` phones.
