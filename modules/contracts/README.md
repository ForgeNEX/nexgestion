# Modulo `contracts`

## Resumen
- Nombre: `Gestión de Contratos`
- Slug: `contracts`
- Version: `0.2.0`
- Activado por defecto: `False`
- Descripcion: Crea, redacta o adjunta contratos y documentos legales vinculados a clientes.

## Estructura
```text
modules/contracts/
- actions/delete.php
- actions/save.php
- db/install.mysql.sql
- db/install.sqlite.sql
- db/uninstall.mysql.sql
- db/uninstall.sqlite.sql
- manifest.json
- mounts/client_panel.php
- mounts/dashboard_widget.php
- views/form.php
- views/panel.php
```

## Contrato de Manifest
Archivo: `modules/contracts/manifest.json`

### Vistas
- `contracts_panel` -> `views/panel.php` | title: Contratos | menu: True | order: 170 | permisos: [ver, crear, editar, eliminar]
- `contracts_form` -> `views/form.php` | title: Editar Contrato | menu: False | order: 171 | permisos: [crear, editar]

### Acciones
- `save_contract` | view: `contracts_panel` | file: `actions/save.php` | permiso: `contracts_panel.crear` | methods: [POST]
- `delete_contract` | view: `contracts_panel` | file: `actions/delete.php` | permiso: `contracts_panel.eliminar` | methods: [POST]
- `create_signature_envelope` | view: `contracts_panel` | file: `actions/create_signature_envelope.php` | permiso: `contracts_panel.editar` | methods: [POST]
- `start_signature_envelope` | view: `contracts_panel` | file: `actions/start_signature_envelope.php` | permiso: `contracts_panel.editar` | methods: [POST]
- `get_signature_envelope_status` | view: `contracts_panel` | file: `actions/get_signature_envelope_status.php` | permiso: `contracts_panel.ver` | methods: [GET, POST]
- `validate_signature_envelope` | view: `contracts_panel` | file: `actions/validate_signature_envelope.php` | permiso: `contracts_panel.ver` | methods: [POST]
- `get_signature_evidence` | view: `contracts_panel` | file: `actions/get_signature_evidence.php` | permiso: `contracts_panel.ver` | methods: [GET, POST]

### Mounts
- `contracts_dashboard` | point: `dashboard.widgets` | file: `mounts/dashboard_widget.php` | title: Contratos Activos | order: 90 | permiso: `contracts_panel.ver`
- `contracts_client_panel` | point: `client.profile.panels` | file: `mounts/client_panel.php` | title: Contratos | order: 280 | permiso: `contracts_panel.ver`

## SQL del Modulo
- `modules/contracts/db/install.mysql.sql`
- `modules/contracts/db/install.sqlite.sql`
- `modules/contracts/db/uninstall.mysql.sql`
- `modules/contracts/db/uninstall.sqlite.sql`

## Instalacion Operativa
1. Ir a `Configuracion > Modulos`.
2. Instalar el modulo `contracts`.
3. Activar el modulo.
4. Ajustar accesos/permisos por grupo.
5. Entrar a la vista principal desde menu o punto de montaje.

## Validacion Tecnica Recomendada
```powershell
Get-Content modules/contracts/manifest.json -Raw | ConvertFrom-Json > $null
Get-ChildItem modules/contracts/views -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
Get-ChildItem modules/contracts/actions -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
Get-ChildItem modules/contracts/mounts -File -ErrorAction SilentlyContinue | % { php -l $_.FullName }
```

## Notas
- Documento generado en base a `manifest.json` y archivos reales del modulo.
- Si se agrega una vista/accion/mount nuevo, actualizar este README.

## Consumo de `crm.signatures.core`

`contracts` consume la capability universal `crm.signatures.core` mediante el invocador del core. No carga PHP ni tablas del módulo proveedor directamente.

El flujo actual desde la ficha del contrato:

1. Genera o reutiliza el PDF documental en `core_media`.
2. Crea un sobre `simple` con el contrato como `source_type=contracts` y el cliente como firmante.
3. Permite iniciar la operación y consultar su estado.
4. Expone validación y paquete de evidencias para futuras integraciones.

La implementación instalada usa el proveedor simulado de `firmas_digitales`; no constituye firma electrónica avanzada/cualificada ni sustituye la firma legacy hasta completar la integración con un QTSP y sus callbacks.

## Integración con Medios (elFinder)

Este módulo ya usa el estándar de Medios contextual.

- Entidad de archivos: `contract`.
- Cada contrato tiene su propio contenedor documental en Medios.
- Desde `Editar Contrato`, `Gestión de Contratos` y panel de cliente se abre botón `Medios` para ese contrato.
- El contenido documental se gestiona en Medios (subir, organizar, eliminar), sin pedir IDs técnicos al usuario.

Referencia de estándar global:

- `modules/README_MEDIOS.md`
