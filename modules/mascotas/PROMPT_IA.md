# PROMPT IA - Generador de modulo para NEXGestion

Usa este prompt con Gemini CLI o ChatGPT para crear un modulo nuevo basado en esta plantilla.

## Prompt base

```text
Actua como arquitecto senior PHP del CRM NEXGestion.

Toma como referencia exacta `modules/clientes-peludos` y genera un nuevo modulo portable en `modules/<slug>`.

Input funcional:
- slug: <slug_en_snake_case>
- nombre: <nombre_comercial>
- descripcion: <descripcion>
- dominio: <que resuelve el modulo>
- vistas: <lista de vistas internas>
- acciones: <lista de acciones + metodos>
- mounts: <sidebar/dashboard/settings/client.panel segun aplique>
- endpoint_publico: <si/no y cuales>
- tablas: <modelo de datos>
- permisos: <matriz view.permiso>

Requisitos obligatorios:
0) Antes de crear archivos, leer `modules/INICIAR_IA.md`. Solo puedes escribir en `modules/<slug>/`: no crees `modules/router.php`, `modules/<slug>/router.php`, proxies, dispatchers, PHP compartido ni endpoints comunes. Si el requisito los necesita, detente y documenta la dependencia de core.
1) Crear estructura completa del modulo (manifest, views, actions, mounts, hooks, public, db).
2) Manifest debe incluir TODOS los bloques soportados por core:
   - depends_on, suggests, conflicts_with
   - provides, consumes
   - views
   - actions
   - public_endpoints
   - mounts
   - hooks
   - integration_points
3) SQL install/uninstall para mysql y sqlite, idempotente.
4) Acciones con validacion de input y retorno consistente (`['ok'=>bool,'error'=>string|null]` o JSON cuando aplique).
5) No tocar archivos core fuera de `modules/<slug>/`.
6) Usar rutas modernas `router.php?view=<view_id>&action=<action_id>`.
7) Incluir README tecnico del modulo generado con:
   - mapa de archivos
   - permisos
   - checklist de pruebas
   - comandos de validacion (`php -l`, `scripts/validate_module_manifests.php`).
8) Incluir al final una tabla "Archivos creados".
9) Encapsulado visual obligatorio:
   - root por vista/mount: `data-module-root="<slug>"`.
   - prohibido CSS global (body/html/*/button/table genérico).
   - IDs/JS prefijados con slug.
   - sin variables globales en `window` (usar scope local/IIFE).
10) No romper HTMX del CRM:
   - acciones internas que refrescan vista deben devolver arrays `['ok'=>..., 'error'=>...]` para el flujo del router.
   - endpoints JSON públicos pueden usar `header('Content-Type: application/json')`.

Salida esperada:
- contenido completo de cada archivo
- sin pseudocodigo
- listo para copiar/pegar
- ASCII
```

## Input minimo recomendado

```text
slug: mi_modulo_demo
nombre: Mi Modulo Demo
descripcion: Gestion de X
DOMINIO: ...
vistas: panel, admin
actions: create, update, delete, ping
endpoint_publico: landing y status
tablas: mi_modulo_items, mi_modulo_logs
permisos: ver, crear, editar, eliminar, gestionar
```

## Post-check manual

1. `php scripts/validate_module_manifests.php`
2. `php -l` en `views/actions/mounts/hooks/public`
3. Instalar + activar en CRM
4. Probar acciones y endpoint publico
5. Verificar permisos por grupo

## Catalogo de puntos de montaje (usar solo estos)

- `sidebar.main`
- `dashboard.widgets`
- `admin.settings.modules`
- `client.profile.panels`
- `prospect.profile.panels`
- `layout.widgets`
- `topbar.icons`
- `calendar.providers`

## Catalogo de hooks base observados

- `dashboard_widgets`
- `user_profile_cards`
- `client_360_tabs`
- `client.form.fields`
- `ai.context.customer`
- `ai.context.prospect`
- `ai.context.ticket`
- `module.lifecycle.collect`
