# Design System: Scandinavian Design

Verbindliche Gestaltungsgrundlage für das Design **`scandinavian`** von **StillePost**
(seit 26.12.9, Standard für Neuinstallationen). Umgesetzt in
`public/assets/css/design-scandinavian.css`, alle Selektoren gekapselt unter
`[data-design="scandinavian"]`. Die Sidebar-Struktur steht designunabhängig in
`public/assets/css/app.css` und wird über Shell-Tokens (Abschnitt 5) gestaltet.

Charakter: nordisch, ruhig, monochrom. Eine Schrift, eine Tintenfarbe, viel Weißraum.
Hierarchie entsteht über Größe, Gewicht und Deckkraft, nicht über Farbe, Schatten oder
Verzierung. Farbe gibt es **nur** für semantische Zustände (Erfolg, Warnung, Fehler, Fokus).

Die beiden anderen Designs: [`DESIGN_EMBER.md`](DESIGN_EMBER.md) (Ember Studio) und
**Classic** (kühles Slate/Blau, Stand 26.12.7, ohne eigenes Dokument). Gewählt wird das Design
global auf der Systemseite.

---

## 1. Farben

Neutrale Töne sind eine **Alpha-Leiter** auf Schwarz (Light) bzw. Weiß (Dark), ohne warmen
oder kalten Farbstich. Neue Komponenten verwenden ausschließlich diese Tokens.

### Light Mode (`:root`)

| Token              | Wert                | Verwendung |
|--------------------|---------------------|------------|
| `--bg`             | `#FFFFFF`           | Canvas (Seite, Sidebar, Inputs) |
| `--surface`        | `#FFFFFF`           | Cards, Panels |
| `--surface-alt`    | `rgb(0 0 0 / 4%)`   | Alternierende Flächen: Segment-Schienen, Kennzahlen, Code, Dropzone, Release-Notes |
| `--hover`          | `rgb(0 0 0 / 5%)`   | Hover von Navigation, Zeilen, Ghost-Buttons |
| `--active`         | `rgb(0 0 0 / 9%)`   | Aktiver Navigationspunkt, ausgewählte Zustände, Progress-Schiene |
| `--text`           | `#000000`           | Primary Ink: Text, Überschriften, Primär-Button |
| `--text-secondary` | `rgb(0 0 0 / 64%)`  | Hints, Labels zweiter Ordnung, Tabellenköpfe, `.muted`, Placeholder |
| `--text-tertiary`  | `rgb(0 0 0 / 50%)`  | **Nur nicht-textlich**: Durchstreichungen, dekorative Linien |
| `--border`         | `rgb(0 0 0 / 10%)`  | Rahmen, Trennlinien |
| `--border-input`   | `rgb(0 0 0 / 22%)`  | Rahmen von Inputs und Ghost-Buttons |
| `--border-hover`   | `rgb(0 0 0 / 40%)`  | Hover-Rahmen, Unterstreichung von Links |

### Dark Mode (`[data-theme="dark"]` bzw. `prefers-color-scheme: dark`)

| Token              | Wert                     |
|--------------------|--------------------------|
| `--bg`             | `#0A0A0A` (Canvas)       |
| `--surface`        | `#121212`                |
| `--surface-alt`    | `rgb(255 255 255 / 4%)`  |
| `--hover`          | `rgb(255 255 255 / 6%)`  |
| `--active`         | `rgb(255 255 255 / 10%)` |
| `--text`           | `#FFFFFF`                |
| `--text-secondary` | `rgb(255 255 255 / 60%)` |
| `--text-tertiary`  | `rgb(255 255 255 / 44%)` |
| `--border`         | `rgb(255 255 255 / 12%)` |
| `--border-input`   | `rgb(255 255 255 / 22%)` |
| `--border-hover`   | `rgb(255 255 255 / 40%)` |

### Semantische Farben

