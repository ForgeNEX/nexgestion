---
version: alpha
name: NexGestion Mobile Operations
description: Touch-first operational companion for CRM work, finance and field activity.
colors:
  ink: "#07152D"
  brand-navy: "#04132D"
  primary: "#1E5A85"
  accent: "#5A9FCB"
  success: "#3C976C"
  warning: "#C88D24"
  danger: "#B43831"
  background-light: "#F5F6F0"
  surface-light: "#FFFFFF"
  surface-raised-light: "#FBFCF8"
  background-dark: "#0B1220"
  surface-dark: "#111B2E"
  surface-raised-dark: "#19243A"
  outline-light: "#E1E7E3"
  outline-dark: "#2B3A54"
typography:
  display: {fontFamily: Roboto, fontSize: 30px, fontWeight: 700, lineHeight: 1.15, letterSpacing: -0.02em}
  headline: {fontFamily: Roboto, fontSize: 24px, fontWeight: 700, lineHeight: 1.25, letterSpacing: -0.01em}
  title: {fontFamily: Roboto, fontSize: 17px, fontWeight: 700, lineHeight: 1.35}
  body-lg: {fontFamily: Roboto, fontSize: 16px, fontWeight: 400, lineHeight: 1.5}
  body-md: {fontFamily: Roboto, fontSize: 14px, fontWeight: 400, lineHeight: 1.45}
  body-sm: {fontFamily: Roboto, fontSize: 12px, fontWeight: 400, lineHeight: 1.35}
  label: {fontFamily: Roboto, fontSize: 12px, fontWeight: 700, lineHeight: 1.3, letterSpacing: 0.04em}
rounded:
  sm: 12px
  md: 16px
  lg: 22px
  xl: 28px
  full: 999px
spacing:
  xs: 4px
  sm: 8px
  md: 12px
  lg: 16px
  xl: 24px
  xxl: 32px
components:
  top-app-bar:
    height: 64px
    padding: 16px
    rounded: "{rounded.md}"
  operation-card:
    backgroundColor: "{colors.surface-light}"
    rounded: "{rounded.lg}"
    padding: 16px
  primary-action:
    backgroundColor: "{colors.primary}"
    rounded: "{rounded.full}"
    height: 52px
  bottom-navigation:
    height: 80px
    rounded: "{rounded.lg}"
---

# NexGestion Mobile Operations

## Overview

The app is an operational companion to NexGestion, not a reduced desktop CRM. It must help a user decide what to do next, complete an action with one hand and understand the current state without opening several screens.

The visual direction combines the practical information hierarchy of a workforce app with the KPI and trend language of a finance dashboard. It is calm, dense enough for work, and deliberately free of decorative dashboard noise.

## Colors

- Use `brand-navy` for identity, high-emphasis surfaces and the occasional hero.
- Use a quiet warm background with white surfaces in light mode. KPI and quick-action cards may receive a very subtle tint derived from their semantic accent.
- Use `primary` and `accent` for navigation, links and neutral operational metrics.
- Reserve `success`, `warning` and `danger` for actual states, never decoration.
- Light mode is the clearest default for dense data. Dark mode remains a first-class theme using the dark surface tokens.

## Typography

Use the Material/Roboto system scale so Android text settings remain useful. KPI values may be bold and prominent, but labels stay short and readable. Do not use all-caps for sentences; reserve the label style for small section eyebrows and statuses.

## Layout

Use an 8dp rhythm with 16dp compact-phone margins. The compact layout is one column with occasional two-card KPI rows. Medium and expanded widths may use two or three columns through `LayoutBuilder`, never fixed phone dimensions.

Every screen has a clear primary action. Interactive targets are at least 48dp, and scrollable content includes enough bottom space to clear the navigation bar and system insets.

## Elevation & Depth

Prefer tonal surfaces and a quiet outline over heavy shadows. Elevation is reserved for sheets, menus, the floating primary action and the bottom navigation. The application canvas may use one restrained ambient navy/teal gradient to separate surfaces; charts and cards do not use decorative gradients.

## Shapes

Cards use generous but consistent rounding. Use the full pill only for statuses, filters and primary actions. Avoid mixing sharp rectangles with highly rounded cards in the same screen.

## Components

- **KPI cards:** show one number, one useful qualifier and a clear route to the underlying list. Cards may vary through restrained semantic tints; avoid a rainbow dashboard.
- **Quick actions:** use the same semantic tint language as KPI cards, with a full-row touch target and a clear forward affordance.
- **Depth:** use a low-elevation tonal shadow on featured cards and records; avoid black heavy shadows and neon glow.
- **Motion:** use short fade-and-rise entrance motion for dashboard and record cards. Respect the system reduced-motion setting.
- **Trend charts:** show a meaningful period and legend; provide a text summary for TalkBack and low-data states.
- **Progress:** use linear progress for completion and ring progress only for a single bounded ratio.
- **Priority queue:** show the next actions with semantic status color and a full-row touch target.
- **Bottom navigation:** expose only destinations used frequently by the current role; everything else belongs in the drawer or contextual actions.
- **Back navigation:** a system Back action returns from a secondary destination to Inicio before it offers to close the app. Detail and form flows must expose a visible leading back action or a dismissible sheet.
- **Loading/error/offline:** preserve the layout and provide a retry path instead of replacing the screen with an unexplained spinner.
- **Presentación de datos:** las claves y estados del API se mantienen internas; la UI usa `core/presentation/ui_text.dart` para mostrar etiquetas españolas, fechas legibles y ocultar identificadores operativos.

## Do's and Don'ts

- Do make every KPI actionable.
- Do create hierarchy with surface tone, spacing and typography before adding more color.
- Do use charts to explain change, not to fill empty space.
- Do keep financial, work and fiscal status colors consistent across modules.
- Do respect `SafeArea`, text scaling, TalkBack and reduced motion.
- Don't copy the web CRM header into a phone.
- Don't make every card the same dark navy block or give every card a strong colored border.
- Don't use purple/pink or per-card decorative gradients, arbitrary colors or tiny icon-only targets.
- Don't create a trend line from cumulative totals when the API has no period data.
