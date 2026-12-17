# Design System: Ember Studio

Gestaltungsgrundlage für das Design **`ember`** von **StillePost** (seit 26.12.8; bis
26.12.8 als `DESIGN.md`). Seit 26.12.9 eines von drei wählbaren Designs (siehe Systemseite und
[`DESIGN_SCANDINAVIAN.md`](DESIGN_SCANDINAVIAN.md)). Umgesetzt in
`public/assets/css/design-ember.css`, alle Selektoren gekapselt unter `[data-design="ember"]`;
die Sidebar-Struktur steht designunabhängig in `public/assets/css/app.css`. Neue Komponenten
verwenden ausschließlich die hier beschriebenen Tokens, keine fest codierten Farben.

Charakter: warm, ruhig, handwerklich. Steinige Neutraltöne mit Terracotta als einzigem
kräftigem Akzent. Der Dark Mode ist eine **eigene warme Stone-Palette** und keine Invertierung.

---

## 1. Farben

### Light Mode (`:root`)

| Token               | Wert      | Verwendung |
|---------------------|-----------|------------|
| `--bg`              | `#FAFAF9` | Seitenhintergrund (warm white) |
| `--surface`         | `#F5F5F4` | Cards, Panels, Modals, Inputs |
| `--surface-raised`  | `#E7E5E4` | Hover, ausgewählte Zeilen, aktive Tabs, Segment-Schienen |
| `--text`            | `#1C1917` | Fließtext, Überschriften |
| `--text-secondary`  | `#57534E` | Hints, Labels zweiter Ordnung, Tabellenköpfe, `.muted` |
| `--text-muted`      | `#78716C` | Nur dekorativ/Meta auf `--bg` (Footer, Placeholder, Tagline) |
| `--border`          | `#D6D3D1` | Rahmen, Trennlinien, Input-Rahmen |
| `--primary`         | `#C2410C` | Terracotta: Primär-CTA, aktive States, Fokus, Progress |
| `--primary-hover`   | `#9A3412` | Burnt sienna, Hover des Primär-CTA |
| `--on-primary`      | `#FFFFFF` | Schrift auf `--primary` |
| `--accent`          | `#F59E0B` | Amber, sparsam: Highlights, Burn-Badge |
| `--success`         | `#16A34A` | Statusfarbe (Flächen, Icons) |
| `--warning`         | `#D97706` | Statusfarbe (Flächen, Icons) |
| `--error`           | `#DC2626` | Statusfarbe (Flächen, Icons, Danger-Buttons) |

### Dark Mode (`[data-theme="dark"]` bzw. `prefers-color-scheme: dark`)

| Token               | Wert      |
|---------------------|-----------|
| `--bg`              | `#141210` |
| `--surface`         | `#262320` |
| `--surface-raised`  | `#322E2A` |
| `--text`            | `#FAFAF9` |
| `--text-secondary`  | `#D6D3D1` |
| `--text-muted`      | `#A8A29E` |
| `--border`          | `#3F3A36` |
| `--primary`         | `#EA580C` |
| `--primary-hover`   | `#F97316` |
| `--on-primary`      | `#1C1917` |
| `--accent`          | `#FBBF24` |
| `--success` / `--warning` / `--error` | `#4ADE80` / `#FBBF24` / `#F87171` |

### Abgeleitete Text-Tokens (Kontrast)

Statusfarben und Terracotta erreichen als **Schrift** nicht überall WCAG AA (4,5:1). Für Text
gibt es deshalb eigene Tokens:

| Token               | Light     | Dark      | Verwendung |
|---------------------|-----------|-----------|------------|
| `--primary-text`    | `#C2410C` | `#FB923C` | Links, aktive Segmente |
| `--primary-on-soft` | `#9A3412` | `#FB923C` | Terracotta-Text auf `--primary-soft` (aktive Nav, Datei-Chip) |
| `--success-text`    | `#166534` | `#4ADE80` | |
| `--warning-text`    | `#92400E` | `#FBBF24` | |
| `--error-text`      | `#B91C1C` | `#FCA5A5` | |
| `--accent-text`     | `#92400E` | `#FBBF24` | Burn-Badge |

Weiche Hintergründe (`--*-soft`) entstehen per `color-mix()` aus der jeweiligen Statusfarbe.

### Geprüfte Kontraste (WCAG 2.x)

| Kombination | Light | Dark |
|---|---|---|
| `--text` auf `--bg` | 16,7:1 | 17,9:1 |
| `--text-secondary` auf `--surface` | 7,0:1 | 10,5:1 |
| `--text-muted` auf `--bg` | 4,6:1 | 7,4:1 |
| `--text-muted` auf `--surface` | 4,4:1 ⚠︎ | 6,2:1 |
| `--on-primary` auf `--primary` | 5,2:1 | 4,9:1 |
| `--primary-text` auf `--surface` | 4,8:1 | 6,9:1 |
| `--success-text` / `--warning-text` / `--error-text` auf `--surface` | 6,5 / 6,5 / 5,9 | 9,0 / 9,4 / 8,2 |
| Status-Text auf eigener Soft-Fläche (Badges, Alerts) | ≥ 4,9:1 | ≥ 5,7:1 |
| `--primary-on-soft` auf `--primary-soft` | 5,6:1 | 5,7:1 |

