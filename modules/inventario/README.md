# Módulo: Inventario v1.2.0

## Novedades v1.2.0
- ÚNICA implementación de inventario de la plataforma (el submódulo embebido de Proveedores fue eliminado; sus URLs antiguas redirigen solo si este módulo está ACTIVO).
- La factura y el ciclo de vida del pedido se gestionan EXCLUSIVAMENTE en Proveedores → Pedidos: se eliminaron `actions/pedido_factura_update.php`, `hooks/pedido_factura_columna.php` y `hooks/pedido_recibido_btn.php` (la recepción del pedido es el único camino que aumenta stock, de forma idempotente).
- Crear pedido desde alerta agrupa en UN borrador todos los productos en alerta del mismo proveedor (regla mín/máx: reponer hasta stock máximo) con enlace bidireccional alerta ↔ pedido.
- Numeración de pedidos por el mecanismo único compartido de Proveedores (`prov_generar_numero_pedido`), portable MySQL/SQLite.
- Barra unificada en todas las listas (búsqueda en tiempo real + Filtros colapsables con chips y filtros guardados + Exportar CSV/Excel/PDF) y etiquetas transversales de producto.
- El esquema se crea/migra SOLO en install/migrate (`inv_ensure_schema()` queda como no-op deprecated; las pantallas no auto-reparan).


Gestión completa de inventario para NEXGESTION CRM. Control de stock en tiempo real, escáner de códigos de barras, alertas automáticas de reposición, historial inmutable de movimientos y sugerencias de compra con IA.

## Novedades v1.1.0

**Escáner**
- **Guardado automático al escanear**: con el toggle "⚡ Guardado automático" activo, cada lectura (lector USB/BT o cámara) registra el movimiento al instante con la cantidad por lectura configurada, actualiza el stock y dispara/resuelve alertas. Preferencia persistida en `localStorage`.
- **Deshacer último**: botón que revierte el último movimiento de escaneo registrando el movimiento inverso (el historial sigue siendo inmutable).
- Feedback sonoro + **vibración** en móvil para lectura correcta/errónea/registro.
- ZXing se carga desde `assets/vendor/zxing/` con **fallback automático a CDN** (jsDelivr → unpkg).
- Chip de "último movimiento" con stock resultante en vivo y panel de sesión actualizado sin recargar.

**Correcciones**
- Todo el JS de las vistas usa ahora **delegación de eventos en `document`**: los botones y formularios siguen funcionando tras cada swap de HTMX (antes quedaban muertos tras la primera navegación).
- Acciones que el frontend consume con `fetch()` devuelven JSON puro (se eliminó el `return [...]` tras `echo` en `scan_lookup`, `ping` y `ai_sugerencia_generar`, que corrompía la respuesta).
- **Salidas de stock atómicas**: `UPDATE ... WHERE stock_actual >= ?` elimina la condición de carrera que permitía vender dos veces el mismo stock (`stock_salida`, `scan_movimiento`).
- Los ajustes de inventario guardan la **diferencia con signo** (antes `abs()` perdía la dirección).
- Números de pedido secuenciales `PED-YYYY-NNNNN` con comprobación de colisión (`inv_generar_numero_pedido()` en `includes/alert_helper.php`), en lugar de microtime con riesgo de colisión.
- `GROUP_CONCAT(CAST(... AS CHAR))` → `GROUP_CONCAT(...)` (rompía en SQLite).
- Alias de tabla ausente en la consulta de alertas de `analisis.php`; error fatal de precedencia (`'(' . $a+$b`) en `resumen.php`; literales SQL con comillas dobles normalizados a simples.
- `public/status.php` y `ai_sugerencia_generar.php` resuelven sus rutas (`db.php`, `src/AI/AIEngine.php`) en varias profundidades de instalación.
- `pedido_factura_update` comprueba existencia del pedido (en MySQL `rowCount()=0` cuando los valores no cambian).

