# proveedores - Guía total para IA (módulo externo CRM)

## Novedades v2.2.0 — Modales + auditoría funcional completa
- **Modales de creación**: «Añadir proveedor», «Añadir producto» y «Nuevo pedido» se abren ahora como
  pop-up con overlay (backdrop clicable, botón X, tecla Escape vía `[data-prov-modal]`), en lugar de
  secciones colapsables inline.
- **Permisos alineados con el manifest**: ~20 acciones usaban permisos inexistentes
  (`proveedores.editar`, `proveedores.ver`, `proveedores_documentos.*`) que provocaban 403 permanente —
  alineados todos a los permisos reales declarados (`proveedores_panel.*`, `proveedores_perfil.*`, etc.).
- **`$guard['user_id']` no existe**: el guard solo devuelve `ok`/`error`; todas las acciones que lo
  leían guardaban `user_id=0`. Corregido a `$GLOBALS['current_user_id']` (lo setea el propio guard).
- **`proveedores_action_emit_json()`** definida en `actions/_guard.php` (4 acciones GET la llamaban
  sin que existiera → fatal al denegar el guard).
- **Estados dinámicos de verdad**: formularios/kanban/bulk del panel ya no llevan estados hardcoded;
  ENUMs rígidos de MySQL (`prov_proveedores.estado`, `prov_documentos.tipo`, `prov_incidencias.estado`)
  convertidos a VARCHAR en install + `ALTER MODIFY` en migrate; `provincia` y `saved_filters.vista`
  añadidos al install (antes solo migrate → instalación limpia rota).
- **Pedidos**: edición de cabecera y añadir/eliminar líneas ahora disponible en la UI del detalle
  (solo borradores; las acciones existían pero ninguna vista las llamaba); export soporta listas de
  estados y filtro de atrasados; líneas protegidas contra edición en pedidos ya recibidos.
- **Perfil**: `update.php` ya no machaca campos ocultos por configuración; guardar campos extra ya no
  borra los del resto de pestañas; pestaña «Resumen» reparada; UI de email añadida (con envío real si
  el runtime de correo del core existe, y nota interna de trazabilidad).
- **Panel**: acciones masivas reparadas (afectaban solo a 1 fila por colapso de `ids[]`), forms
  anidados del kanban corregidos, persistencia real de la preferencia tabla/kanban.
- **Historial de precios**: registra `precio_anterior`/usuario/fecha y ya no duplica entradas sin
  cambio de precio.
- **Análisis/hooks**: incidencias «abiertas» = `NOT IN ('resuelta','cerrada')` (5 estados canónicos);
  KPIs clicables; hook IA ahora hace top 5 por gasto real; rutas de `db.php` en hooks/público con
  fallback multi-nivel.
- Secciones personalizadas del perfil operaban sobre la tabla equivocada (`prov_section_config` en vez
  de `prov_profile_sections`) — reescritas; seed de sección «notas» añadido.

## Novedades v2.1.0 — Modernización UI
- **Iconografía**: toda la iconografía del módulo (emoji y SVG inline) se migró a **Lucide**
  (`<i data-lucide="nombre" class="...">`), ya cargado globalmente por el layout raíz y montado
  automáticamente tras cada swap HTMX (`lucide.createIcons()`). No requiere ningún script adicional
  por vista.
- **Stepper visual de flujo de pedido**: `includes/pedidos_helper.php::prov_pedido_stepper_html()`
  pinta el pipeline Borrador → Enviado → Confirmado → Recibido/Parcial como píldoras conectadas,
  reutilizado en el detalle de `views/pedidos.php`.
- **Kanban con drag & drop**: las tarjetas de proveedor en `views/panel.php` (vista kanban) ahora son
  `draggable`; soltar una tarjeta en otra columna llama a `action=toggle_estado` vía `fetch` y revierte
  la UI si la respuesta no es `ok:true`.
