# Modulo `gastos`

Modulo portable para gestion financiera dentro de NEXGestion.

## Objetivo

Centralizar en el CRM:

- cuentas financieras,
- categorias de ingresos/gastos,
- movimientos (ingreso, gasto, transferencia),
- adjuntos por movimiento,
- resumen en dashboard y ficha de cliente.

No migra datos legacy por defecto. Opera con datos nuevos del CRM.

## Estructura

```text
modules/gastos/
├── manifest.json
├── actions/
│   ├── _common.php
│   ├── save_account.php
│   ├── save_category.php
│   ├── save_transaction.php
│   ├── delete_transaction.php
│   ├── upload_transaction_file.php
│   └── remove_transaction_file.php
├── views/
│   ├── panel.php
│   └── admin.php
├── mounts/
│   ├── config_button.php
│   ├── dashboard_widget.php
│   └── client_panel.php
└── db/
    ├── install.mysql.sql
    ├── install.sqlite.sql
    ├── uninstall.mysql.sql
    └── uninstall.sqlite.sql
```

## Contrato de manifest

Archivo: `modules/gastos/manifest.json`

- `slug`: `gastos`
- vistas:
  - `gastos_panel` (menu principal)
  - `gastos_admin` (configuracion)
- acciones declaradas:
  - `save_account`
  - `save_category`
  - `save_transaction`
  - `delete_transaction`
  - `upload_transaction_file`
  - `remove_transaction_file`
- mounts:
  - `admin.settings.modules` (boton de configuracion)
  - `dashboard.widgets` (widget KPI)
  - `client.profile.panels` (panel de cliente)

## Modelo de datos

Tablas del modulo:

- `expenses_settings`
- `expenses_accounts`
- `expenses_categories`
- `expenses_transactions`
- `expenses_transaction_files`

Relaciones con core:

- FK a `users.id` (creado_por / subido_por)
- FK a `clients.id` (movimientos vinculables a cliente)

Compatibilidad:

- MySQL: PK/FK `INT UNSIGNED`, `InnoDB`, `utf8mb4_unicode_ci`.
- SQLite: estructura equivalente con `INTEGER` y `CREATE INDEX IF NOT EXISTS`.

Instaladores:

- `install.*.sql` idempotentes (re-ejecutables).
- `uninstall.*.sql` elimina en orden hija -> padre.

## Comportamiento funcional

### Vista `gastos_panel`

- Formulario para crear movimientos.
- Soporta tipos: `ingreso`, `gasto`, `transferencia`.
- Filtros por texto, tipo, cuenta, categoria, cliente y rango de fechas.
- Lista movimientos con:
  - cuenta origen/destino,
  - categoria/cliente,
  - notas/referencia,
  - importe y tipo.
- Adjuntos por movimiento:
  - subir archivo,
  - eliminar archivo.
- Eliminar movimiento (con borrado de adjuntos asociados).

### Vista `gastos_admin`

- Alta y edicion de cuentas.
- Alta y edicion de categorias.
- Estado activo/inactivo y orden.

### Mounts

- `dashboard_widget.php`:
  - resumen mensual (ingresos, gastos, balance, numero de movimientos).
- `client_panel.php`:
  - resumen financiero por cliente y ultimos movimientos vinculados.
- `config_button.php`:
  - acceso rapido a `gastos_admin` desde configuracion.

### UIX

La gestión de categorías en `views/partials/gestion_gastos.php` usa Modal
CorePines: la viewport queda fija, el cuerpo es la única región desplazable y
las acciones permanecen visibles. La vista conserva Alpine para el catálogo y
HTMX para guardar; no añade ciclo de vida `dialog` ni scroll local anidado.
El formulario de alta/edición de gastos de la misma vista adopta el mismo
contrato y conserva `CoreSelect`, `CoreDatepicker`, HTMX y el payload de
`save_expense`. El compositor de gastos con opciones, vista previa y archivos
permanece legacy hasta un lote específico por su Alpine y sus overlays anidados.

## Adopción UIX

- `CoreHero` compone la cabecera de `gastos_panel`.
- `CoreKpiCard` está adoptado únicamente para `gastos_balance`, fuera de
  GridStack; recibe el balance ya calculado, su signo semántico y el contexto
  de filtros desde `views/panel.php`.
- Ingresos y Gastos permanecen legacy hasta un lote explícito posterior.
- Los modales de Categorías y alta/edición usan Modal CorePines; el compositor
  de gastos queda como excepción legacy documentada por sus overlays anidados.
- El módulo conserva consultas, filtros, permisos, formato financiero y
  respuestas HTMX; la primitive no accede a tablas ni decide navegación.

## Reglas de negocio implementadas

- Recalculo de saldos por cuenta tras crear/editar/eliminar movimientos.
- Transferencias requieren cuenta destino distinta de la cuenta origen.
- Validacion de existencia para FKs (cuenta, categoria, cliente, movimiento).
- Adjuntos:
  - maximo 15 MB,
  - extensiones permitidas definidas en accion de upload,
  - almacenamiento en `modules/gastos/storage/transactions`.

## Permisos

Permisos declarados por vista:

- `gastos_panel.ver`
- `gastos_panel.crear`
- `gastos_panel.editar`
- `gastos_panel.eliminar`
- `gastos_admin.ver`
- `gastos_admin.gestionar`

Permisos por accion:

- `save_account`, `save_category` -> `gastos_admin.gestionar`
- `save_transaction` -> `gastos_panel.crear`
- `delete_transaction` -> `gastos_panel.eliminar`
- `upload_transaction_file`, `remove_transaction_file` -> `gastos_panel.editar`

## Instalacion operativa

1. Ir a `Configuracion > Modulos`.
2. Instalar modulo `gastos`.
3. Activar modulo.
4. Revisar accesos/permisos por grupo.
5. Entrar a `Gastos` en menu principal.

## Validaciones tecnicas recomendadas

```powershell
php -l modules/gastos/views/panel.php
php -l modules/gastos/views/admin.php
Get-ChildItem modules/gastos/actions -File | % { php -l $_.FullName }
Get-ChildItem modules/gastos/mounts -File | % { php -l $_.FullName }
```

## Troubleshooting rapido

- Error al crear cuenta/movimiento:
  - revisar `logs` de PHP y valores enviados por formulario.
- Modulo no aparece:
  - confirmar `manifest.json` valido y modulo instalado/activo.
- Widget o panel cliente no renderiza:
  - verificar permisos del grupo y estado de modulo.
- Falla de FK en instalacion:
  - comprobar tipos de columnas referenciadas (`users.id`, `clients.id`).

## Alcance pendiente (backlog)

- edicion inline de movimientos desde la tabla,
- descarga segura de adjuntos desde UI,
- reportes/exportacion,
- soporte de recurrencias.
