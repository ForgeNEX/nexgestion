# Changelog · gob_reservas




## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 0 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **1** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 30 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **1** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Enlace cruzado a la ficha 360° actualizado al id nuevo `gobcl_cliente_detalle` (ver `gob_clientes360`).
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.1.0 — 2026-07-27

- **Contrato vs. confirmación desacoplados de verdad**: `gobr_preventa_contrato.php`
  ya solo generaba el PDF y marcaba `contrato_generado=1` (no tocaba `estado`);
  se documenta la decisión en el propio fichero para que quede explícita y no
  se reintroduzca el acoplamiento. La numeración PV-000X usa el id de la
  reserva, no un contador ligado a la confirmación, así que no hay nada que
  reasignar. Botones de fila ahora dejan claro en el `title` que son pasos
  independientes.
- **Plantilla de contrato editable**: nueva clave de ajuste
  `gob_plantilla_contrato_preventa` (acción `gobr_preventa_plantilla_save`,
  helpers `gobr_plantilla_contrato_get/render` en `lib.php`) para el bloque
  «1 · Objeto de la reserva», con placeholders `{{cliente}}`, `{{empresa}}`,
  `{{importe}}`, `{{fecha}}`, `{{proyecto}}` sustituidos por datos reales al
  generar el PDF. Editable desde un modal «Plantilla de contrato» en la propia
  vista de Preventas (las condiciones comerciales generales y el aviso legal
  ya eran ajustes editables en gob_base > Configuración > Datos de empresa).
- **Integración real con Seguimientos**: el desplegable «Oportunidad ligada»
  ahora consulta `gob_oportunidades` con JOIN a `clients` (nombre + importe
  estimado en la etiqueta), excluye las perdidas y prioriza las abiertas;
  filtro en cliente (JS `gobrPvFilterOpp`) que resalta las oportunidades del
  cliente seleccionado en el modal de alta/edición.
- **Recordatorio de cobro de señal bajo demanda**: nuevo botón por fila
  (solo reservas `pendiente`) que llama a la acción
  `gobr_preventa_recordatorio.php`. Sin proveedor de email/SMS propio en la
  suite (ver `MAIL_AND_COMMUNICATIONS_CONTRACT.md`): registra el envío
  (fecha + usuario) en la tabla nueva `gob_preventa_recordatorios` y en el
  timeline 360 si está instalado, y confirma con `gobToast`.
- Tabla nueva `gob_preventa_recordatorios` (SQLite y MySQL, idempotente).

## 1.0.0 — 2026-07-24

- Primera versión del módulo Reservas y preventas de la suite NEX Obras,
  adaptado (copiar+renombrar) de la sección Preventas del monolito CORECONS
  `gestion_obras`.
- Vista `gobr_preventas` con 5 acciones `gobr_preventa_*` (save, estado,
  contrato, export, delete).
- Tabla propia `gob_preventas` (SQLite y MySQL, idempotente).
- Contrato preliminar imprimible con `gob_pdf_shell` y la marca
  `gob_empresa_*` sembrada por `gob_base` (sin inyección `brand_*`).
- Integración con degradación: Seguimientos (`gob_oportunidades` con probe,
  select «—» sin el hermano), Clientes 360° (timeline opcional y enlace 360
  con `gob_module_active`).
- Seed de preview coherente con la suite (clientes de `gob_base` vía
  `seed.cliente_*_id`; oportunidades por nombre con probe; guard `seed.gobr`).
