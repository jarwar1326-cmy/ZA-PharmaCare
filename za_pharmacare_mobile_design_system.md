---
name: "ZA-PharmaCare"
description: "Royal purple and crisp clinical white design system for Pakistani pharmacy POS, inventory, and owner analytics across mobile and desktop."
---

## Overview

ZA-PharmaCare is built for busy Pakistani pharmacies where both counter staff (cashiers and pharmacists) and pharmacy owners switch between fast billing, batch/expiry checks, and daily PKR sales tracking across mobile and PC terminals. Inspired by modern Pakistani retail and pharmacy ERP software, it pairs crisp clinical white cards over a soft lavender-tinted canvas (`#FEF7FF`) with deep royal purple primary actions (`#420093`), high-legibility tabular numbers for PKR pricing, and clear semantic badges for low stock and near-expiry medicines.

The visual style is **Corporate / Modern** with **Tonal Layers** and restrained hairline borders: clean, trustworthy, high-contrast, and built for real counter workflows.

## Colors

The palette centers on a deep royal purple (`primary: #420093`, `primary-container: #5B21B6`) paired with soft lilac containers (`#D3BBFE`) and crisp white cards (`surface: #FEF7FF`, `surface-container-lowest: #FFFFFF`) so medicine names, generic formulas, batch numbers, and PKR totals scan effortlessly under bright pharmacy lighting.

- **Primary:** Deep royal purple for primary CTAs (`Complete Sale`, `+ Add Medicine`, active navigation items) and key workspace headers.
- **Secondary:** Muted plum-lavender for filter pills, category tags (`Tablet`, `Syrup`, `Capsule`), and secondary actions.
- **Status roles:** Semantic `success`, `warning`, `error`, and `info` tokens strictly encode operational state (online sync, low stock `<15`, expiry within 30 days, and sales metrics). Never use status hues decoratively.

```yaml
colors:
  success: "#057A55"
  on-success: "#FFFFFF"
  success-container: "#D3FAE3"
  on-success-container: "#003825"
  warning: "#B45309"
  on-warning: "#FFFFFF"
  warning-container: "#FEF3C7"
  on-warning-container: "#78350F"
  info: "#5B21B6"
  on-info: "#FFFFFF"
  info-container: "#EBDDFF"
  on-info-container: "#250059"
  light:
    primary: "#420093"
    on-primary: "#FFFFFF"
    primary-container: "#5B21B6"
    on-primary-container: "#FFFFFF"
    secondary: "#68548F"
    on-secondary: "#FFFFFF"
    secondary-container: "#D3BBFE"
    on-secondary-container: "#230E47"
    tertiary: "#552400"
    on-tertiary: "#FFFFFF"
    tertiary-container: "#783600"
    on-tertiary-container: "#FFFFFF"
    error: "#BA1A1A"
    on-error: "#FFFFFF"
    error-container: "#FFDAD6"
    on-error-container: "#93000A"
    background: "#FEF7FF"
    on-background: "#1D1A23"
    surface: "#FEF7FF"
    surface-dim: "#DFD7E4"
    surface-bright: "#FEF7FF"
    surface-container-lowest: "#FFFFFF"
    surface-container-low: "#F9F1FD"
    surface-container: "#F3EBF8"
    surface-container-high: "#EDE5F2"
    surface-container-highest: "#E7E0EC"
    on-surface: "#1D1A23"
    surface-variant: "#E8DFF2"
    on-surface-variant: "#4A4453"
    outline: "#7B7485"
    outline-variant: "#CCC3D6"
    inverse-surface: "#322F38"
    inverse-on-surface: "#F6EEFB"
    inverse-primary: "#D3BBFF"
  dark:
    primary: "#D3BBFF"
    on-primary: "#3F008D"
    primary-container: "#5B21B6"
    on-primary-container: "#FFFFFF"
    secondary: "#D3BBFE"
    on-secondary: "#38255D"
    secondary-container: "#503C76"
    on-secondary-container: "#EBDDFF"
    tertiary: "#FFB68B"
    on-tertiary: "#522300"
    tertiary-container: "#783600"
    on-tertiary-container: "#FFE7E5"
    error: "#FFB4AB"
    on-error: "#690005"
    error-container: "#93000A"
    on-error-container: "#FFDAD6"
    background: "#15121A"
    on-background: "#E7E0EC"
    surface: "#15121A"
    surface-dim: "#15121A"
    surface-bright: "#3B3741"
    surface-container-lowest: "#100D15"
    surface-container-low: "#1D1A23"
    surface-container: "#211E27"
    surface-container-high: "#2C2831"
    surface-container-highest: "#37333C"
    on-surface: "#E7E0EC"
    surface-variant: "#4A4453"
    on-surface-variant: "#CCC3D6"
    outline: "#FFFFFF"
    outline-variant: "#FFFFFF"
    inverse-surface: "#E7E0EC"
    inverse-on-surface: "#322F38"
    inverse-primary: "#713DCC"
```

## Typography

A three-role Google Font pairing tuned for clinical clarity and fast numeric scanning: **Wix Madefor Display** for screen titles and KPI figures, **Instrument Sans** for medicine names, generic formulas, and controls, and **Red Hat Mono** for batch codes, timestamps, and invoice IDs. Currency figures (`Rs.`) always use `tabular-nums`.

