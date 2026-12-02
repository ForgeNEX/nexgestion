# Theme V2 Core Normalization

## Goal
Give every core workspace view stable Theme V2 context while retaining each module's behavior and markup ownership.

## Tasks
- [x] Publish `data-ds-page` and `data-ds-view-family` from the workspace shell and refresh them after HTMX navigation. → Verify: every route resolves to a core family or `workspace`.
- [x] Extend the shared module hero with module, heading and actions contracts. → Verify: every view that uses the shared hero exposes the same semantic surface.
- [x] Map records, operations, planning and settings to token-driven visual accents. → Verify: theme changes affect family surfaces without class-color rewrites.
- [x] Add explicit contracts to non-hero core views and migrate remaining locally styled dashboards. → Verify: all non-hero core views expose page-level components.
- [x] Validate navigation contract and PHP syntax across view families. → Verify: HTMX reads `pathInfo` or `requestConfig`, and all changed PHP templates lint cleanly.

## Done When
- [x] Every core view can receive Theme V2 layout and surface decisions through stable contracts instead of theme-specific templates.
