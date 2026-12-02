# Modulo `broker_hipotecario`

## Resumen
- Nombre: `Broker Hipotecario`
- Slug: `broker_hipotecario`
- Objetivo: gestión hipotecaria end-to-end (simulaciones, expedientes, ofertas bancarias, hitos, notas, inmuebles, bancos y perfil financiero del cliente).

## Capacidades principales
- Simulador hipotecario con cálculo en vivo (`PMT`, `LTV`, `DTI`, fondos/coste).
- Gastos de operación reutilizables desde admin (`gastos predefinidos`) y editables por operación.
- Conversión de simulación a expediente con autocompletado de datos clave.
- Workflow de expediente con hitos (`fein`, `oferta_vinculante`, `tasacion`, `firma`).
- Ofertas bancarias comparables por expediente.
- Panel en perfil de cliente para ingresos/deudas y acceso a simulaciones/expedientes.

## Estructura relevante
```text
modules/broker_hipotecario/
- manifest.json
- views/
  - simulador.php
  - simulador_form.php
  - simulacion_detalle.php
  - expedientes.php
  - expediente_detalle.php
  - bancos.php
  - inmuebles.php
  - config.php
- actions/
  - save_simulacion.php
  - save_expediente.php
  - save_gasto.php
  - save_ingreso.php / delete_ingreso.php
  - save_deuda.php / delete_deuda.php
  - ajax_search_clients.php
  - ajax_client_profile.php
  - ...resto CRUDs
- mounts/
  - client_hipoteca_panel.php
  - dashboard_widget.php
  - config_button.php
- db/
  - install.mysql.sql
  - install.sqlite.sql
  - uninstall.mysql.sql
  - uninstall.sqlite.sql
  - migrations/
    - mysql/
      - 20260428_000028_add_broker_gastos_base.sql
      - 20260428_000029_normalize_broker_gastos_base_values.sql
      - 20260428_000030_backfill_expediente_honorarios_from_simulacion.sql
    - sqlite/
      - 20260428_000028_add_broker_gastos_base.sql
      - 20260428_000029_normalize_broker_gastos_base_values.sql
      - 20260428_000030_backfill_expediente_honorarios_from_simulacion.sql
```

## Flujos funcionales
1. Simulación
- Crear en `broker_simulador_form`.
- Carga titulares desde `clients` con endpoints AJAX.
- Inicializa gastos desde `broker_gastos_predefinidos (activo=1)`.
- Permite modificar cada gasto y añadir gastos manuales por operación.
- Guarda `gastos_json` + `datos_json`.

2. Conversión a expediente
- Desde detalle de simulación (`convert`).
- Precarga cliente principal, importes, plazo, notaría, inmueble.
- Persiste honorarios (`honorarios_fijos`, `honorarios_porcentaje`, `cesion_honorarios`).
- Crea hitos por defecto y marca simulación como `convertida`.

3. Perfil cliente (mount)
- Muestra KPIs de ingresos/deudas y DTI.
- Alta/borrado directo de ingresos y deudas (editable).
- Lista rápida de simulaciones/expedientes del cliente.

## Configuración admin (broker_config)
- Notarías, colaboradores y gastos predefinidos.
- En gastos:
  - `tipo`: fijo / porcentaje
  - `base`: escrituración / hipoteca / compraventa
  - `activo`: si aparece en simulador
  - `orden`: orden visual

## Migraciones y actualizaciones
- El módulo usa migraciones locales (`db/migrations/{mysql|sqlite}`).
- Instalación desde cero:
  - aplica `install.sql` + migraciones pendientes del módulo.
- Instancia ya instalada:
  - ejecutar actualización de módulos instalados desde Admin para aplicar nuevas migraciones.
- Control de ejecución:
  - tabla `module_schema_migrations` (por `module_slug + filename`).

## Notas de compatibilidad
- Normalización de bases legacy de gastos:
  - `precio_escrituracion` -> `escrituracion`
  - `hipoteca_solicitada` -> `hipoteca`
  - `precio_compraventa` / `precio` -> `compraventa`
- Simulador tolera payloads legacy en titulares/gastos al restaurar `datos_json`.

## UIX v2 y contratos de acciones
- `views/expediente_detalle.php` declara sus selects con CoreSelect (motor nativo) y usa `ui_field_classes()` / `ui_button_classes()` para controles de edición.
- Estados y progreso del expediente usan tokens/acento Theme V2; las insignias conservan su geometría local sobre `ui_badge_skin_classes()`.
- Los controles de mutación del detalle sólo se muestran con `broker_expediente_detalle.editar`; las acciones mantienen esa misma autorización en manifest y handler.
- `update_expediente_status` se despacha desde `broker_expediente_detalle` con POST, igual que el formulario que lo invoca.
- Todas las acciones del módulo llaman `broker_action_bootstrap()`, declarada por `actions/_guard.php`; la prueba `tests/broker_hipotecario_contract_test.php` fija la coherencia entre guard, manifest y vistas.
- Overlays: legacy pendiente en el modal Alpine de ofertas y las confirmaciones nativas de borrado; siguiente lote candidato al adoptar CorePines Modal/Confirm sin alterar sus payloads.

## Troubleshooting rápido
1. Un gasto no aparece en simulación
- Verificar en `broker_config` que `activo` esté marcado.
- Revisar que el gasto tenga `tipo`/`valor` válidos.

2. Error SQL al instalar (ENUM/comillas)
- Confirmar que existen versiones corregidas de migraciones MySQL `000028` y `000029`.

3. Módulo desactualizado tras deploy
- Ejecutar actualización de módulos instalados desde Admin.

## Validación técnica recomendada
```powershell
Get-Content modules/broker_hipotecario/manifest.json -Raw | ConvertFrom-Json > $null
Get-ChildItem modules/broker_hipotecario/views -File | % { php -l $_.FullName }
Get-ChildItem modules/broker_hipotecario/actions -File | % { php -l $_.FullName }
Get-ChildItem modules/broker_hipotecario/mounts -File | % { php -l $_.FullName }
```