- **Alpine.js en el formulario de líneas de pedido**: `views/pedidos.php` sustituyó la manipulación
  manual del DOM (antes JS vanilla `provAgregarLinea`/`provCompararPrecios`) por un componente
  `x-data` declarativo; el contrato de nombres de campo (`lineas[N][producto_id]`, etc.) que consume
  `actions/create_pedido.php` no cambió.
- **`core_notify()`**: `actions/update_pedido_estado.php` (confirmación/cancelación), `actions/add_incidencia.php`
  (incidencia escalada) y `actions/upload_documento.php` (documento subido) notifican ahora al usuario
  relevante (siempre protegido con `function_exists('core_notify')`, ya que no está garantizado en
  todos los entornos).
- Bump de versión a `2.1.0` (solo UI/UX — sin cambios de esquema de datos ni de contratos de acción).

## Novedades v2.0.0
- El inventario embebido fue ELIMINADO: la gestión de stock vive únicamente en el módulo «Inventario». Las vistas antiguas (`proveedores_inventario`, `proveedores_inv_escanear`) son shims que redirigen solo si ese módulo está ACTIVO.
- Pedidos es la única fuente de verdad del ciclo de compra: máquina de estados validada (Borrador → Enviado → Confirmado → Recepción → Parcialmente recibido/Recibido, más Cancelado). «Recibido» solo se alcanza registrando la recepción (idempotente, actualiza stock exactamente una vez).
- La factura del pedido se gestiona en la propia página de Pedidos (`update_pedido_factura`).
- Export de pedidos y productos en CSV, Excel y PDF con periodos (mes concreto, año, rango, filtros activos).
- Barra unificada en todas las listas (`includes/ui_toolbar.php::nx_toolbar()`): búsqueda en tiempo real + Filtros colapsables (badge, chips, filtros guardados por vista, «+ Nueva etiqueta» y «+ Nuevo estado» inline) + Exportar + acción primaria.
- Etiquetas transversales: proveedores, productos y pedidos (`prov_proveedor_etiquetas`, `prov_producto_etiquetas`, `prov_pedido_etiquetas`).
- Comparativa de precios entre proveedores al crear un pedido manualmente.
- Estados y secciones de perfil configurables (`prov_estados`, `prov_profile_sections`, `prov_section_cf`/`prov_section_cfv`, `prov_section_settings`) vía la vista `prov_section_settings` y `views/ajustes.php`.
- Tipos de documento configurables (`prov_tipos_documento`).

## 0. Propósito de este README
Este documento permite entender, modificar y extender el módulo `proveedores` sin necesidad de acceder al core del CRM. Cubre todos los contratos: vistas, acciones, mounts, hooks, SQL, seguridad y UI.

Si solo puedes leer un archivo, lee este.

---

## 1. Qué es este módulo
`proveedores` es un módulo externo completo de gestión de proveedores para el CRM. Cubre:
- CRUD completo de proveedores (tabla + kanban con drag & drop) con estados y etiquetas configurables
- Perfil con pestañas: datos, contactos, productos, pedidos, documentos, evaluación, notas, campos extra
- Catálogo N:N proveedor–producto con historial de precios, descuentos por volumen y etiquetas
- Gestión de pedidos a proveedores con máquina de estados idempotente y recepción de mercancía
- Dashboard de análisis con KPIs, evolución de gasto, comparativa de precios y alertas
- Sistema de campos personalizados y secciones configurables por entidad
- Filtros guardados por usuario/vista y preferencias de vista (tabla/kanban)
- Evaluaciones e incidencias por proveedor (con notificación al escalar)
- Endpoint público de estado
- Bloque de contexto IA para clientes relacionados con proveedores (`ai.context.customer`)

---

## 2. Estructura de archivos

