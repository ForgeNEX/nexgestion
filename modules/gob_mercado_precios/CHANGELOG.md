# Changelog · gob_mercado_precios

## Sin cambio de versión — 2026-09-25 · estado del estudio UIX

- El selector de estado del detalle adopta CoreField `select` compacto y conserva su `onchange`, action POST, permiso y valor enviado.
- `tools/estado_estudio_uix_contract_test.js` protege el handler, el manifest y la selección inicial.
- Audit focal 150 → 148; desvíos estrictos 1 → 0, sin rebaseline.

## Sin cambio de versión — 2026-09-25 · lista e importación de precios UIX

- Los siete controles auditados de lista/importación adoptan CoreField por variante; filtros, selección masiva, carga CSV/TXT y textarea pegado mantienen sus nombres y comportamiento.
- `tools/precios_uix_contract_test.js` protege filtros GET/HTMX, multipart, action/permiso y contrato CSV.
- Audit focal 160 → 150 (strict 8 → 1), sin rebaseline.

## Sin cambio de versión — 2026-09-25 · estudios y filtros UIX

- Los controles de tabla/filtros, modal nueva búsqueda/edición y barra masiva consumen CoreField por variante; búsqueda mantiene ancho auto, los checkboxes conservan `data-gob-check-all` / `.gob-row-check`.
- El submit adopta CoreButton primario; mantiene `:disabled="enviando"`, cursor de espera, animación y copy para búsqueda/edición. `tools/mercado_uix_contract_test.js` comprueba el factory Alpine real y que `enviando` existe antes de evaluar el binding.
- Audit focal 178 → 160 (strict 19 → 8), sin rebaseline ni cambio de rutas, permisos o payloads.

## Sin cambio de versión — 2026-09-25 · ajustes y fuentes UIX

- Los 13 controles de `views/fuentes.php` adoptan CoreField según tipo: texto/password, select, textarea y choice. Se corrige además «Usar IA», que tenía variante select aunque era checkbox.
- `tools/fuentes_uix_contract_test.js` verifica names, bindings, acciones/permiso POST del manifest y el contrato HTMX; no se altera el diagnóstico ni sus respuestas.
- Audit focal 193 → 178 (estrictos 32 → 19), sin rebaseline ni cambios de rutas o payload.

## Sin cambio de versión — 2026-09-25 · formulario compartido de precio UIX

- Los 17 campos del modal compartido consumen CoreField (`text`, `textarea`, `select`, `choice`); Cancelar/Guardar usan CoreButton secundario/primario compacto.
- `tools/precio_form_uix_contract_test.js` renderiza los dos contextos reales del partial y protege campos, names, bindings, targets HTMX y actions del manifest.
- El audit focal baja de 219 a 193 (estrictos: 50 → 32), sin rebaseline ni cambios de rutas, permisos o payload.





## Sin cambio de versión — 2026-09-21 · «Buscar en internet» sin salir del módulo

- El formulario de nueva búsqueda/edición se envía por `gobPost` (JSON) en vez
  del re-render del core, que acababa en el Dashboard. Muestra «Buscando en
  internet…» con el botón bloqueado y al terminar abre la ficha del estudio
  creado (también si la búsqueda falla: el estudio queda guardado para reintentar).

## Sin cambio de versión — 2026-09-21 · Alpine en fragmentos HTMX

- Las vistas con `x-data="<fn>()"` llaman ahora a `gobAlpine('<fn>')` al final de
  su script: el shell ejecuta los `data-fragment-script` después de insertar el
  fragmento, así que Alpine evaluaba el `x-data` antes de que existiera la
  fábrica (`ReferenceError: <fn> is not defined` + cascada de `form`,
  `formOpen`…) y montaba el componente con datos vacíos. Detalle y motor del
  arreglo en `gob_base` (`gob_shared_js`, GOB_JS 1.2.5).
- Vistas tocadas: mercado, precios, fuentes, estudio_detalle.

## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 27 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **56** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel: 11 controles de `views/` y `mounts/` migrados** a `ui_field_classes()` / `ui_button_classes()` / `ui_field_label_classes()` (cadenas de clases exactas → primitiva; la geometría —`mt-1`, `flex-1`, `hidden`— se queda en el marcado). Quedan **51** controles con piel a mano (tipos y variantes no mapeables mecánicamente): deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes, y declaración de adopción UIX por familia.

## 1.0.0 — 2026-08-14

Primera versión del módulo de estudios de precios de mercado (módulo 12 de la suite NEX Obras).

### Estudios de precios
- Nueva búsqueda por concepto, unidad, municipio, provincia y tipo de obra: crea el estudio y trae
  los resultados de internet en un solo paso.
- La consulta exacta que se lanza al buscador queda guardada y es editable (auditable).
- Relanzar una búsqueda añade **solo las páginas nuevas**: repetirla meses después no duplica nada,
  permitiendo ver la evolución de precios de una zona.
- Estados de estudio (borrador, buscando, en revisión, cerrado, archivado) y acciones masivas.
- Informe imprimible por estudio con la consulta, las fuentes consultadas y los precios obtenidos,
  como justificación documental del precio llevado a un presupuesto.

### Búsqueda en internet y captura
- Buscador por defecto **DuckDuckGo, sin clave ni contratación**. Alternativas configurables con
  clave propia: Brave Search API y Serper.dev.
- Captura de cada página: descarga el HTML real y guarda su texto limpio, que es la única materia
  prima de la extracción.
- Sin salida a internet o con el buscador caído, el módulo informa del motivo concreto y conserva el
  estudio para reintentarlo o rellenarlo a mano. No fabrica resultados.

### Extracción de precios
- Con IA: estructura el texto **ya descargado** de la página. Tiene prohibido aportar precios de su
  propio conocimiento; si el texto no trae cifras, devuelve lista vacía.
- Sin IA: extractor propio de patrones «importe €/unidad» que emite **un registro por importe
  encontrado, con su contexto**, en vez de promediar partidas distintas. Se marca `heuristico` y
  fiabilidad baja: la cifra es real, su atribución a una partida no está garantizada.
- Parseo correcto de importes españoles, incluido el separador de miles (`2.500,75` → 2500,75 €).

### Lista de precios acumulada
- Vista de todos los precios recogidos, filtrable por concepto, unidad, ubicación y fiabilidad.
- Resumen consolidado por concepto + unidad + ubicación con el número de fuentes que lo respaldan.
- Alta manual, importación por CSV o pegado (tarifas de proveedor) y exportación a Excel/PDF con la
  URL de origen de cada precio.
- Marcado de verificación por persona y reetiquetado masivo de fiabilidad.

### Puente con Presupuestos IA
- Promoción de un precio al **Banco de precios** (`gob_precios`), 4ª fuente de la cascada del motor.
- Código estable `MP-<UNIDAD>-<hash>`: repromocionar actualiza en lugar de duplicar, y el cambio de
  importe queda registrado en el histórico del banco con origen `mercado`.
- Sin el módulo Presupuestos IA instalado, todo lo demás sigue funcionando y se avisa de forma
  explícita en vez de fallar.

### Fuentes y diagnóstico
- Catálogo de dominios con fiabilidad, que heredan los precios extraídos de ellos. Vienen de serie
  los bancos de referencia del sector español (CYPE, ITeC, PREOC, Junta de Andalucía) y los portales
  de reformas. Los dominios nuevos se autorregistran con fiabilidad media.
- **Diagnóstico** que comprueba en vivo salida a internet, buscador, motor de IA y conexión con el
  Banco de precios, y dice cuál de las cuatro piezas falla.

### Otros
- Guía «Guía de esta sección» en las cuatro vistas, siguiendo el patrón de la suite.
- Catálogos configurables por empresa registrados en `gob_base` (unidades, estados de estudio,
  estados de fuente, tipos de fuente).
- Verificado contra SQLite y MariaDB real: 9 renders de vista y 22 acciones sin un solo error SQL.
