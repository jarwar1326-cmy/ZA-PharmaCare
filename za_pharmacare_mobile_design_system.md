---
name: "ZA-PharmaCare"
description: "Fresh teal-green and cool clinical design system for Pakistani pharmacy POS, inventory, and owner analytics across mobile and desktop."
---

## Overview

ZA-PharmaCare is built for busy Pakistani pharmacies where both counter staff (cashiers and pharmacists) and pharmacy owners switch between fast billing, batch/expiry checks, and daily PKR sales tracking across mobile and PC terminals. Inspired by modern Pakistani retail and pharmacy ERP software, it pairs crisp white cards over a cool mint canvas (`#F2F9F7`) with teal-green primary actions (`#0E7E75`), high-legibility tabular numbers for PKR pricing, and clear semantic badges for low stock and near-expiry medicines.

The visual style is **Corporate / Modern** with **Tonal Layers**, cool mint surfaces, restrained hairline borders, and teal-green accents: clean, trustworthy, high-contrast, and built for real counter workflows.

## Colors

The palette centers on teal-green sampled from the requested reference image (`primary: #0E7E75`, `primary-strong: #09675F`) paired with cool mint containers (`#E3F3F0`) and crisp white cards so medicine names, generic formulas, batch numbers, and PKR totals scan effortlessly under bright pharmacy lighting.

- **Primary:** Teal-green for primary CTAs (`Complete Sale`, `+ Add Medicine`, active navigation items) and key workspace accents.
- **Secondary:** Deep teal for filter pills, category tags (`Tablet`, `Syrup`, `Capsule`), and secondary actions.
- **Status roles:** Semantic `success`, `warning`, `error`, and `info` tokens strictly encode operational state (online sync, low stock `<15`, expiry within 30 days, and sales metrics). Never use status hues decoratively.
- **Contrast:** Body text and controls must meet at least 4.5:1 contrast against their surfaces; large text and meaningful icons must meet at least 3:1. Use the muted `#526E69` on light surfaces and deep semantic colors for warning/error labels rather than pale text on white or pastel backgrounds.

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
  info: "#09675F"
  on-info: "#FFFFFF"
  info-container: "#D3EBE6"
  on-info-container: "#123D38"
  light:
    primary: "#0E7E75"
    on-primary: "#FFFFFF"
    primary-container: "#09675F"
    on-primary-container: "#FFFFFF"
    secondary: "#075E57"
    on-secondary: "#FFFFFF"
    secondary-container: "#D3EBE6"
    on-secondary-container: "#123D38"
    tertiary: "#064D47"
    on-tertiary: "#FFFFFF"
    tertiary-container: "#0B625A"
    on-tertiary-container: "#FFFFFF"
    error: "#BA1A1A"
    on-error: "#FFFFFF"
    error-container: "#FFDAD6"
    on-error-container: "#93000A"
    background: "#F2F9F7"
    on-background: "#173A36"
    surface: "#F2F9F7"
    surface-dim: "#DDEDE9"
    surface-bright: "#FFFCF8"
    surface-container-lowest: "#FFFFFF"
    surface-container-low: "#F7FBFA"
    surface-container: "#E9F4F1"
    surface-container-high: "#DDEDE9"
    surface-container-highest: "#CFE5E0"
    on-surface: "#173A36"
    surface-variant: "#E3F3F0"
    on-surface-variant: "#526E69"
    outline: "#6A8A84"
    outline-variant: "#C9DFDA"
    inverse-surface: "#18302C"
    inverse-on-surface: "#E9F5F2"
    inverse-primary: "#80DFD2"
  dark:
    primary: "#55C5B7"
    on-primary: "#003B35"
    primary-container: "#09675F"
    on-primary-container: "#FFFFFF"
    secondary: "#A6EADF"
    on-secondary: "#073B35"
    secondary-container: "#17534B"
    on-secondary-container: "#C4F5ED"
    tertiary: "#9DDBC9"
    on-tertiary: "#073D34"
    tertiary-container: "#15584D"
    on-tertiary-container: "#C1F2E5"
    error: "#FFB4AB"
    on-error: "#690005"
    error-container: "#93000A"
    on-error-container: "#FFDAD6"
    background: "#101B19"
    on-background: "#E9F5F2"
    surface: "#101B19"
    surface-dim: "#101B19"
    surface-bright: "#263B36"
    surface-container-lowest: "#0B1513"
    surface-container-low: "#131E1C"
    surface-container: "#182522"
    surface-container-high: "#20312D"
    surface-container-highest: "#293B36"
    on-surface: "#E9F5F2"
    surface-variant: "#304740"
    on-surface-variant: "#B1C9C3"
    outline: "#8EB8AE"
    outline-variant: "#416D65"
    inverse-surface: "#DDEDE9"
    inverse-on-surface: "#18302C"
    inverse-primary: "#09675F"
