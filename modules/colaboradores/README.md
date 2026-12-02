# Módulo Colaboradores — NEXGestion

Gestión completa de colaboradores: empleados, freelances, proveedores, socios y comerciales.  
Perfil detallado con 8 tabs, contratos, evaluaciones, facturación y vinculación bidireccional con Clientes.

---

## Estructura de archivos

```
colaboradores/
├── manifest.json
├── README.md
├── PROMPT_IA.md
├── views/
│   ├── panel.php          — Lista con búsqueda, filtros, paginación y formulario de alta
│   ├── perfil.php         — Perfil detallado con 8 tabs horizontales
│   └── admin.php          — Estadísticas y configuración del módulo
├── actions/
│   ├── create.php         — POST: crear colaborador
│   ├── update.php         — POST: actualizar datos perfil (tab 1)
│   ├── delete.php         — POST: eliminar colaborador
│   ├── update_empresa.php — POST: crear/actualizar empresa (tab 2)
│   ├── update_rol.php     — POST: crear/actualizar rol y función (tab 3)
│   ├── add_contrato.php   — POST: añadir contrato (tab 4)
│   ├── delete_contrato.php— POST: eliminar contrato (tab 4)
│   ├── add_evaluacion.php — POST: añadir evaluación (tab 5)
│   ├── add_hito.php       — POST: añadir hito (tab 5)
│   ├── add_incidencia.php — POST: añadir incidencia (tab 5)
│   ├── add_pago.php       — POST: registrar pago (tab 6)
│   ├── add_factura.php    — POST: registrar factura (tab 6)
│   ├── link_cliente.php   — POST: vincular cliente (tab 8)
│   ├── unlink_cliente.php — POST: desvincular cliente (tab 8)
│   ├── search_clientes.php— GET: búsqueda live de clientes (HTML parcial, exit)
│   └── ping.php           — GET: status JSON del módulo
├── mounts/
│   ├── sidebar_link.php   — sidebar.main
│   ├── dashboard_widget.php — dashboard.widgets (KPI total/activos)
│   ├── config_button.php  — admin.settings.modules
│   └── client_panel.php   — client.profile.panels (colaboradores del cliente)
├── hooks/
│   ├── ai_customer_block.php — ai.context.customer (colaboradores activos del cliente)
│   └── dashboard_hook.php    — dashboard_widgets
├── public/
│   └── status.php         — GET JSON: estado módulo (sin autenticación)
└── db/
    ├── install.mysql.sql
    ├── install.sqlite.sql
    ├── uninstall.mysql.sql
    └── uninstall.sqlite.sql
```

---

## Tablas de base de datos

| Tabla                | Descripción                                      |
|----------------------|--------------------------------------------------|
| `col_empresas`       | Empresas vinculadas a colaboradores              |
| `col_colaboradores`  | Tabla principal de colaboradores                 |
| `col_rol_funciones`  | Rol, tarifa, acceso CRM (1:1 con colaborador)    |
| `col_contratos`      | Contratos por colaborador                        |
| `col_evaluaciones`   | Evaluaciones de rendimiento                      |
| `col_hitos`          | Hitos y logros                                   |
| `col_incidencias`    | Incidencias o conflictos                         |
| `col_pagos`          | Pagos realizados al colaborador                  |
| `col_facturas`       | Facturas emitidas por el colaborador             |
| `col_clientes_rel`   | Relación N:M colaboradores ↔ clientes            |

---

## Views

### `colaboradores_panel`
- Lista paginada (20/página)
- Búsqueda por nombre, apellidos, email, teléfono, código interno
- Filtros por tipo y estado
- KPIs rápidos: activos / inactivos / baja / suspendidos
- Formulario collapsible para alta rápida
- Acciones por fila: Ver perfil, Eliminar (con confirmación)

### `colaboradores_perfil`
- Recibe `id` y `tab` como GET params
- Top bar con nombre, badge tipo, badge estado, email, teléfono, empresa

**8 tabs:**

| Tab          | Contenido |
|--------------|-----------|
| `perfil`     | Todos los datos personales y profesionales (editable) |
| `empresa`    | Datos empresa (crea o actualiza `col_empresas`) |
| `rol`        | Categoría, tarifa, manager, nivel acceso CRM |
| `contratos`  | Lista de contratos con alerta de vencimiento en 30 días |
| `evaluacion` | Evaluaciones ★★★★☆, hitos e incidencias |
| `facturacion`| Pagos, facturas, totales pagado/pendiente |
| `dashboard`  | KPIs globales del módulo + distribución por tipo + contratos por vencer |
| `clientes`   | Clientes vinculados con búsqueda live y desvinculación |

### `colaboradores_admin`
- Estadísticas globales del módulo
- Acceso desde `admin.settings.modules`

---

## Permisos

| Permiso                       | Uso |
|-------------------------------|-----|
| `colaboradores_panel.ver`     | Ver lista |
| `colaboradores_panel.crear`   | Crear colaborador |
| `colaboradores_panel.eliminar`| Eliminar colaborador |
| `colaboradores_perfil.ver`    | Ver perfil |
| `colaboradores_perfil.editar` | Editar todos los datos del perfil |
| `colaboradores_admin.ver`     | Acceder a Admin |
| `colaboradores_admin.gestionar`| Gestionar configuración |

---

## Contratos del core asumidos

```php
$pdo                    // PDO activo
$_SESSION['user_id']    // opcional
s(string)               // escape HTML
app_public_url(string)  // resolver alias públicos
router.php?view=<id>&action=<id>  // router interno
#main-content           // target HTMX global
$module_action_result   // array ['ok','message','error'] tras action
$module_mount_client_id // int inyectado en client.profile.panels
```