| Token                         | Light     | Dark      |
|-------------------------------|-----------|-----------|
| `--primary` / `--on-primary`  | `#000000` / `#FFFFFF` | `#FFFFFF` / `#000000` |
| `--primary-hover`             | `#333333` | `#D9D9D9` |
| `--focus` (Fokus-Ring)        | `#1D4ED8` | `#60A5FA` |
| `--success` / `--success-text`| `#16A34A` / `#166534` | `#4ADE80` / `#4ADE80` |
| `--warning` / `--warning-text`| `#D97706` / `#92400E` | `#FBBF24` / `#FBBF24` |
| `--error` / `--error-text`    | `#DC2626` / `#B91C1C` | `#F87171` / `#FCA5A5` |
| `--danger-bg` / `--on-danger` | `#B91C1C` / `#FFFFFF` | `#F87171` / `#0A0A0A` |

Weiche Statusflächen (`--success-soft` usw.) sind `color-mix()` aus Statusfarbe und
`--surface` (Light 10 %, Dark 14 %). Statusfarben (`--success`, `--warning`, `--error`) sind
Flächen- und Iconfarben; Text auf Statusflächen verwendet immer die `*-text`-Tokens.
Burn-Badges nutzen die Warnfarbe, es gibt keinen dekorativen Akzent.

### Geprüfte Kontraste (WCAG 2.x, Text ≥ 4,5:1)

| Paar | Light | Dark |
|------|------:|-----:|
| Ink auf Canvas/Surface | 21,0 | 18,7 |
| Secondary auf Canvas/Surface | 6,7 | 7,2 |
| Secondary auf `--surface-alt` | 6,5 | – |
| Schrift auf Primär-Button | 21,0 | 21,0 |
| Success-Text auf Success-Soft | 6,4 | 8,2 |
| Warning-Text auf Warning-Soft | 6,4 | 8,5 |
| Error-Text auf Error-Soft | 5,5 | 8,2 |
| Fokus-Ring auf Canvas (Nicht-Text, ≥ 3:1) | 6,7 | 7,8 |
| Schrift auf Danger-Button | 6,5 | 7,2 |
| Tertiary auf Canvas/Surface | **4,0** | **4,4** |

Tertiary liegt unter 4,5:1 und ist deshalb **nicht für Text** freigegeben (auch nicht für
Placeholder). Für leise Texte immer `--text-secondary` verwenden.

---

## 2. Typografie

- **Ausschließlich Inter Variable**, lokal ausgeliefert: `public/assets/fonts/inter-variable-latin.woff2`
  und `…-latin-ext.woff2` (Umlaute, ß, ẞ), `font-display: swap`, Lizenz `OFL-inter.txt`.
  Keine externen Requests, die CSP `font-src 'self'` reicht. Der Latin-Schnitt wird
  vorgeladen. Keine Serifen- und keine Monospace-Schrift.
- Gewichte nur **400, 500, 600** (`@font-face` mit `font-weight: 400 600`,
  `font-synthesis-weight: none`).

| Stufe | Größe | Gewicht | Tracking |
|-------|-------|---------|----------|
| `h1` (Display) | 32px (mobil 28px) | 600 | −0.02em |
| `h2` | 22px (mobil 20px) | 600 | −0.02em |
| `h3` | 18px | 500 | −0.02em |
| Body | 16px, Zeilenhöhe 1.5 | 400 | 0 |
| Labels, Buttons, Navigation, Tabs | 15px | 500 | 0 |
| Kleintext (Hints, Badges, Tabellenköpfe) | 12–14px | 400–500 | 0 |
| Kennzahlen (`.stat-tile__value`) | 28px, Tabellenziffern | 600 | −0.02em |

- **Sentence Case** überall. `text-transform: uppercase` ist verboten, auch für
  Tabellenköpfe und Abschnittstitel (`.h-small`).
- Code, Hashes, Links und CLI-Befehle in Inter mit `font-feature-settings: "tnum", "zero"`
  (Tabellenziffern, durchgestrichene Null).

---

## 3. Raster, Layout, Radien

- **8-px-Spacing-Basis** (Vielfache von `.5rem`); `.25rem` nur als Halbschritt innerhalb von
  Komponenten (Badge-Innenabstand, Icon-Abstände).