**Convivencia con el submódulo de inventario legacy de `proveedores`**
- El módulo `proveedores` v1.2 incluye un submódulo de inventario antiguo que usa las mismas tablas `inv_*` con columnas divergentes (`stock_anterior`/`stock_resultado`/`usuario_id`/`activa`/`stock_al_disparar`/`created_by`). Esa mezcla provocaba errores 500 (p. ej. `view=proveedores_inventario&tab=historial`).
- `inv_ensure_schema()` (en `includes/alert_helper.php`, invocada por todas las vistas) añade las columnas canónicas a tablas creadas por el legacy y **copia el histórico** (`stock_resultado→stock_resultante`, `usuario_id→user_id`, `activa→activo`, `stock_al_disparar→stock_en_alerta`, `created_by→user_id`, `created_at→generada_at`). Idempotente, MySQL y SQLite.
- Las vistas legacy `proveedores_inventario` y `proveedores_inv_escanear` detectan este módulo y **redirigen a la vista equivalente** (mapeando `tab=` y `modo=`), de forma que solo hay una interfaz de inventario operando sobre los datos. Si el módulo no está instalado, el submódulo legacy sigue funcionando como antes.
- Los helpers se declaran con guard `function_exists` para no chocar con los homónimos del legacy.

## Dependencias

- `crm_core` (requerido)
- `proveedores` v1.1.0+ (requerido — acceso de lectura a sus tablas)
- `facturacion` (sugerido — integración futura)

---

## Mapa de archivos

```
inventario/
├── manifest.json               # Manifiesto del módulo
├── README.md                   # Este archivo
├── db/
│   ├── install.mysql.sql       # Instalación MySQL (idempotente)
│   ├── install.sqlite.sql      # Instalación SQLite (idempotente)
│   ├── migrate.mysql.sql       # Migración: añade 3 cols a prov_pedidos
│   ├── migrate.sqlite.sql      # Migración SQLite (comentada, ver nota)
│   ├── uninstall.mysql.sql     # Desinstalación MySQL
│   └── uninstall.sqlite.sql    # Desinstalación SQLite
├── includes/
│   └── alert_helper.php        # Función inv_check_y_disparar_alerta() e inv_get_config()
├── views/
│   ├── panel.php               # Panel principal: KPIs, tabla stock, modals entrada/salida/ajuste
│   ├── resumen.php             # Resumen: KPIs, charts, pedidos+facturas, impacto precios, IA
│   ├── escanear.php            # Escáner: USB/BT, cámara (ZXing), manual
│   ├── alertas.php             # Alertas activas y resueltas
│   ├── historial.php           # Historial de movimientos (inmutable)
│   ├── analisis.php            # Análisis con charts y exportación
│   ├── ajustes.php             # Configuración: general, ubicaciones, alertas, info facturas
│   └── admin.php               # Panel de administración
├── actions/
│   ├── stock_entrada.php       # POST: registrar entrada de stock
│   ├── stock_salida.php        # POST: registrar salida de stock
│   ├── stock_ajuste.php        # POST: ajuste de inventario a valor absoluto
│   ├── stock_minimos_save.php  # POST: guardar mínimo/máximo/proveedor habitual
│   ├── scan_lookup.php         # GET:  buscar producto por código de barras
│   ├── scan_movimiento.php     # POST: registrar movimiento desde escáner
│   ├── alerta_crear_pedido.php # POST: crear pedido borrador desde alerta
│   ├── alerta_resolver.php     # POST: marcar alerta como resuelta
│   ├── pedido_factura_update.php # POST: actualizar factura_estado + factura_ref
│   ├── ai_sugerencia_generar.php # POST: llamar IA y generar sugerencia de compra
│   ├── ai_sugerencia_ejecutar.php # POST: crear pedidos desde sugerencia IA
│   ├── ai_sugerencia_descartar.php # POST: descartar sugerencia IA
│   ├── historial_export.php    # POST: exportar historial a CSV
│   ├── analisis_export.php     # POST: exportar análisis a CSV
│   ├── ajustes_save.php        # POST: guardar configuración general y alertas
│   ├── ubicacion_save.php      # POST: crear/editar ubicación
│   ├── ubicacion_delete.php    # POST: eliminar ubicación
│   └── ping.php                # GET:  health check JSON
├── hooks/
│   ├── stock_columna.php           # Columna "Stock" en tabla de productos proveedores
│   ├── stock_perfil_proveedor.php  # Stock en pestaña Productos del perfil de proveedor
│   ├── pedido_recibido_btn.php     # Botón "Actualizar stock" en pedidos recibidos
│   ├── historial_precios_impacto.php # Mini-tabla impacto precios en detalle de producto
│   └── pedido_factura_columna.php  # Columna "Factura" en tabla de pedidos
├── mounts/
│   ├── sidebar_link.php        # Enlace sidebar con badge de alertas
│   ├── dashboard_widget.php    # Widget KPI en dashboard
│   ├── config_button.php       # Botón en Admin > Módulos
│   └── topbar_alerts.php       # Icono topbar con contador de alertas
└── public/
    └── status.php              # GET: endpoint JSON público de estado
```