⚠︎ Deshalb gilt: Funktionaler Text innerhalb von Cards nutzt `--text-secondary`, nicht `--text-muted`.

Im Dark Mode hat der Primär-Button **dunkle Schrift**. Weiß auf `#EA580C` käme nur auf 3,6:1.

---

## 2. Typografie

Alle Schriften liegen lokal unter `public/assets/fonts/` (WOFF2, Subsets *latin* und
*latin-ext*, `font-display: swap`). Es gibt keine externen Font-Requests, die CSP enthält
`font-src 'self'`. Lizenz: SIL OFL 1.1 (`OFL-*.txt` im selben Ordner).

| Rolle | Familie | Gewichte | Fallback |
|---|---|---|---|
| Display: `h1`, `h2`, Card-Titel, Brand | Playfair Display | 700 | Georgia, serif |
| Body: Text, Labels, Buttons, Tabellen | Source Sans 3 | 400, 600 | system-ui, sans-serif |
| Mono: CLI-Befehle, Hashes, Repo-Namen, Links, Code | Fira Code | 400 | ui-monospace, monospace |

- Überschriften: `letter-spacing: -0.02em`, `line-height: 1.2`.
- Pro Screen höchstens zwei Body-Gewichte: **400** und **600**. `strong`/`b` werden auf 600
  gesetzt, damit der Browser kein 700 synthetisiert.
- `h3`/`h4` sind Source Sans 3 Semibold, die Serife bleibt `h1`/`h2` vorbehalten.
- Zahlen in Statistiken und Tabellen: `font-variant-numeric: tabular-nums`.

---

## 3. Raster, Layout, Radien

- **Spacing:** 4-px-Raster. Alle Abstände sind Vielfache von `0.25rem`.
- **Container:** `max-width: 1200px`, `24px` horizontales Padding.
- **Radien:**
  - Cards: `12px`
  - Buttons, Inputs, Dropzone, Alerts: `8px`
  - Chips, Segment-Umschalter, Progress-Bars: `9999px`
  - Kleine Inline-Badges: `4px`
- **Elevation:** Cards sind flach (`1px solid var(--border)` auf `--surface`). Beim Hover
  erscheint ein sanfter Schatten `0 4px 16px rgba(28,25,23,0.06)`. Weitere Schatten gibt es
  nicht.

---

## 4. Komponenten

### Buttons
- `8px` Radius, `150ms` Transition (Hintergrund, Rahmen, Farbe, Schatten).
- **Primär** (`.btn--primary`): Terracotta mit `--on-primary`. Hover: `--primary-hover` plus
  Glow `0 4px 12px rgba(194,65,12,0.25)`.
- **Sekundär** (`.btn--ghost`, Alias `.btn--secondary`): transparent, `1px` Stone-Border,
  Hover `--surface-raised`.
- **Danger** (`.btn--danger-outline`): Rahmen und Schrift in `--error-text`.
- **Regel:** Maximal **ein** Primär-CTA pro Sektion bzw. Card. Alles andere ist sekundär.

### Inputs
- Hintergrund `--surface`, `1px` `--border`, `8px` Radius.
- Fokus: Rahmen `--primary` plus Ring `0 0 0 3px rgba(194,65,12,0.12)`. Im Dark Mode ist
  der Ring etwas stärker (`0.28`), damit er auf dunklem Stone sichtbar bleibt.
- Placeholder in `--text-muted`.

### Fokus allgemein
`:focus-visible` erhält einen `2px`-Outline in `--primary` mit `2px` Offset. Tastaturfokus
bleibt damit auch dort sichtbar, wo der Ring sehr dezent ist.

### Tabs & Segment-Umschalter
Gilt für Text/Datei, Anrede, Sprache und Theme: Schiene in `--surface-raised`, aktives
Segment mit `--bg`-Fläche, Schrift in `--primary-text` und Semibold.

### Chips & Badges
- Typ-Chips (`.type-pill`): Pill-Form, `9999px`.
- Status-Badges (`.badge`): `4px` Radius, weicher Hintergrund mit Text-Token der Statusfarbe.
- Amber (`--accent`) nur für Burn-after-reading.

### Progress
`4px` hoch, Schiene in `--surface-raised`, Füllung in `--primary`, `300ms ease` Transition.

### Tabellen
Kopfzeile in Source Sans 3 Semibold, Versalien, `--text-secondary`. Zeilen-Hover in
`--surface-raised`. Ab `760px` abwärts werden die Zeilen als gestapelte Blöcke dargestellt.

---

## 5. Do's & Don'ts

**Do**
- Terracotta nur für Interaktion: Primär-CTA, aktiver Zustand, Fokus, Fortschritt, Links.
- Warme Neutraltöne für Flächen. Hierarchie entsteht über `--surface` und `--surface-raised`,
  nicht über Schatten.
- Großzügiger Weißraum im 4-px-Raster.
- Serife nur für Überschriften. Alles Funktionale ist Sans.

**Don't**
- Kein reines Schwarz/Weiß und keine kalten Grautöne (Slate, Blau-Grau).
- Keine zwei Primär-Buttons nebeneinander.
- Terracotta nicht als Flächenfarbe für große Bereiche oder für Fehlermeldungen. Fehler
  haben `--error`.
- Keine externen Fonts, CDNs oder Icon-Fonts.
- Keine weiteren Schriftgewichte als 400, 600 (Body) und 700 (Display).