```
proveedores/
├── manifest.json
├── README.md
├── PROMPT_IA.md
├── views/
│   ├── panel.php              — Lista + kanban (drag&drop) + KPIs + filtros + acciones bulk
│   ├── perfil.php              — Ficha completa de proveedor (pestañas configurables)
│   ├── productos.php           — Catálogo N:N proveedor-producto
│   ├── analisis.php             — Dashboard KPIs, comparativa de precios, alertas
│   ├── pedidos.php             — Pedidos a proveedores (stepper de estado, líneas con Alpine.js)
│   ├── ajustes.php              — Campos personalizados, filtros guardados, tipos de documento, preferencias
│   ├── admin.php                — Estadísticas globales del módulo
│   ├── section_settings.php    — Configuración fina de secciones/campos del perfil
│   ├── inventario.php           — Shim: redirige a Inventario si está activo
│   └── inventario_escanear.php — Shim: redirige a Inventario si está activo
├── actions/                     — 65 acciones (ver tabla en §3.3); incluye `_guard.php` compartido
├── includes/
│   ├── ui_toolbar.php           — Barra unificada de listas (`nx_toolbar()`, filtros, export, guardados)
│   ├── pedidos_helper.php       — Máquina de estados, recepción idempotente, numeración, stepper visual
│   └── export_helper.php        — Export CSV/Excel/PDF compartido
├── mounts/
│   ├── sidebar_link.php         — sidebar.main
│   ├── dashboard_widget.php     — dashboard.widgets
│   ├── config_button.php        — admin.settings.modules
│   └── capability_widget.php    — layout.widgets
├── hooks/
│   ├── dashboard_hook.php       — dashboard_widgets
│   └── ai_supplier_block.php    — ai.context.customer
├── public/
│   └── status.php               — JSON público
└── db/
    ├── install.mysql.sql / install.sqlite.sql
    ├── migrate.mysql.sql / migrate.sqlite.sql
    └── uninstall.mysql.sql / uninstall.sqlite.sql
```

---

## 3. Contrato del manifest

### 3.1 Identidad
- `slug`: `proveedores`
- `name`: `Proveedores`
- `version`: `2.1.0`
- `table_prefix`: `prov_`
- `depends_on`: `["crm_core"]`
- `suggests`: `["calendar","email_campaigns","erp_logistica_catalogo"]`
- `provides`: `["proveedores.capability.gestion"]`
- `consumes`: `["crm_core.ai.context","crm_core.clients"]`
- `billing`: venta única, 39,00 € (`sale_enabled: true`)

### 3.2 Views (10)

| ID | Archivo | Menú | Permisos |
|----|---------|------|---------|
| `proveedores_panel` | views/panel.php | sí | ver, crear, editar, eliminar, exportar, gestionar |
| `proveedores_perfil` | views/perfil.php | no | ver, editar, gestionar |
| `proveedores_productos` | views/productos.php | sí | ver, editar, gestionar |
| `proveedores_analisis` | views/analisis.php | sí | ver, gestionar |
| `proveedores_pedidos` | views/pedidos.php | sí | ver, crear, editar, eliminar, gestionar |
| `proveedores_ajustes` | views/ajustes.php | no | ver, gestionar |
| `proveedores_admin` | views/admin.php | no | ver, gestionar |
| `prov_section_settings` | views/section_settings.php | no | gestionar |
| `proveedores_inventario` | views/inventario.php | no | ver, editar, gestionar |
| `proveedores_inv_escanear` | views/inventario_escanear.php | no | ver, editar |

### 3.3 Actions (67)

Todas usan `router.php?view=<view_id>&action=<action_id>`. Ver el listado completo en `manifest.json`
(`actions[]`); resumen de familias funcionales:

