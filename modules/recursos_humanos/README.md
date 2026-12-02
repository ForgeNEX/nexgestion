# Recursos Humanos

Módulo de gestión de personal del CRM. Mantiene fichas de empleados, departamentos,
documentación, ausencias y vacaciones, evaluaciones, importación y ajustes. El
manifest declara la dependencia `crm_core`, sugiere `fichador` y publica
integraciones con notificaciones y calendario del core.

## Superficies públicas del módulo

- Vistas: `rrhh_dashboard`, `rrhh_empleados`, `rrhh_empleado_form`,
  `rrhh_empleado_detalle`, `rrhh_ausencias`, `rrhh_evaluaciones`,
  `rrhh_importar` y `rrhh_ajustes`.
- Acciones staff: se despachan mediante `router.php?view=<vista>&action=<acción>`
  y se declaran en `manifest.json`; usan `actions/_guard.php` para validar
  usuario, método, módulo y permiso.
- Montajes del manifest: `sidebar.main`, `dashboard.widgets`,
  `admin.settings.modules`, `calendar.providers` y `reports.catalog`.
- Endpoint público de solo lectura: `status`, declarado en `public_endpoints`.
- Datos: `db/install.{mysql,sqlite}.sql` y `db/uninstall.{mysql,sqlite}.sql`.
  Los helpers de dominio se encuentran en `includes/helpers.php`.

Los IDs, métodos y permisos definitivos son los del `manifest.json`; no deben
duplicarse en una tienda, cliente o dispatcher paralelo.

## Contratos de UI y montaje

Las vistas se sirven como fragmentos dentro del shell. Deben preservar la
navegación HTMX, las rutas, permisos, nombres de campos y payloads de sus
acciones. Para controles nuevos o migrados se usan las primitivas del core:
`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`,
`ui_badge_classes()`, `ui_selectable_classes()` y
`ui_selected_attribute()`. Los avisos y estados de dominio emplean roles
semánticos Theme V2. `CoreSelect` y `CoreFilePond` se montan mediante sus
atributos `data-core-*`; los formularios FilePond multipart usan
`data-core-filepond-store-as-file="true"`.

Adopción parcial verificada: `views/empleado_detalle.php` consume primitivas
para botones, campos, pestañas, estados, indicadores y cargas; su prueba focal
renderiza las siete pestañas. `views/evaluaciones.php` ya consume CoreField,
CoreSelect y CoreButton, monta los selects creados por Alpine y declara escala
y estado de objetivos con acentos Theme V2. La prueba focal renderiza ambas
filas de dominio y preserva acciones, nombres y HTMX. `views/ajustes.php`
mantiene lectura con `.ver`, limita sus cinco actions mutadoras a
`.gestionar`, y adopta CoreForm/CoreSelect/CoreDatepicker/CoreButton/
CoreSelectable, badges y Theme V2; su prueba renderiza los tres tabs con ambos
perfiles de permiso. `views/ausencias.php` adopta CoreField, CoreSelect,
CoreButton, badges, CoreSelectable y CoreFilePond; su render contractual
preserva alta, revisión, exportación, filtros, permiso, multipart y HTMX. Estas
cuatro superficies quedan sin hallazgos estrictos propios. Ausencias mantiene
deuda Theme V2 (103 hallazgos de paleta en esta vista) y sus overlays siguen
pendientes de migración a CorePines; el módulo no se declara completo.

## Validación

```sh
php -l modules/recursos_humanos/views/empleado_detalle.php
php tests/recursos_humanos_empleado_detalle_ui_contract_test.php
php -l modules/recursos_humanos/views/evaluaciones.php
php tests/recursos_humanos_evaluaciones_ui_contract_test.php
php -l modules/recursos_humanos/views/ajustes.php
php tests/recursos_humanos_ajustes_ui_contract_test.php
php -l modules/recursos_humanos/views/ausencias.php
php tests/recursos_humanos_ausencias_ui_contract_test.php
php scripts/audit_module_ui_primitives.php recursos_humanos
php scripts/validate_module_manifests.php
```

Las vistas `empleado_detalle.php`, `evaluaciones.php`, `ajustes.php` y
`ausencias.php` no tienen hallazgos UIX estrictos; el censo actual marca 550
desvíos en el módulo y `--strict` termina con error hasta normalizar el resto.
Las líneas base del auditor son históricas: una reducción se valida sin
regrabarlas para ocultar deuda.
