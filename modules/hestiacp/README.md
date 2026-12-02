# Modulo `hestiacp`

## Resumen
- Nombre: `HestiaCP Integración`
- Slug: `hestiacp`
- Version: `0.1.0`
- Activado por defecto: `False`
- Descripcion: Vincula clientes del CRM con cuentas de HestiaCP para visualizar sus webs, correos y bases de datos en tiempo real.

## Estructura
```text
modules/hestiacp/
- actions/link_account.php
- actions/save_settings.php
- actions/test_connection.php
- actions/unlink_account.php
- db/install.mysql.sql
- db/install.sqlite.sql
- db/uninstall.mysql.sql
- db/uninstall.sqlite.sql
- lib/HestiaAPI.php
- manifest.json
- mounts/client_panel.php
- mounts/config_button.php
- mounts/dashboard_widget.php
- views/admin.php
- views/panel.php
```

## Contrato de Manifest
Archivo: `modules/hestiacp/manifest.json`

### Vistas
- `hestiacp_panel` -> `views/panel.php` | title: HestiaCP | menu: True | order: 240 | permisos: [ver, vincular]
- `hestiacp_admin` -> `views/admin.php` | title: HestiaCP · Ajustes | menu: False | order: 241 | permisos: [ver, gestionar]

### Acciones
- `save_settings` | view: `hestiacp_admin` | file: `actions/save_settings.php` | permiso: `hestiacp_admin.gestionar` | methods: [POST]
- `test_connection` | view: `hestiacp_admin` | file: `actions/test_connection.php` | permiso: `hestiacp_admin.gestionar` | methods: [POST]
- `link_account` | view: `hestiacp_panel` | file: `actions/link_account.php` | permiso: `hestiacp_panel.vincular` | methods: [POST]
- `unlink_account` | view: `hestiacp_panel` | file: `actions/unlink_account.php` | permiso: `hestiacp_panel.vincular` | methods: [POST]

### Mounts
- `hestiacp_config` | point: `admin.settings.modules` | file: `mounts/config_button.php` | title: HestiaCP | order: 240 | permiso: `hestiacp_admin.ver`
- `hestiacp_dashboard` | point: `dashboard.widgets` | file: `mounts/dashboard_widget.php` | title: HestiaCP · Estado | order: 95 | permiso: `hestiacp_panel.ver`
- `hestiacp_client_panel` | point: `client.profile.panels` | file: `mounts/client_panel.php` | title: Hosting | order: 260 | permiso: `hestiacp_panel.ver`

## SQL del Modulo
- `modules/hestiacp/db/install.mysql.sql`
- `modules/hestiacp/db/install.sqlite.sql`
- `modules/hestiacp/db/uninstall.mysql.sql`
- `modules/hestiacp/db/uninstall.sqlite.sql`

## Instalacion Operativa
1. Ir a `Configuracion > Modulos`.
2. Instalar el modulo `hestiacp`.
3. Activar el modulo.
4. Ajustar accesos/permisos por grupo.
5. Entrar a la vista principal desde menu o punto de montaje.

## Validacion Tecnica Recomendada
```powershell
Get-Content modules/hestiacp/manifest.json -Raw | ConvertFrom-Json > $null
Get-ChildItem modules/hestiacp/views -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
Get-ChildItem modules/hestiacp/actions -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
Get-ChildItem modules/hestiacp/mounts -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
```

## Notas
- Documento generado en base a `manifest.json` y archivos reales del modulo.
- Si se agrega una vista/accion/mount nuevo, actualizar este README.