| Familia | Ejemplos | Vista principal |
|---|---|---|
| CRUD proveedor | create, update, delete, clone, toggle_estado, bulk_action, send_email, export | proveedores_panel / proveedores_perfil |
| Contactos | add_contacto, update_contacto, delete_contacto | proveedores_perfil |
| Catálogo producto | add_producto(_perfil), update_producto, delete_producto_rel(_perfil), toggle_disponibilidad(_perfil), update_precio(_perfil), search_productos, get_price_history, producto_etiquetas_save, export_productos | proveedores_productos / proveedores_perfil |
| Documentos | upload_documento, delete_documento, doctype_save, doctype_delete | proveedores_perfil / proveedores_ajustes |
| Notas / evaluación / incidencias | create_nota, delete_nota, add_evaluacion, add_incidencia | proveedores_perfil |
| Pedidos | create_pedido, update_pedido, delete_pedido, add_linea_pedido, delete_linea_pedido, update_pedido_estado, registrar_recepcion, update_pedido_factura, pedido_etiquetas_save, pdf_pedido, export_pedidos, search_proveedores | proveedores_pedidos |
| Campos/secciones personalizadas | custom_field_save/delete, custom_field_values_save, custom_section_save/delete, section_visibility_save, section_settings_save, profile_section_visibility_save, profile_field_settings_save, section_cf_save/delete, section_cf_settings_save | proveedores_ajustes / prov_section_settings |
| Filtros y vista | saved_filter_save/delete, view_preference_save, column_config_save, etiqueta_save, etiqueta_assign, etiqueta_remove | proveedores_panel / proveedores_perfil |
| Config módulo | settings_estado_save, settings_tab_save, hist_settings_save | proveedores_ajustes |
| Utilidad | ping | proveedores_panel |

### 3.4 Public endpoints
- `status`: `public/status.php` — GET, JSON con total proveedores

### 3.5 Mounts (4)
- `proveedores_sidebar` → `sidebar.main` → `mounts/sidebar_link.php`
- `proveedores_dashboard` → `dashboard.widgets` → `mounts/dashboard_widget.php`
- `proveedores_settings` → `admin.settings.modules` → `mounts/config_button.php`
- `proveedores_capability_widget` → `layout.widgets` → `mounts/capability_widget.php`

### 3.6 Hooks (2 declarados)
- `proveedores_ai_supplier` → `ai.context.customer` → `hooks/ai_supplier_block.php` (priority: 30)
- `proveedores_dashboard_hook` → `dashboard_widgets` → `hooks/dashboard_hook.php` (priority: 50)

---

## 4. Modelo de datos (31 tablas, prefijo `prov_`)

| Tabla | Propósito |
|-------|-----------|
| `prov_proveedores` | Maestro de proveedores (calificacion 1-5, estado configurable vía `prov_estados`) |
| `prov_contactos` | Contactos múltiples por proveedor (FK cascade) |
| `prov_productos` | Catálogo maestro de productos (independiente de proveedores) |
| `prov_proveedor_producto` | Relación N:N (UNIQUE, precio, stock_minimo, plazo, favorito) |
| `prov_descuentos_volumen` | Escalones de descuento por volumen por relación pp |
| `prov_historial_precios` | Auto-registrado en cada actualización de precio |
| `prov_documentos` | Archivos subidos (tipo configurable vía `prov_tipos_documento`) |
| `prov_notas` | Notas internas (user_id, texto) |
| `prov_evaluaciones` | Evaluaciones de proveedor (tipo, calificacion 1-5) |
| `prov_incidencias` | Incidencias (estado: abierta/en_gestion/escalada/resuelta/cerrada) |
| `prov_pedidos` | Pedidos a proveedores (estado, origen manual/alerta/ia/auto, factura_estado) |
| `prov_pedido_lineas` | Líneas de pedido (cantidad, precio_unitario, subtotal, cantidad_recibida) |
| `prov_pedido_historial_estados` | Historial de transiciones de estado del pedido |
| `prov_pedido_etiquetas` | Etiquetas N:N sobre pedidos |
| `prov_producto_etiquetas` | Etiquetas N:N sobre productos |
| `prov_proveedor_etiquetas` | Etiquetas N:N sobre proveedores |
| `prov_etiquetas` | Catálogo de etiquetas (color_class, orden) |
| `prov_estados` | Estados configurables del proveedor (slug, nombre, color_class, show_as_card) |
| `prov_tipos_documento` | Tipos de documento configurables |
| `prov_custom_fields` | Definición de campos personalizados (entidad: proveedor/producto/pedido) |
| `prov_custom_field_values` | Valores de campos (UNIQUE field_id+entidad_id) |
| `prov_profile_sections` | Secciones del perfil de proveedor (visibilidad, orden) |
| `prov_section_settings` | Visibilidad/obligatoriedad de campos del sistema por sección |
| `prov_section_cf` | Campos personalizados por sección de perfil |
| `prov_section_cfv` | Valores de los campos de `prov_section_cf` |
| `prov_scf_item_vals` | Valores de ítems de listas dentro de secciones personalizadas |
| `prov_section_config` | Visibilidad de secciones por usuario (JSON) |
| `prov_column_config` | Columnas visibles por vista/usuario |
| `prov_saved_filters` | Filtros guardados (user_id, filtros_json, es_global, vista) |
| `prov_view_preferences` | Preferencia tabla/kanban por usuario (UNIQUE user_id) |
| `prov_module_settings` | Ajustes clave/valor del módulo (p.ej. pestañas visibles) |