```yaml
typography:
  display-lg:
    fontFamily: "Wix Madefor Display"
    fontSize: 36px
    fontWeight: 700
    lineHeight: 42px
    letterSpacing: -0.5px
  display-lg-mobile:
    fontFamily: "Wix Madefor Display"
    fontSize: 28px
    fontWeight: 700
    lineHeight: 34px
    letterSpacing: -0.25px
  headline-lg:
    fontFamily: "Wix Madefor Display"
    fontSize: 24px
    fontWeight: 700
    lineHeight: 30px
    letterSpacing: -0.25px
  headline-md:
    fontFamily: "Wix Madefor Display"
    fontSize: 20px
    fontWeight: 600
    lineHeight: 26px
    letterSpacing: 0px
  title-md:
    fontFamily: "Wix Madefor Display"
    fontSize: 16px
    fontWeight: 600
    lineHeight: 22px
    letterSpacing: 0px
  body-lg:
    fontFamily: "Instrument Sans"
    fontSize: 15px
    fontWeight: 400
    lineHeight: 22px
    letterSpacing: 0px
  body-md:
    fontFamily: "Instrument Sans"
    fontSize: 14px
    fontWeight: 400
    lineHeight: 20px
    letterSpacing: 0px
  label-lg:
    fontFamily: "Instrument Sans"
    fontSize: 14px
    fontWeight: 600
    lineHeight: 18px
    letterSpacing: 0.1px
  label-sm:
    fontFamily: "Instrument Sans"
    fontSize: 12px
    fontWeight: 600
    lineHeight: 16px
    letterSpacing: 0.2px
  mono-sm:
    fontFamily: "Red Hat Mono"
    fontSize: 12px
    fontWeight: 500
    lineHeight: 16px
    letterSpacing: 0px
```

## Layout & Spacing

Mobile-first **Fluid Grid** at `390px` viewport width with `16px` horizontal page margins, `12px` card gutters, and a `4px` base grid. Primary destination screens share a sticky top app bar (`56px` height) and a fixed bottom navigation bar (`68px` height) with role-appropriate destinations. `More` opens an upward menu containing the remaining pages allowed for that role; it does not navigate directly to Settings. Keep `pb-24` clearance on `<main>` so content never hides behind the bottom dock or sticky checkout bar.

```yaml
spacing:
  gutter-xs: 4px
  gutter-sm: 8px
  gutter-md: 12px
  gutter-lg: 16px
  gutter-xl: 24px
  section: 20px
  page-margin: 16px
```

On desktop, keep the sidebar fixed to the viewport: its navigation list scrolls independently while the pharmacy header and signed-in user/actions remain visible.

## Color Modes

Provide a light/dark mode toggle on the signed-in workspace, public storefront, and sign-in/security screens. Keep the selected mode in browser storage across pages; dark mode uses the documented dark surface, text, and outline roles while preserving high-contrast primary actions and semantic status badges. Print reports on a white page regardless of the active screen mode.

In dark mode, render text white, use dark surfaces for cards and form fields, and distinguish card edges with a fine white outline and a restrained white shadow. Keep primary action backgrounds and status indicators distinct.

## Role-Based Access

The signed-in workspace exposes navigation according to the user's role: Admin has full access; POS Manager sees only Dashboard and POS; Inventory Manager sees only Dashboard and Inventory. Enforce these permissions on each page and its write endpoints, not only by hiding navigation links. Inventory Manager can maintain medicine records and stock; POS Manager can complete sales.

## Elevation & Depth

**Tonal layers with subtle hairline outlines** (`1px` `outline-variant` at low visual weight) separate white `surface-container-lowest` cards from the soft `surface` canvas without heavy drop shadows. Sticky headers and bottom navigation bars use solid `surface-container-lowest` backgrounds with a crisp `1px` top or bottom border—no `backdrop-blur` or glassmorphism.

## Shapes

Friendly, modern pill and rounded-rectangle geometry: `16px` (`lg`) for cards and banners, `12px` (`md`) for buttons and inputs, `9999px` (`full`) for status badges, category filter chips, and online indicators. Inner elements inside padded cards step down one radius size (`12px` inside `16px`).

```yaml
rounded:
  sm: 8px
  DEFAULT: 12px
  md: 12px
  lg: 16px
  xl: 20px
  full: 9999px
```

## Motion & Micro-interaction

Snappy, deterministic feedback suited to rapid counter billing. Button presses and chip toggles respond immediately; bottom sheets and bill drawers slide in smoothly without decorative loops.

```yaml
motion:
  state-change:
    duration: 120ms
    delay: 0ms
    timingFunction: ease-out
  surface-enter:
    duration: 220ms
    delay: 0ms
    timingFunction: cubic-bezier(0.2, 0, 0, 1)
  surface-exit:
    duration: 150ms
    delay: 0ms
    timingFunction: cubic-bezier(0.3, 0, 1, 1)
```

## Voice & Content Strategy

- **Tone:** Direct, operational, and reassuring—written for Pakistani pharmacy owners and counter staff in clear English with familiar local conventions (`Rs.` / `PKR`, `Tablet`, `Syrup`, `Batch`, `Exp`).
- **Capitalisation:** Title Case for screen titles and primary buttons (`Complete Sale & Print`, `Add Medicine`); sentence case for helper text and empty states.
- **Numbers & Dates:** Currency always formatted as `Rs. 1,250` or `Rs. 10.00` with `tabular-nums`; dates as `01 Dec` or `2028-01-01` for expiry dates.

## Components

Component implementations live as individual HTML sticker sheet files in
`components/`. Each file contains the canonical, styled HTML components with
`<!-- COMPONENT: name -->` comment markers. Read each file before use.

- **Button** → `@components/button.html` — `button-primary`, `button-icon`, `button-with-icon`
- **Card** → `@components/card.html` — `card-elevated`, `card-action`, `card-interactive`, `card-interactive-2`
- **Chip** → `@components/chip.html` — `chip-action`, `chip-input`, `chip-with-icon`
- **Searchbar** → `@components/searchbar.html` — `searchbar-standard`, `searchbar-with-suggestions`
