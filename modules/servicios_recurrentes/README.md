# Modulo `servicios_recurrentes`

## Resumen
- Nombre: `Servicios Recurrentes`
- Slug: `servicios_recurrentes`
- Version: `0.4.0`
- Activado por defecto: `False`
- Descripcion: Gestión de dominios, hosting y servicios recurrentes asociados a clientes.

## Estructura
```text
modules/servicios_recurrentes/
- actions/create_service.php
- actions/toggle_service_status.php
- actions/update_service.php
- actions/delete_category.php
- actions/renew_service.php
- actions/save_category.php
- actions/save_settings.php
- db/install.mysql.sql
- db/install.sqlite.sql
- db/uninstall.mysql.sql
- db/uninstall.sqlite.sql
- manifest.json
- mounts/client_panel.php
- mounts/config_button.php
- mounts/dashboard_widget.php
- views/admin.php
- views/panel.php
```

## Contrato de Manifest
Archivo: `modules/servicios_recurrentes/manifest.json`

### Vistas
- `servicios_panel` -> `views/panel.php` | title: Servicios | menu: True | order: 230 | permisos: [ver, crear, editar]
- `servicios_admin` -> `views/admin.php` | title: Servicios · Admin | menu: False | order: 231 | permisos: [ver, gestionar]

### Acciones
- `create_service` | view: `servicios_panel` | file: `actions/create_service.php` | permiso: `servicios_panel.crear` | methods: [POST]
- `renew_service` | view: `servicios_panel` | file: `actions/renew_service.php` | permiso: `servicios_panel.editar` | methods: [POST]
- `update_service` | view: `servicios_panel` | file: `actions/update_service.php` | permiso: `servicios_panel.editar` | methods: [POST]
- `toggle_service_status` | view: `servicios_panel` | file: `actions/toggle_service_status.php` | permiso: `servicios_panel.editar` | methods: [POST]
- `save_settings` | view: `servicios_admin` | file: `actions/save_settings.php` | permiso: `servicios_admin.gestionar` | methods: [POST]
- `save_category` | view: `servicios_admin` | file: `actions/save_category.php` | permiso: `servicios_admin.gestionar` | methods: [POST]
- `delete_category` | view: `servicios_admin` | file: `actions/delete_category.php` | permiso: `servicios_admin.gestionar` | methods: [POST]

### Mounts
- `servicios_config` | point: `admin.settings.modules` | file: `mounts/config_button.php` | title: Servicios Recurrentes | order: 230 | permiso: `servicios_admin.ver`
- `servicios_dashboard` | point: `dashboard.widgets` | file: `mounts/dashboard_widget.php` | title: Servicios · Renovaciones | order: 90 | permiso: `servicios_panel.ver`
- `servicios_cliente_panel` | point: `client.profile.panels` | file: `mounts/client_panel.php` | title: Servicios | order: 250 | permiso: `servicios_panel.ver`

### Contrato agentic

- El módulo declara `agent_api.version=1` en el manifiesto.
- Lectura disponible mediante los endpoints agentic de registros `recurrent_service`; el adaptador permanece en el core y no se expone una action staff como endpoint público.
- Clientes legacy pueden seguir consumiendo el alias de respuesta `agent_manifest`; los nuevos consumidores deben preferir `agent_api` y comprobar `agent_contract_source`.

## SQL del Modulo
- `modules/servicios_recurrentes/db/install.mysql.sql`
- `modules/servicios_recurrentes/db/install.sqlite.sql`
- `modules/servicios_recurrentes/db/migrations/mysql/20260717_000001_add_service_history.sql`
- `modules/servicios_recurrentes/db/migrations/sqlite/20260717_000001_add_service_history.sql`
- `modules/servicios_recurrentes/db/uninstall.mysql.sql`
- `modules/servicios_recurrentes/db/uninstall.sqlite.sql`

## Instalacion Operativa
1. Ir a `Configuracion > Modulos`.
2. Instalar el modulo `servicios_recurrentes`.
3. Activar el modulo.
4. Ajustar accesos/permisos por grupo.
5. Entrar a la vista principal desde menu o punto de montaje.
6. El mismo panel de cliente se reutiliza en portal cliente mediante el contrato `client.profile.panels` en contexto readonly.

## Validacion Tecnica Recomendada
```powershell
Get-Content modules/servicios_recurrentes/manifest.json -Raw | ConvertFrom-Json > $null
Get-ChildItem modules/servicios_recurrentes/views -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
Get-ChildItem modules/servicios_recurrentes/actions -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
Get-ChildItem modules/servicios_recurrentes/mounts -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
```

## Notas
- Documento generado en base a `manifest.json` y archivos reales del modulo.
- Si se agrega una vista/accion/mount nuevo, actualizar este README.
- La vista principal ya soporta edición, cancelación/reactivación, barra de progreso hasta vencimiento e historial operativo reciente.
- Las renovaciones, cambios de estado y ediciones quedan registrados en `recurrent_service_history`.
- El módulo ya publica recordatorios automáticos por `module.lifecycle.collect` para aviso previo, vencimiento del día y servicios vencidos.
