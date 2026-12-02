# Changelog · gob_compras

## Sin cambio de versión — 2026-09-25 · normalización UIX de tarifas

- `views/tarifas.php` adopta primitivas Core de campo/botón y CoreSelect nativo/Pines; `.ver`, `.editar`, `.eliminar`, `.exportar` y `.bulk` gobiernan la visibilidad de sus controles conforme a los guards existentes.
- Añadido `tools/tarifas_uix_contract_test.php` para render SQLite, permisos, primitivas y preservación de acciones/payloads/HTMX. Hallazgos agregados del auditor: 313 → 278, sin rebaseline.
- Manifest, handlers, rutas y payloads sin cambios. Pendiente resolver la discrepancia de `gobk_tarifas.crear` frente a la única action de guardado protegida por `.editar`; requiere diseño de permiso global o separación de actions.




## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 92 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **36** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 82 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **21** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.2.0 — 2026-07-28

- Nuevo (Comparador de precios): **gráfico de evolución del precio por
  proveedor** del material seleccionado, debajo de la tabla comparativa. Antes
  solo se veía el precio puntual vigente. Reutiliza el histórico que ya
  escriben `gobk_tarifa_save`, `gobk_tarifa_bulk` y `gobk_tarifa_import`
  (`gob_tarifa_historial`) — **no se ha creado ninguna tabla nueva**. Cada
  serie es un proveedor; los puntos son los cambios de precio registrados más
  el precio vigente de la tarifa (que aún no está en el histórico), y el
  primer punto usa el `precio_anterior` del cambio más antiguo para ver de
  dónde venía. Serie escalonada (`step: end`): entre cambios el precio se
  mantiene, que es como se comporta una tarifa. Mismo mecanismo de gráficos
  que el resto de la suite (`data-crm-chart="echarts"` + `data-chart-config`
  en JSON, sin librerías nuevas) y misma paleta/orden de colores que el
  ranking de la tabla. Si solo se conoce un precio por proveedor se muestra un
  aviso explicando que aparecerá en cuanto se actualice una tarifa.

## 1.1.0 — 2026-07-27

- Nuevo: **evaluaciones de proveedor** (`gob_proveedor_evaluaciones`: puntualidad,
  calidad, precio 1-5 + comentario + usuario + fecha) con histórico visible en
  la nueva pestaña «Evaluaciones» de la ficha del proveedor. La media de
  puntualidad/calidad del histórico se recalcula en `gob_proveedores` tras
  cada evaluación, manteniendo en sincronía la puntuación del listado, el
  Comparador de precios y el motor de presupuestos. Acción `gobk_prov_eval_save`.
- Nuevo: visibilidad de **pedidos borrador generados desde presupuestos
  aceptados** (`gob_pedidos.origen = 'presupuesto'`, ya existente pero
  mezclado sin distinción): aviso y KPI «Pedidos borrador (auto)» en el
  listado y en la ficha de proveedor, badge por fila, columna «Origen» y
  resaltado en la pestaña Pedidos de la ficha, y nuevo filtro `origen` en el
  listado de Pedidos de compra.
- Nuevo: catálogo `gobk_condiciones_pago()` (ya usado en Facturas de
  proveedor) ofrecido como sugerencias (`<datalist>`) en el campo libre
  «Condiciones de pago» de Proveedores.
- Nuevo (Tarifas): **importación CSV masiva** (`código;precio;proveedor`,
  UPSERT con historial y alerta de subida >5%, acción `gobk_tarifa_import`) y
  **selección múltiple + incremento %/fijo** sobre las tarifas marcadas
  (acción `gobk_tarifa_bulk`, mismo patrón de selección que Proveedores).
- Nuevo (Tarifas): botón **«Comparar con banco de precios»** bajo demanda
  (`?comparar=1`, nunca automático) que resalta las tarifas cuya desviación
  frente al Banco de precios de `gob_presupuestos` (`gob_precios`, match por
  código) supera `gob_setting_get('gob_umbral_desviacion', 10)`. Degrada con
  aviso si el módulo Presupuestos o su banco de precios no están disponibles.
  No sustituye al Comparador de precios (`gobk_comparador`), que compara
  proveedores propios entre sí (score ponderado) y no tenía relación con el
  banco de precios de mercado.
- Tabla nueva: `gob_proveedor_evaluaciones` (instalador SQLite/MySQL +
  auto-creación idempotente para instalaciones ya existentes, mismo patrón
  que `gob_categorias_material`).

## 1.0.1 — 2026-07-27

- Fix (crítico, producción): «Personalizar listas» (Configuración → Catálogos y
  listas de estados de proveedor/pedido) y las anclas de detalle de Proveedores,
  Tarifas, Pedidos y Facturas de proveedor dejaban `router.php` en el `href` →
  en producción (shell con hx-boost) cualquier navegación real fuera de un clic
  htmx normal (recarga, volver, pestaña nueva) sacaba al usuario al Panel. Ahora
  usan `gob_nav_attrs()` de gob_base 1.1.2: `href="admin.php?…"` navegable +
  fragmento htmx sobre `router.php`. El sidebar del módulo también apuntaba a
  `router.php`; corregido igual.
- Fix: el formulario "Añadir valor nuevo" de Catálogos y listas para los
  catálogos de este módulo (Estados de proveedor, Estados de pedido, Oficios)
  daba 404 «Guardar» — bug de gob_base 1.1.1, corregido allí (`gob_submit()`).
- Fix: el selector de material del Comparador de precios (form GET con
  `hx-push-url="true"`) empujaba también `router.php` al historial; se
  soluciona vía el nuevo interceptor `htmx:beforeHistoryUpdate` de gob_base 1.1.2.
- Fix: el email del modal de proveedor (alta/edición) no mostraba ningún aviso
  con un formato inválido; ahora usa la validación de email del JS compartido
  (`novalidate` + mensaje propio «Formato de email no válido»).
- UX: el buscador (`q`) y el select de estado de Proveedores, Tarifas, Pedidos y
  Facturas de proveedor quedan sincronizados con el filtro realmente aplicado
  tras recargar su región (`data-gob-filters`), evitando el desfase reportado al
  pasar directamente de "Todos" a "Activo".

## 1.0.0 — 2026-07-24

- Primera versión: troceo del dominio Compras del monolito CORECONS (gestion_obras intacto).
- 7 vistas, 23 acciones, 7 tablas propias; máquina de estados de pedidos con anti doble
  imputación conservada.
- Facturas de proveedor sobre gob_facturas (Finanzas) con degradación completa si falta.
- Seed con 3 proveedores, 4 materiales con tarifas dobles (comparador vivo) y pedido enviado.
