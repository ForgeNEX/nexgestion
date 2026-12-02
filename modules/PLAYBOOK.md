# Playbook 15 Min: Crear Un Módulo Portable

Objetivo: construir un módulo instalable/desinstalable que pueda montarse en UI sin tocar core.

Antes de usar este playbook, leer:
- `modules/CORE_CAPABILITIES.md`
- `modules/HOOKS_AND_MOUNTS_CATALOG.md`
- `modules/AI_AGENTIC_RUNTIME.md`
- `modules/MAIL_AND_COMMUNICATIONS_CONTRACT.md`

## 1) Estructura mínima

```text
modules/<slug>/
├── manifest.json
├── views/
│   └── panel.php
├── actions/
│   └── create.php
├── mounts/
│   ├── sidebar_link.php
│   └── dashboard_widget.php
└── db/
    ├── install.mysql.sql
    ├── install.sqlite.sql
    ├── uninstall.mysql.sql
    └── uninstall.sqlite.sql
```

## 2) Checklist exprés

1. Crear carpeta `modules/<slug>/`.
2. Escribir `manifest.json` con `views`, `actions`, `mounts`.
3. Crear SQL de `install`/`uninstall` (mysql + sqlite).
4. Crear vista principal en `views/`.
5. Crear acciones declaradas en `actions/`.
6. Crear mounts declarados en `mounts/`.
7. Instalar/activar desde `Configuración > Módulos`.
8. Asignar permisos por grupo.
9. Validar `php -l` en archivos PHP del módulo.

## 3) Plantilla rápida de manifest

```json
{
  "slug": "mi_modulo",
  "name": "Mi Módulo",
  "description": "Descripción corta",
  "version": "0.1.0",
  "enabled_by_default": false,
  "install_sql_mysql": "db/install.mysql.sql",
  "install_sql_sqlite": "db/install.sqlite.sql",
  "uninstall_sql_mysql": "db/uninstall.mysql.sql",
  "uninstall_sql_sqlite": "db/uninstall.sqlite.sql",
  "views": [
    {
      "id": "mi_modulo_panel",
      "title": "Mi Módulo",
      "file": "panel.php",
      "menu": true,
      "order": 230,
      "permissions": ["ver", "crear", "editar"]
    }
  ],
  "actions": [
    {
      "id": "create",
      "view": "mi_modulo_panel",
      "file": "create.php",
      "permission": "mi_modulo_panel.crear",
      "methods": ["POST"]
    }
  ],
  "public_endpoints": [
    {
      "id": "book_form",
      "title": "Reserva pública",
      "file": "public/book.php",
      "methods": ["GET", "POST"],
      "suggested_alias": "cita",
      "iframe_enabled": true,
      "iframe_height": 820
    }
  ],
  "mounts": [
    {
      "id": "mi_modulo_sidebar",
      "point": "sidebar.main",
      "title": "Mi Módulo",
      "file": "sidebar_link.php",
      "order": 230,
      "permission": "mi_modulo_panel.ver"
    },
    {
      "id": "mi_modulo_widget",
      "point": "dashboard.widgets",
      "widget_id": "mi_modulo_widget",
      "title": "Mi Widget",
      "file": "dashboard_widget.php",
      "size": "wide",
      "order": 90,
      "permission": "mi_modulo_panel.ver"
    }
  ]
}
```

## 3.1) Exposición pública (alias y iframe desde core)

- Si tu módulo ofrece servicios públicos, declara `public_endpoints` en `manifest.json`.
- `file` debe vivir dentro de `modules/<slug>/public/`.
- `suggested_alias` define el alias canónico (ej. `landing`, `menu`, `tarjeta/demo`).
- La URL pública oficial se consume por alias canónico: `router.php?public_alias=alias`.
- El core puede generar/usar marcadores internos `.nex_public_alias` para resolver dispatchers, pero no forman parte del contrato para módulos.
- Regla obligatoria: en código de vistas/actions usar siempre `app_public_url('alias', ['k'=>'v'])`.
- Prohibido hardcodear rutas públicas (`/modules/<slug>/public/*.php`) o construir manualmente `router.php?public_alias=...`.
- El core también puede generar código iframe para pegar en webs externas.

## 4) Reglas críticas

