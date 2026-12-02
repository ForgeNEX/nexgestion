# Modulo `horeca`

## Resumen
- Nombre: `HORECA - Carta Digital`
- Slug: `horeca`
- Version: `0.1.0`
- Activado por defecto: `False`
- Descripcion: Gestor integral de carta digital y menú QR para restaurantes y cafeterías.

## Estructura
```text
modules/horeca/
- actions/delete_category.php
- actions/delete_item.php
- actions/save_category.php
- actions/save_item.php
- db/install.mysql.sql
- db/install.sqlite.sql
- db/uninstall.mysql.sql
- db/uninstall.sqlite.sql
- manifest.json
- mounts/dashboard_widget.php
- public/menu.php
- views/panel.php
```

## Contrato de Manifest
Archivo: `modules/horeca/manifest.json`

### Vistas
- `horeca_panel` -> `views/panel.php` | title: Carta Digital | menu: True | order: 110 | permisos: [ver, gestionar]

### Acciones
- `save_category` | view: `horeca_panel` | file: `actions/save_category.php` | permiso: `horeca_panel.gestionar` | methods: [POST]
- `save_item` | view: `horeca_panel` | file: `actions/save_item.php` | permiso: `horeca_panel.gestionar` | methods: [POST]
- `delete_category` | view: `horeca_panel` | file: `actions/delete_category.php` | permiso: `horeca_panel.gestionar` | methods: [POST]
- `delete_item` | view: `horeca_panel` | file: `actions/delete_item.php` | permiso: `horeca_panel.gestionar` | methods: [POST]

### Mounts
- `horeca_dashboard` | point: `dashboard.widgets` | file: `mounts/dashboard_widget.php` | title: HORECA · Mi Carta | order: 70 | permiso: `horeca_panel.ver`

## SQL del Modulo
- `modules/horeca/db/install.mysql.sql`
- `modules/horeca/db/install.sqlite.sql`
- `modules/horeca/db/uninstall.mysql.sql`
- `modules/horeca/db/uninstall.sqlite.sql`

## Entradas HTTP Directas
Estas rutas pueden ser invocadas fuera del router principal y deben tratarse como contratos del modulo:
- `modules/horeca/public/menu.php`

## Instalacion Operativa
1. Ir a `Configuracion > Modulos`.
2. Instalar el modulo `horeca`.
3. Activar el modulo.
4. Ajustar accesos/permisos por grupo.
5. Entrar a la vista principal desde menu o punto de montaje.

## Validacion Tecnica Recomendada
```powershell
Get-Content modules/horeca/manifest.json -Raw | ConvertFrom-Json > $null
Get-ChildItem modules/horeca/views -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
Get-ChildItem modules/horeca/actions -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
Get-ChildItem modules/horeca/mounts -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
```

## Notas
- Documento generado en base a `manifest.json` y archivos reales del modulo.
- Si se agrega una vista/accion/mount nuevo, actualizar este README.
## Actualizacion 2026-04-29 (demo pagos core)
- Se agrega accion de modulo `create_payment_checkout`:
  - endpoint: `router.php?view=horeca_panel&action=create_payment_checkout`
  - permiso: `horeca_panel.gestionar`
- Flujo implementado:
  1) valida producto activo/no agotado,
  2) crea orden en `Payments Core` (`source_module=horeca`),
  3) genera checkout Stripe via core,
  4) devuelve `checkout_url` al panel para abrir pago.
- Si `Payments Core` esta inactivo, el modulo devuelve error controlado.
