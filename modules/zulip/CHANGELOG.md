# Changelog

## UIX — 2026-09-25

- `views/panel.php` adopta CoreForm, CoreChoice, CoreAction y badge semántico;
  fields, checkbox, acciones y estados quedan en las primitivas del core.
- El panel muestra mutaciones solo a `zulip_panel.gestionar`; el perfil de
  lectura conserva el estado. Se mantienen names/values, API key solo en
  SecretVault, actions, rutas y targets HTMX.
- `tools/panel_uix_contract_test.php` cubre render SQLite, permisos, markup,
  payload, secreto y HTMX. Vista/auditor Zulip: 5 campos, 2 acciones y 2
  insignias → 0 desvíos; no se rebaselinea.

## 0.1.0 - 2026-09-03

- Añadida configuración de URL, bot, API key y stream de Zulip.
- Añadida notificación asíncrona de tickets nuevos con HMAC e idempotencia por ticket.
- Añadida prueba de conexión contra `GET /api/v1/users/me`.