---

## Modelo de datos

### Tablas nuevas (prefijo `inv_`)

| Tabla | Descripción |
|-------|-------------|
| `inv_ubicaciones` | Ubicaciones de almacén. Seed: "Almacén principal" (id=1) |
| `inv_stock` | Stock actual por producto (UNIQUE por producto_id) |
| `inv_movimientos` | Historial inmutable de movimientos (solo INSERT) |
| `inv_alertas` | Alertas de stock bajo mínimo / agotado |
| `inv_ai_sugerencias` | Sugerencias de compra generadas por IA |
| `inv_module_settings` | Configuración clave/valor del módulo |

### Campos añadidos a `prov_pedidos` (reversibles)

| Campo | Tipo | Descripción |
|-------|------|-------------|
| `factura_ref` | VARCHAR(100) NULL | Referencia libre de la factura |
| `factura_id` | INT NULL | FK futura al módulo facturación |
| `factura_estado` | ENUM | sin_factura / factura_pendiente / factura_recibida / conciliada |

---

## Permisos

| Permiso | Acceso |
|---------|--------|
| `inventario_panel.ver` | Ver panel, ping |
| `inventario_panel.editar` | Entrada, salida, ajuste de stock |
| `inventario_panel.gestionar` | Configurar mínimos |
| `inventario_resumen.ver` | Ver resumen, generar sugerencia IA |
| `inventario_resumen.editar` | Actualizar facturas, ejecutar/descartar sugerencia IA |
| `inventario_escanear.ver` | Usar escáner (lookup) |
| `inventario_escanear.editar` | Registrar movimientos desde escáner |
| `inventario_alertas.ver` | Ver alertas |
| `inventario_alertas.gestionar` | Crear pedidos y resolver alertas |
| `inventario_historial.ver` | Ver historial |
| `inventario_historial.exportar` | Exportar historial CSV |
| `inventario_analisis.ver` | Ver análisis |
| `inventario_analisis.exportar` | Exportar análisis CSV |
| `inventario_ajustes.gestionar` | Configurar ajustes, ubicaciones |
| `inventario_admin.ver` | Ver panel de admin |

**Reglas de acceso:**
- Administrador: acceso total
- Empleado con permiso `inventario`: panel, resumen (lectura), escáner, historial, alertas (lectura)
- Sin permiso: módulo invisible

---

## Integración de facturas

**Estado actual:** campos `factura_*` en `prov_pedidos`, gestionados manualmente.

**Cuando se instale el módulo `facturacion`:**
1. Crea tabla `fact_facturas_proveedor` con FK `pedido_id → prov_pedidos.id`
2. Actualiza `prov_pedidos.factura_id` con IDs de las facturas
3. Marca `factura_estado = 'conciliada'` al completar la conciliación 3-way
4. **Este módulo no requiere cambios** — ya lee `factura_id` y `factura_estado` correctamente

---

## Configuración de IA

El asistente de sugerencias de compra usa la API de DeepSeek (mismo patrón que el módulo `proposals`).

**Variable de entorno requerida:**
```
DEEPSEEK_API_KEY=sk-...
```

Sin esta clave, el botón "Generar análisis" muestra un error descriptivo y no falla silenciosamente.