- `slug`: `^[a-z0-9_]+$`
- `views[].id`: `^[a-z0-9_]+$`
- `actions[].id`: `^[a-z0-9_]+$`
- `permission`: formato `vista.permiso`
- `mounts[].point`: formato `zona.subzona`
- Todo archivo referenciado debe existir dentro de `modules/<slug>/`
- `modules/` no admite PHP ejecutable compartido ni routers. No crear `modules/router.php`, `modules/<slug>/router.php`, proxies, dispatchers o front controllers.
- Cada ruta de manifest es relativa a su carpeta canónica (`views/`, `actions/`, `mounts/`, `hooks/`, `public/`); no incluir el prefijo ni `..`.

## 5) Mount points actuales

- `sidebar.main`
- `admin.settings.modules`
- `dashboard.widgets`
- `client.profile.panels`
- `layout.widgets` (Layout Builder universal)

Tambien existen anchors IA y providers semanticos que no deben descubrirse a ciegas.
Referencia:
- `modules/HOOKS_AND_MOUNTS_CATALOG.md`

### 5.1) `layout.widgets` (constructor visual core)

Permite que tu módulo inyecte widgets reubicables (drag/drop/resize) en scopes del core.

Ejemplo:

```json
{
  "mounts": [
    {
      "id": "booking_summary",
      "point": "layout.widgets",
      "title": "Resumen Booking",
      "scope": "client_profile",
      "file": "client_booking_widget.php",
      "order": 90,
      "defaults": {
        "x": 0,
        "y": 0,
        "w": 4,
        "h": 3,
        "span_desktop": 2,
        "span_tablet": 2,
        "span_mobile": 1
      },
      "constraints": { "minW": 2, "maxW": 12, "minH": 1, "maxH": 10 },
      "permission": "mi_modulo_panel.ver"
    }
  ]
}
```

Campos esperados:
- `scope`: `client_profile`, `prospect_profile`, `module:<slug>:panel`, `all`.
- `defaults`: posición/tamaño inicial.
  - `span`, `span_desktop`, `span_tablet`, `span_mobile`: ancho recomendado (1-4 columnas del constructor).
- `constraints`: límites de resize.

APIs core:
- `GET router.php?view=layout&action=widgets&scope=<scope>`
- `GET router.php?view=layout&action=load&scope=<scope>&scope_entity_id=<id>&breakpoint=desktop`
- `POST router.php?view=layout&action=save`
- `POST router.php?view=layout&action=reset`

## 6) Pruebas mínimas

1. Instalar módulo: sin error SQL.
2. Activar módulo: aparece en navegación o mounts.
3. Probar una acción POST.
4. Comprobar permisos (grupo sin permiso no ve ni ejecuta).
5. Desactivar: desaparece de UI.
6. Desinstalar: limpia datos según `uninstall`.
7. Verificar frontend en acciones usa `router.php?view=<view>&action=<action>`.
8. Si la vista entra por HTMX, marcar scripts con `data-fragment-script` y registrar Alpine con `Alpine.data(...)`.

## 6.1) Patrón runtime recomendado (HTMX + Alpine)

```html
<script data-fragment-script="mi-modulo-panel">
(() => {
  const factory = () => ({ /* state */ });
  window.miModuloPanel = factory;

  const register = () => {
    if (!window.Alpine) return;
    window.Alpine.data('miModuloPanel', factory);
    document.querySelectorAll('[x-data="miModuloPanel()"]').forEach((el) => {
      if (!el._x_dataStack) window.Alpine.initTree(el);
    });
  };

  if (window.Alpine) register();
  else document.addEventListener('alpine:init', register, { once: true });
})();
</script>
```

## 7) Prompt base para IA

```text
Crea un módulo portable para NEXGestión con slug "<slug>".
Incluye manifest con views/actions/mounts, SQL mysql+sqlite install/uninstall,
vistas, acciones seguras y mounts para sidebar.main + dashboard.widgets + client.profile.panels.
Si el modulo necesita tareas, calendario, IA o correo, respeta los contratos documentados en:
- modules/CORE_CAPABILITIES.md
- modules/HOOKS_AND_MOUNTS_CATALOG.md
- modules/AI_AGENTIC_RUNTIME.md
- modules/MAIL_AND_COMMUNICATIONS_CONTRACT.md
No uses lógica fuera de modules/<slug>. Devuelve también checklist de pruebas.
```