### Reglas de integridad clave
- `prov_contactos` ON DELETE CASCADE desde `prov_proveedores`
- `prov_proveedor_producto` usa `ON DUPLICATE KEY UPDATE` para upsert
- `prov_historial_precios` auto-registrado por `actions/update_producto.php`
- `prov_evaluaciones` → recalcula `prov_proveedores.calificacion` en PHP
- `prov_pedidos` bloquea DELETE si estado ≠ 'borrador'
- `prov_custom_field_values` UNIQUE (field_id, entidad_id)
- Transiciones de pedido validadas por `includes/pedidos_helper.php::prov_pedido_cambiar_estado()`;
  «recibido»/«parcial» solo alcanzables vía `prov_pedido_registrar_recepcion()` (idempotente).

---

## 5. Flujo funcional por vista

### 5.1 Panel (`views/panel.php`)
- KPIs por estado (dinámicos desde `prov_estados`), barra unificada (`nx_toolbar()`)
- Vista tabla: checkboxes bulk, clone, paginación
- Vista kanban: columnas por estado configurable (`show_as_card`), tarjetas `draggable`
  con drag & drop a `action=toggle_estado` (revierte si la respuesta no es `ok:true`)
- Crear proveedor con campos configurables vía `prov_section_settings`/`prov_section_cf`

### 5.2 Perfil (`views/perfil.php`)
- Pestañas HTMX configurables: datos, contactos, productos, pedidos, documentos, evaluación, notas, campos_extra
- Cada pestaña gestiona su propio CRUD contra las acciones descritas en §3.3

### 5.3 Productos (`views/productos.php`)
- Filtros: search, proveedor_id, disponibilidad, etiquetas
- Historial de precios, comparativa, toggle disponibilidad, etiquetas de producto

### 5.4 Análisis (`views/analisis.php`)
- KPIs (activos, gasto, calificación media, incidencias), comparativa de precios, alertas de proveedores sin pedidos recientes
- Evolución de gasto con barras CSS (no requiere librería de gráficos)

### 5.5 Pedidos (`views/pedidos.php`)
- Detecta módulo externo de logística (`erp_logistica_catalogo`) y el módulo Inventario
- Barra unificada + pipeline de estado con contadores clicables
- Formulario "Nuevo pedido": líneas gestionadas con Alpine.js (`x-data`), comparativa de precios
  entre proveedores inline por línea
- Detalle de pedido: stepper visual (`prov_pedido_stepper_html()`), recepción de mercancía idempotente,
  factura, etiquetas, historial de estados

### 5.6 Ajustes (`views/ajustes.php`)
- Preferencia tabla/kanban, campos personalizados, tipos de documento, filtros guardados, configuración de pestañas/estados

### 5.7 Admin (`views/admin.php`)
- Estadísticas globales, actividad reciente (notas), accesos rápidos

