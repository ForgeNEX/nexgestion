# Roadmap Modulos (Anexo)

Fecha de consolidacion: 2026-04-28
Fuente consolidada: `PROMPTS/roadmap core modules.txt`

## Objetivo
Definir la evolucion del nucleo modular y de la infraestructura base de modulos/extension.

## Bloques de evolucion
1. Notificaciones in-app
- Campana topbar + badge.
- Dropdown con marcado leido individual/masivo.
- Helper `core_notify(...)`.

2. NEXHooks
- UI slots: `dashboard_widgets`, `client_360_tabs`, `user_profile_cards`, `topbar_actions`.
- Logic hooks: `after_client_create`, `on_prospect_converted`, `on_task_completed`, `before_module_uninstall`.

3. Core Triggers
- Motor de reglas (evento + condicion + accion).
- UI de gestion en configuracion.

4. Worker y asincronia
- `bin/worker.php` para `jobs`/`failed_jobs`.
- Estandar operativo supervisor/systemd.

5. Analitica core
- Embudo conversion.
- Carga por usuario.
- Latencia de respuesta en leads.

6. Centro de seguridad
- Sesiones activas + cierre remoto.
- Trazabilidad de actividad.

7. Media universal
- Gestion documental centralizada (`core_media`).
- Integracion transversal en core y modulos.

## Estado a 2026-04-28
- Notificaciones, hooks, triggers, analitica, seguridad y media: implementados en base.
- Pendientes principales:
  - estandarizacion operativa de worker en todos los despliegues,
  - validaciones/observabilidad complementarias.
