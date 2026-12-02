# Modulo `time_tracker`

## Resumen
- Nombre: `Control de Horas`
- Slug: `time_tracker`
- Version: `0.1.0`
- Activado por defecto: `False`
- Descripcion: Registra y gestiona el tiempo de trabajo dedicado a cada cliente o proyecto.

## Estructura
```text
modules/time_tracker/
- actions/_common.php
- actions/manual_add.php
- actions/start.php
- actions/stop.php
- db/install.mysql.sql
- db/install.sqlite.sql
- db/uninstall.mysql.sql
- db/uninstall.sqlite.sql
- manifest.json
- mounts/client_panel.php
- mounts/dashboard_widget.php
- mounts/prospect_panel.php
- mounts/topbar_icon.php
- views/panel.php
```

## Contrato de Manifest
Archivo: `modules/time_tracker/manifest.json`

### Vistas
- `time_tracker_panel` -> `views/panel.php` | title: Control de Tiempo | menu: True | order: 160 | permisos: [ver, gestionar]

### Acciones
- `start_timer` | view: `time_tracker_panel` | file: `actions/start.php` | permiso: `time_tracker_panel.gestionar` | methods: [POST]
- `stop_timer` | view: `time_tracker_panel` | file: `actions/stop.php` | permiso: `time_tracker_panel.gestionar` | methods: [POST]
- `manual_add` | view: `time_tracker_panel` | file: `actions/manual_add.php` | permiso: `time_tracker_panel.gestionar` | methods: [POST]

### Mounts
- `time_tracker_dashboard` | point: `dashboard.widgets` | file: `mounts/dashboard_widget.php` | title: Cronómetro Activo | order: 85 | permiso: `time_tracker_panel.ver`
- `time_tracker_client_panel` | point: `client.profile.panels` | file: `mounts/client_panel.php` | title: Horas Trabajadas | order: 270 | permiso: `time_tracker_panel.ver`
- `time_tracker_prospect_panel` | point: `prospect.profile.panels` | file: `mounts/prospect_panel.php` | title: Horas del Lead | order: 275 | permiso: `time_tracker_panel.ver`
- `time_tracker_topbar_icon` | point: `topbar.icons` | file: `mounts/topbar_icon.php` | title: Cronómetro | order: 40 | permiso: `time_tracker_panel.gestionar`

## SQL del Modulo
- `modules/time_tracker/db/install.mysql.sql`
- `modules/time_tracker/db/install.sqlite.sql`
- `modules/time_tracker/db/uninstall.mysql.sql`
- `modules/time_tracker/db/uninstall.sqlite.sql`

## Instalacion Operativa
1. Ir a `Configuracion > Modulos`.
2. Instalar el modulo `time_tracker`.
3. Activar el modulo.
4. Ajustar accesos/permisos por grupo.
5. Entrar a la vista principal desde menu o punto de montaje.

## Validacion Tecnica Recomendada
```powershell
Get-Content modules/time_tracker/manifest.json -Raw | ConvertFrom-Json > $null
Get-ChildItem modules/time_tracker/views -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
Get-ChildItem modules/time_tracker/actions -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
Get-ChildItem modules/time_tracker/mounts -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
```

## Notas
- Documento generado en base a `manifest.json` y archivos reales del modulo.
- Si se agrega una vista/accion/mount nuevo, actualizar este README.