### 5.8 Configuración de sección (`views/section_settings.php`)
- Ajuste fino de visibilidad/orden de campos y secciones del perfil de proveedor

---

## 6. Acciones: reglas de validación

### Proveedor
- `nombre`: obligatorio, max 250 · `email`: `FILTER_VALIDATE_EMAIL` (opcional)
- `estado`: validado contra `prov_estados` (configurable, no hardcoded)
- `delete`: rechaza si tiene pedidos con estado ≠ 'borrador'

### Productos
- `add_producto`: `ON DUPLICATE KEY UPDATE` en `prov_proveedor_producto`
- `update_producto`: registra en `prov_historial_precios` si el precio cambia
- `upload_documento`: max 20MB, extensiones whitelist; notifica al creador del proveedor vía `core_notify()`
- `search_productos`: GET, retorna `<option>` HTML directo + exit

### Pedidos
- `create_pedido`: auto-genera `PED-YYYY-NNNNN` sin colisiones (`prov_generar_numero_pedido`)
- `update_pedido_estado`: solo transiciones manuales válidas (ver §4); notifica al creador del pedido
  en confirmación/cancelación
- `registrar_recepcion`: idempotente, único camino que incrementa stock
- `delete_pedido`: solo permite borrar estado='borrador'

### Incidencias
- `add_incidencia`: si `estado === 'escalada'`, notifica al creador del proveedor vía `core_notify()`

### Campos personalizados
- `custom_field_save`: valida entidad ∈ ['proveedor','producto','pedido'], tipo ∈ lista tipos
- `custom_field_values_save`: itera todos los campos visibles de la entidad, valida obligatorio, `ON DUPLICATE KEY UPDATE`

---

## 7. Mounts y Hooks

### sidebar_link.php
```
hx-get="router.php?view=proveedores_panel" hx-target="#main-content"
```

### dashboard_widget.php / capability_widget.php
Consultan `prov_proveedores` para total/activos.

### config_button.php
```
hx-get="router.php?view=proveedores_admin" hx-target="#main-content"
```

### dashboard_hook.php
`callable(array $stats, array $activeWidgetIds, array $widgetCatalog): void` — COUNT activos, incidencias abiertas.

### ai_supplier_block.php
`callable(int $clientId, mixed $collector): void` — añade bloque con top proveedores activos por gasto.

---

## 8. Variables del core asumidas

| Variable/Función | Uso |
|-----------------|-----|
| `$pdo` | PDO activo, todas las queries |
| `$_SESSION['user_id']` | Para preferencias, filtros, notas |
| `s(string): string` | Escape HTML en vistas |
| `app_public_url(string): string` | URLs públicas |
| `core_notify(int $userId, string $msg, string $type='info', string $href='', array $meta=[])` | Notificaciones (siempre tras `function_exists('core_notify')`) |
| `router.php?view=<id>&action=<id>` | Navegación HTMX y forms |
| `$module_action_result` | Array resultado de action (ok, message/error) |
| `$gestor_modulos` | Para detectar módulos activos y permisos |
| HTMX / Alpine.js / Lucide (globales) | `hx-*`, `x-data`/`x-show`, `<i data-lucide>` |
| `#main-content` | Target principal de navegación |

---

## 9. Seguridad

- Todos los inputs se validan con whitelist o `FILTER_VALIDATE_*`
- Todos los queries usan PDO prepared statements
- `s()` en todo output HTML
- Subida de archivos: extensión whitelist + límite tamaño
- Acciones de delete con confirmación JS (`hx-confirm`)
- `export.php`/`export_pedidos.php`/`export_productos.php`: usan `fputcsv` (safe CSV)
- Guard local compartido `actions/_guard.php` (`proveedores_action_bootstrap`) valida método, mismo origen, sesión, módulo activo y permiso en cada acción
- No hay variables globales JS ajenas al prefijo `prov` (Alpine `x-data` está acotado al componente, sin fugas a `window`)

---

## 10. Reglas de compatibilidad UI