---

## Checklist de pruebas

- [ ] Instalación: ejecutar `db/install.mysql.sql` sin errores
- [ ] Migración: ejecutar `db/migrate.mysql.sql` sobre instalación con proveedores v1.0.0
- [ ] Panel: KPIs cargan correctamente (sin stock previo → 0 referencias)
- [ ] Entrada de stock: modal abre, envía POST, stock se actualiza, movimiento registrado
- [ ] Salida de stock: stock insuficiente devuelve error descriptivo
- [ ] Ajuste: stock se establece al valor indicado, diferencia registrada
- [ ] Configurar mínimos: mínimo/máximo/proveedor habitual guardados
- [ ] Alerta: al rebajar stock bajo mínimo, `inv_alertas` recibe registro
- [ ] Auto-resolución: al subir stock sobre mínimo, alerta se marca resuelta
- [ ] Escáner USB: campo autofocused, Enter dispara lookup
- [ ] Escáner manual: búsqueda por código funciona
- [ ] scan_lookup: producto no existente devuelve `{'ok':false,'error':'...'}`
- [ ] Alerta → Crear pedido: crea borrador en `prov_pedidos` + línea en `prov_pedido_lineas`
- [ ] Alerta → Resolver: `resuelta = 1`
- [ ] Factura update: `factura_estado` y `factura_ref` se actualizan en `prov_pedidos`
- [ ] IA: con DEEPSEEK_API_KEY válida, genera JSON con esquema correcto
- [ ] IA ejecutar: crea pedidos borrador por proveedor, guarda en `inv_ai_sugerencias`
- [ ] Historial export: descarga CSV UTF-8 con BOM
- [ ] Análisis: charts renderizan con datos (requiere movimientos previos)
- [ ] Ajustes: configuración persiste tras guardar
- [ ] Ubicaciones CRUD: crear, editar, bloquear borrado con stock asignado
- [ ] Hooks: columna stock visible en proveedores_productos (requiere datos en inv_stock)
- [ ] Public endpoint: `GET inventario/status` devuelve JSON válido
- [ ] Desinstalación: `db/uninstall.mysql.sql` elimina solo tablas `inv_*` y las 3 columnas

---

## Comandos de validación

```bash
# Lint PHP (desde raíz del proyecto)
find modules/inventario -name "*.php" -exec php -l {} \; | grep -v "No syntax errors"

# Validar manifest
php scripts/validate_module_manifests.php 2>/dev/null || echo "Script no disponible"

# Verificar estructura
ls modules/inventario/{db,views,actions,hooks,mounts,public,includes}/

# Test endpoint público (si el servidor está corriendo)
curl -s http://localhost/inventario/status | python3 -m json.tool
```

---

## Archivos creados