```

## Typography

A three-role Google Font pairing tuned for clinical clarity and fast numeric scanning: **Wix Madefor Display** for screen titles and KPI figures, **Instrument Sans** for medicine names, generic formulas, and controls, and **Red Hat Mono** for batch codes, timestamps, and invoice IDs. Currency figures (`Rs.`) always use `tabular-nums`.

The public sign-in page stays offline-first and uses locally available Aptos / Segoe UI system fonts instead of requesting remote font files.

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

Desktop sidebar navigation uses a clear system-native `Segoe UI Variable`/`Segoe UI` sans-serif stack at 15px semibold, with 42px minimum-height primary links and 38px nested links. The collapsed icon rail keeps its compact icon-only layout.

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

On desktop, keep the sidebar fixed to the viewport: its navigation list scrolls independently while the pharmacy header and signed-in user/actions remain visible. At mobile widths, hide the desktop sidebar and its toggle; use the fixed bottom navigation for page access. Keep the top app bar compact: show the truncated page title, a tap-to-expand quick search, theme control, and account control; hide secondary status details on narrow phones. Reserve at least `96px` plus the device safe-area inset below page content so it can scroll clear of the fixed bottom navigation.

## Color Modes

Provide a light/dark mode toggle on the signed-in workspace and sign-in/security screens. Keep the selected mode in browser storage across pages; dark mode uses the documented green-charcoal surfaces, teal accents, text, and outline roles while preserving semantic status badges. Print reports on a white page regardless of the active screen mode.

In dark mode, render text soft white, use deep green-charcoal surfaces for cards and form fields, and distinguish card edges with a subtle green outline and shadow. Keep teal-green primary actions and semantic status indicators distinct. Maintain the same contrast targets in both modes, including status labels, dashboard metrics, dialogs, and public security screens. The selected mobile navigation item, including the More button when viewing a page in its menu, must use a dark surface with readable teal text rather than a light-mode selected background.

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
    duration: 280ms
    delay: 0ms
    timingFunction: cubic-bezier(0.22, 1, 0.36, 1)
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

The Admin Settings workspace uses four role-aware sections: Security, Users,
Updates, and General. Security remains available to signed-in roles; user and
business administration remain Admin-only. Updates checks for published stable
GitHub Releases and allows Admins to install a checksum-verified application
package while preserving local pharmacy data and uploads. Checking and
installing require internet; normal pharmacy use remains offline-ready.
The Security and Users sections use accessible, smoothly animated dialogs for
password changes and account creation; keep these forms compact, keyboard
accessible, and usable on narrow screens.

- **Button** → `@components/button.html` — `button-primary`, `button-icon`, `button-with-icon`
- **Card** → `@components/card.html` — `card-elevated`, `card-action`, `card-interactive`, `card-interactive-2`
- **Chip** → `@components/chip.html` — `chip-action`, `chip-input`, `chip-with-icon`
- **Searchbar** → `@components/searchbar.html` — `searchbar-standard`, `searchbar-with-suggestions`