- Root siempre: `<div data-module-root="proveedores" class="space-y-5">`
- No CSS global en vistas internas; solo clases utilitarias del tema (bg-surface, text-primary, label-mono, etc.)
- Iconografía: Lucide (`<i data-lucide="nombre">`), disponible globalmente y auto-montado tras cada swap HTMX — no declarar nada en el manifest ni añadir scripts de montaje propios
- Interactividad ligera: Alpine.js (`x-data`) donde sustituye JS ad-hoc con estado (ver `pedidos.php`); la barra de filtros (`includes/ui_toolbar.php`) sigue en JS vanilla con prefijo `nx-`/`data-nx-*` (compartida con Inventario, no migrada)
- IDs y funciones JS con prefijo `prov-` / `prov`
- Prefijo de tablas SQL: `prov_`
- Todos los módulos externos: `data-module-root="proveedores"`

---

## 11. Checklist de pruebas

### Instalación
- [ ] `php -l` pasa en todos los .php del módulo
- [ ] SQL install + migrate (mysql y sqlite) se ejecutan sin errores
- [ ] `SHOW TABLES LIKE 'prov_%'` devuelve 31 tablas
- [ ] Módulo se activa sin errores

### Panel
- [ ] Vista tabla y kanban cargan con KPIs
- [ ] Drag & drop en kanban cambia el estado del proveedor y revierte si falla
- [ ] Crear/editar/bulk/export funcionan

### Perfil
- [ ] Las 8 pestañas cargan y sus acciones CRUD persisten
- [ ] Subir documento dispara notificación al creador del proveedor (si `core_notify` existe)

### Pedidos
- [ ] Crear pedido genera número `PED-YYYY-NNNNN`
- [ ] Añadir/quitar líneas en el formulario Alpine funciona y el POST llega con `lineas[N][...]`
- [ ] Comparativa de precios por línea carga y selecciona proveedor/precio
- [ ] Stepper de flujo se pinta según el estado actual del pedido
- [ ] Confirmar/cancelar pedido notifica al creador; recepción actualiza stock una sola vez

### Ajustes / Configuración
- [ ] Campos y secciones personalizadas persisten y aparecen en perfil
- [ ] Filtros guardados y preferencia de vista persisten entre recargas

### Mounts y Hooks
- [ ] Sidebar, dashboard widget, capability widget y botón de admin aparecen
- [ ] Hook IA no rompe si no hay proveedores activos

### Público
- [ ] `public/status.php` devuelve JSON con `ok:true`

### Desinstalación
- [ ] SQL uninstall elimina las 31 tablas sin errores

---

## 12. Comandos de validación

```bash
# Lint de todos los PHP del módulo
find /workspace/proveedores -name "*.php" | xargs -I{} php -l {}

# Verificar tablas instaladas (MySQL)
mysql -u user -p db -e "SHOW TABLES LIKE 'prov_%';"

# Verificar tablas instaladas (SQLite)
sqlite3 db.sqlite ".tables" | tr ' ' '\n' | grep '^prov_'

# Grep de iconografía legacy (debe devolver solo excepciones justificadas: <option> de texto plano y CSV export)
grep -rn '📦\|🧾\|🏷\|💾\|⬇\|✕\|★\|⚠\|🤖' proveedores/views proveedores/includes

# Validar manifest.json
php -r 'json_decode(file_get_contents("manifest.json"), true) !== null ? print("VALID\n") : print("INVALID\n");'
```

---

## 13. Problemas comunes