- Container max. 1200px, 24px seitliches Padding. Seiten-Padding oben 40px (mobil 24px).
- Radien: Cards 8px, Buttons/Inputs/Navigation 6px, Badges und Segment-Buttons 4px,
  Fortschritt 2px. Keine Pillen.
- **Desktop (≥ 960px):** feste Sidebar links, 250px, Canvas-Hintergrund mit 1px-Rahmen.
  **Mobile (< 960px):** obere Leiste (56px) mit Menü-Button, Sidebar als Drawer.

---

## 4. Komponenten

- **Cards:** `--surface`, 1px `--border`, 24px Padding (mobil 16px), **kein Schatten**, auch
  nicht beim Hover.
- **Primär-Button:** Tinte (`--primary`) mit `--on-primary`, Hover `--primary-hover`, 40px hoch.
  Pro Card höchstens ein Primär-Button.
- **Ghost-Button:** transparent, 1px `--border-input`, Hover `--hover` + `--border-hover`.
- **Inputs:** Canvas-Hintergrund, 1px `--border-input`, Hover `--border-hover`, Fokus Rahmen
  und 1px-Ring in `--focus`.
- **Fokus allgemein:** `outline: 2px solid var(--focus)` mit 2px Abstand.
- **Segment-Umschalter (Theme, Sprache, Tabs, Anrede):** Schiene `--surface-alt` mit Rahmen,
  aktives Segment Canvas mit 1px-Rahmen.
- **Badges:** rechteckig (4px), monochrom (`--surface-alt`/`--active`); Farbe nur für Status.
- **Fortschritt / Speicheranzeige:** 4px bzw. 8px, Schiene `--active`, Wert in Tinte
  (Speicher bei Warnung/Fehler in Statusfarbe).
- **Tabellen:** Kopf 13px/500 in `--text-secondary`, Zeilen-Hover `--hover`.
- **Links:** Tinte mit dezenter Unterstreichung (`--border-hover`), Hover volle Deckkraft.
- **Icons:** Linien-SVG mit 1.75px Strich, `currentColor`. **Keine Emojis als Icons.**

---

## 5. Sidebar & Shell-Tokens

Die Sidebar-Struktur (`app.css`) ist für alle Designs gleich; jedes Design setzt die
Shell-Tokens. Für Scandinavian:

| Token | Wert |
|-------|------|
| `--shell-bg` | `--bg` |
| `--nav-radius` | 6px |
| `--nav-text` / `--nav-hover-text` | `--text-secondary` / `--text` |
| `--nav-hover-bg` | `--hover` |
| `--nav-active-bg` / `--nav-active-text` | `--active` / `--text`, Gewicht 500 |
| `--shell-drawer-shadow` | `none` (Drawer grenzt sich über Rahmen und Backdrop ab) |

Aufbau: oben Marke, Mitte vertikale Navigation (Dashboard, für Admins System), unten
Theme-Umschalter, Sprache (DE/EN), Benutzer + „Abmelden“ und Versionsnummer.

---

## 6. Bewegung

- Übergänge `160ms ease-out`, Drawer `250ms ease-out`, Fortschritt `240ms ease-out`;
  nichts über 300ms.
- `prefers-reduced-motion: reduce` schaltet Übergänge ab und verlangsamt den Spinner.

---

## 7. Do's & Don'ts

**Do**
- Hierarchie über Größe, Gewicht (400/500/600) und Deckkraft der Tinte.
- Weißraum statt Linien, Linien statt Flächen, Flächen nur über die Alpha-Leiter.
- Statusfarben sparsam und immer mit `*-text`-Token für Schrift.

**Don't**
- Keine Schatten, Verläufe, Glows oder farbigen Akzente außerhalb der Statusfarben.
- Kein `text-transform: uppercase`, kein Sperrsatz für Labels.
- Keine Serifen- oder Monospace-Schrift, keine Emojis als Icons.
- `--text-tertiary` nie für Text.
- Keine fest codierten Farben in Komponenten.
