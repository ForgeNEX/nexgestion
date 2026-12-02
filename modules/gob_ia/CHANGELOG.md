# Changelog · gob_ia




## Sin cambio de versión — 2026-09-21 · Paneles: cambios en cola

- Añadir/mover/quitar widgets va en cola: cada cambio parte del panel ya
  repintado. Con clics rápidos, antes solo se guardaba el último widget y se
  lanzaban recargas simultáneas de `#main-content` (swapError «insertBefore»).

## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 22 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **15** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 15 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **11** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Hooks IA (`hooks/ai_customer_block.php`): el callable acepta además `$collector` y registra el bloque con `addBlock()` cuando el core lo pasa; conserva el retorno de texto plano.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.0.1 — 2026-07-30

- El hook de contexto IA adopta el contrato `anchor` y la ruta relativa a `hooks/`, compatible con promoción ZIP.

## 1.0.0 — 2026-07-24

- Primera versión: troceo del dominio IA/Analítica del monolito CORECONS.
- 1 vista (4 pestañas), 10 acciones, 4 tablas propias.
- Motor de riesgos con degradación total sin gob_obras; hook ai.context.customer.