| Síntoma | Causa probable |
|---------|---------------|
| View no encontrado | Verificar slug en manifest.json vs URL |
| Action 403 | Usuario sin permiso declarado en manifest / guard `_guard.php` |
| Mount no aparece | Módulo no activo o point incorrecto |
| Campo personalizado no aparece en perfil | entidad ≠ 'proveedor' o visible=0 |
| Upload falla silenciosamente | Límite PHP `upload_max_filesize`/`post_max_size` |
| Pedido no se puede eliminar | Estado ≠ 'borrador' |
| Calificación no se actualiza | `add_evaluacion.php` no ejecutó recálculo AVG |
| Kanban no muestra proveedor | Estado con `show_as_card = 0` en `prov_estados` |
| Iconos Lucide no aparecen tras un fetch manual (no HTMX) | `lucide.createIcons()` solo se auto-monta en `DOMContentLoaded` y tras swaps HTMX; si insertas HTML vía `innerHTML` fuera de ese flujo, monta los iconos a mano o usa `$nextTick` si es un componente Alpine |
| `core_notify()` no notifica nada | La función puede no existir en el entorno actual (siempre está guardada tras `function_exists`) — no es un bug del módulo |

---

## 14. Versión actual
- Módulo: `proveedores` v2.2.0
- Tablas: 31 (prefijo `prov_`)
- Views: 10
- Actions: 67
- Mounts: 4
- Hooks: 2
- Public endpoints: 1

## Adopción UIX

### Pasada vigente — 2026-09-24: perfil

`views/perfil.php` adopta las primitivas `CoreForm`/`CoreChoice`/`CoreSelect`,
`CoreButton` y `CoreFilePond` en sus nueve pestañas y en controles dinámicos de
campos personalizados. El upload mantiene `archivo`, la acción existente,
`multipart/form-data`, límite de 20 MB y los formatos que valida el servidor;
CoreFilePond se monta por el runtime común en `DOMContentLoaded` y
`htmx:afterSwap`. `tests/proveedores_perfil_uix_render_test.php` comprueba el
HTML renderizado, nombres y accesibilidad de controles, permisos/acciones y
semántica HTMX. La auditoría estricta ya no detecta campos ni botones manuales
en esta vista. Los overlays de email, edición de contacto y carga documental
usan Modal CorePines; pruebas de runtime cubren apertura, foco, cierre y ciclo
HTMX. La carga conserva el nodo FilePond y multipart. Los overlays de
historial/actualización de precio del perfil también usan CorePines. El
historial del perfil compone DOM con `textContent`, codifica el JSON embebido y
serializa argumentos inline; runtime JSDOM con fixtures hostiles cubre los
diálogos y la preservación de acción/refresco. `views/productos.php` también
codifica su JSON embebido, renderiza el historial con nodos/textContent, usa
acentos semánticos Theme V2 para la variación y CorePines para historial y
actualización; runtime JSDOM verifica seguridad,
foco, Escape, beforeSwap y reapertura post-HTMX. Siguen por clasificar insignias,
estados de catálogo, colores de dominio y pestaña seleccionada.

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 169 controles de vistas y en los kits compartidos (migración del 2026-09-11); el resto (129 controles con clase condicional o propia del módulo) es legacy bajo el trinquete de `scripts/module_ui_primitives_baseline.json`: no aumentar.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays y confirmaciones: CorePines adoptado en los flujos de perfil y de
  historial/precio del catálogo; compatible en los demás modales HTMX-safe del
  módulo. No se usa `window.confirm()` (modal `nxConfirm()` con promesa).
- Estados e insignias: compatible con Theme V2 (tonos por clase propia).
- Excepciones: gráficas (ECharts vía `CRMECharts`), arrastrar y soltar, `public/*.php` (documento HTML propio fuera del shell staff).

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **13 `<script>` inline marcados con `data-fragment-script`** (patrón HTMX-safe de STACK_CORE_UI.md) en `views/` y `mounts/`.
- **Sin `window.confirm()`:** las confirmaciones pasan por `nxConfirm()` (modal `role="alertdialog"` con promesa, foco atrapado, Escape cancela) en `views/panel.php`, `views/productos.php`, `includes/ui_toolbar.php`. Los manejadores delegados usan el patrón «confirmar y reproducir el clic» (`dataset.nxConfirmed`) para no reescribir su lógica.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 169 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **129** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php proveedores`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php proveedores`.