| Archivo | Tipo | Descripción |
|---------|------|-------------|
| `manifest.json` | Config | Manifiesto del módulo |
| `README.md` | Doc | Este archivo |
| `db/install.mysql.sql` | SQL | Instalación MySQL |
| `db/install.sqlite.sql` | SQL | Instalación SQLite |
| `db/migrate.mysql.sql` | SQL | Migración MySQL |
| `db/migrate.sqlite.sql` | SQL | Migración SQLite (comentada) |
| `db/uninstall.mysql.sql` | SQL | Desinstalación MySQL |
| `db/uninstall.sqlite.sql` | SQL | Desinstalación SQLite |
| `includes/alert_helper.php` | PHP | Helper inv_check_y_disparar_alerta() |
| `views/panel.php` | PHP | Vista principal con KPIs y tabla |
| `views/resumen.php` | PHP | Resumen con charts y asistente IA |
| `views/escanear.php` | PHP | Escáner de códigos de barras |
| `views/alertas.php` | PHP | Gestión de alertas de stock |
| `views/historial.php` | PHP | Historial inmutable de movimientos |
| `views/analisis.php` | PHP | Análisis con charts exportables |
| `views/ajustes.php` | PHP | Configuración del módulo |
| `views/admin.php` | PHP | Panel de administración |
| `actions/stock_entrada.php` | PHP | Acción: entrada de stock |
| `actions/stock_salida.php` | PHP | Acción: salida de stock |
| `actions/stock_ajuste.php` | PHP | Acción: ajuste de inventario |
| `actions/stock_minimos_save.php` | PHP | Acción: configurar mínimos |
| `actions/scan_lookup.php` | PHP | Acción: búsqueda por código |
| `actions/scan_movimiento.php` | PHP | Acción: movimiento desde escáner |
| `actions/alerta_crear_pedido.php` | PHP | Acción: crear pedido de reposición |
| `actions/alerta_resolver.php` | PHP | Acción: resolver alerta |
| `actions/pedido_factura_update.php` | PHP | Acción: actualizar estado factura |
| `actions/ai_sugerencia_generar.php` | PHP | Acción: generar sugerencia IA |
| `actions/ai_sugerencia_ejecutar.php` | PHP | Acción: ejecutar sugerencia IA |
| `actions/ai_sugerencia_descartar.php` | PHP | Acción: descartar sugerencia IA |
| `actions/historial_export.php` | PHP | Acción: exportar historial CSV |
| `actions/analisis_export.php` | PHP | Acción: exportar análisis CSV |
| `actions/ajustes_save.php` | PHP | Acción: guardar ajustes |
| `actions/ubicacion_save.php` | PHP | Acción: crear/editar ubicación |
| `actions/ubicacion_delete.php` | PHP | Acción: eliminar ubicación |
| `actions/ping.php` | PHP | Acción: health check |
| `hooks/stock_columna.php` | PHP | Hook: columna stock en productos |
| `hooks/stock_perfil_proveedor.php` | PHP | Hook: stock en perfil proveedor |
| `hooks/pedido_recibido_btn.php` | PHP | Hook: botón actualizar stock |
| `hooks/historial_precios_impacto.php` | PHP | Hook: impacto precios |
| `hooks/pedido_factura_columna.php` | PHP | Hook: columna factura en pedidos |
| `mounts/sidebar_link.php` | PHP | Mount: enlace sidebar |
| `mounts/dashboard_widget.php` | PHP | Mount: widget dashboard |
| `mounts/config_button.php` | PHP | Mount: botón admin settings |
| `mounts/topbar_alerts.php` | PHP | Mount: icono topbar alertas |
| `public/status.php` | PHP | Endpoint público JSON |

**Total: 45 archivos**

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adoptadas en 49 controles de vistas y kits compartidos en 2026-09-11; `views/escanear.php` completa su migración en 2026-09-25. El resto del módulo permanece legacy bajo el trinquete de `scripts/module_ui_primitives_baseline.json`: no aumentar.
- Selectores: compatible — `<select>` nativo con clases del shell.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()` (modal `nxConfirm()` con promesa).
- Estados e insignias: compatible con Theme V2 (tonos por clase propia).
- Excepciones: gráficas (ECharts vía `CRMECharts`), `public/*.php` (documento HTML propio fuera del shell staff).

Actualización 2026-09-25: `views/escanear.php` adopta CoreForm/CoreButton,
CoreBadge/CoreStates, CoreSelectable, CorePines Modal y listeners locales por raíz. El permiso exacto
`inventario_escanear.editar` habilita movimientos y alta rápida; `.ver`
conserva búsqueda y consulta de stock sin controles de escritura. El detalle de
la migración y su regresión está en `CHANGELOG.md` y
`tests/inventario_escanear_contract_test.php`.

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **Sin `window.confirm()`:** las confirmaciones pasan por `nxConfirm()` (modal `role="alertdialog"` con promesa, foco atrapado, Escape cancela) en `views/resumen.php`. Los manejadores delegados usan el patrón «confirmar y reproducir el clic» (`dataset.nxConfirmed`) para no reescribir su lógica.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 49 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **72** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Guard con degradación controlada fuera del core:** si no existen `<raíz>/db.php` ni `auth.php` (harness de preview) solo valida el método HTTP; en producción el bloque no se ejecuta.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php inventario`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php inventario`.