---

## Integración con Clientes

- Tab 8 del perfil: vincula/desvincula clientes via búsqueda live (`search_clientes.php` → JSON/HTML parcial)
- Mount `client.profile.panels`: muestra los colaboradores activos en el perfil del cliente
- Hook `ai.context.customer`: aporta bloque de colaboradores asignados al contexto IA del cliente
- Relación guardada en `col_clientes_rel` (UNIQUE colaborador+cliente)

---

## Checklist de pruebas mínimas

1. Activar módulo desde UI de módulos (ejecuta SQL install)
2. Comprobar sidebar con enlace "Colaboradores"
3. Crear colaborador desde "+ Nuevo colaborador"
4. Abrir perfil → verificar los 8 tabs navegan sin reload completo
5. Tab Perfil → guardar cambios y ver flash de éxito
6. Tab Empresa → crear empresa nueva → verificar `empresa_id` actualizado
7. Tab Rol → guardar rol → verificar INSERT/UPDATE en `col_rol_funciones`
8. Tab Contratos → añadir contrato con fecha_fin próxima → badge "Vence pronto"
9. Tab Evaluación → añadir evaluación, hito e incidencia
10. Tab Facturación → añadir pago y factura → KPIs actualizados
11. Tab Dashboard → verificar métricas globales
12. Tab Clientes → buscar cliente live → vincular → desvincular
13. Abrir perfil de cliente → verificar panel "Colaboradores"
14. Verificar `router.php?view=colaboradores_panel&action=ping` → JSON pong
15. Verificar endpoint público `colaboradores/status` → JSON status
16. Dashboard CRM → widget de Colaboradores visible
17. Eliminar colaborador con confirmación

---

## Comandos de validación

```bash
# Sintaxis PHP
find /ruta/modulo -name "*.php" -exec php -l {} \;

# Validar manifest
php scripts/validate_module_manifests.php
```

---

## Archivos creados/modificados

| Archivo | Estado |
|---------|--------|
| manifest.json | Reescrito |
| db/install.mysql.sql | Reescrito (10 tablas) |
| db/install.sqlite.sql | Reescrito (10 tablas) |
| db/uninstall.mysql.sql | Reescrito |
| db/uninstall.sqlite.sql | Reescrito |
| views/panel.php | Reescrito |
| views/perfil.php | **Nuevo** |
| views/admin.php | Reescrito |
| actions/create.php | **Nuevo** |
| actions/update.php | **Nuevo** |
| actions/delete.php | **Nuevo** |
| actions/update_empresa.php | **Nuevo** |
| actions/update_rol.php | **Nuevo** |
| actions/add_contrato.php | **Nuevo** |
| actions/delete_contrato.php | **Nuevo** |
| actions/add_evaluacion.php | **Nuevo** |
| actions/add_hito.php | **Nuevo** |
| actions/add_incidencia.php | **Nuevo** |
| actions/add_pago.php | **Nuevo** |
| actions/add_factura.php | **Nuevo** |
| actions/link_cliente.php | **Nuevo** |
| actions/unlink_cliente.php | **Nuevo** |
| actions/search_clientes.php | **Nuevo** |
| actions/ping.php | Actualizado |
| mounts/sidebar_link.php | Actualizado |
| mounts/dashboard_widget.php | Actualizado |
| mounts/client_panel.php | Actualizado |
| mounts/config_button.php | Actualizado |
| hooks/ai_customer_block.php | Actualizado |
| hooks/dashboard_hook.php | Actualizado |
| public/status.php | Actualizado |

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- `views/perfil.php`: adopted — campos y botones pasan por las primitivas
  compartidas; selects de catálogo usan CoreSelect en motor nativo; estados y
  badges usan tonos semánticos; la navegación HTMX expone el estado actual con
  CoreSelectable. La vista queda en cero hallazgos estrictos del auditor UIX.
- Acceso de escritura: la vista sigue accesible con `.ver`; campos, selectores,
  cargas y controles de mutación solo se publican con el permiso exacto
  `colaboradores_perfil.editar`. El engranaje de configuración usa
  `col_section_settings.gestionar`; ninguno sustituye a los otros.
- Cargas de foto y contrato: conservan el adaptador existente de Medios y sus
  acciones; siguen siendo una integración especializada pendiente de evaluar
  frente a CoreFilePond, no se declaran adoptadas como tal.
- Las demás vistas conservan deuda UIX bajo el trinquete de
  `scripts/module_ui_primitives_baseline.json`; su migración se hará por corte
  y tras revisar sus propios permisos y contratos.
- Excepciones: Tabulator y `public/*.php` (documento HTML propio fuera del shell staff).

## Alineación con el contrato del core (2026-09-11)

### Actualización UIX (2026-09-25)

`views/perfil.php` se normalizó contra los contratos vigentes de CoreForm,
CoreSelect, CoreButton, CoreBadge, CoreSelectable, Theme V2 y permisos por
capacidad. La prueba `php tests/colaboradores_perfil_contract_test.php` renderiza
las ocho pestañas con `.ver`, `.editar` y `col_section_settings.gestionar`;
rutas, fields, acciones y targets HTMX existentes se preservan. La integración
de cargas de Medios queda explícitamente como excepción especializada para una
evaluación posterior.

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **5 `<script>` inline marcados con `data-fragment-script`** (patrón HTMX-safe de STACK_CORE_UI.md) en `views/` y `mounts/`.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 63 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **43** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Guard con degradación controlada fuera del core:** si no existen `<raíz>/db.php` ni `auth.php` (harness de preview) solo valida el método HTTP; en producción el bloque no se ejecuta.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php colaboradores`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php colaboradores`.
