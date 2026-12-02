# Bitácora · gob_mercado_precios

## Continuidad 2026-09-25 — detalle de estudio

- El selector `Estado` en `views/estudio_detalle.php` usa CoreField `select`; conserva el `onchange` y el POST `gobm_est_estado_detalle` con permiso `.editar`.
- `tools/estado_estudio_uix_contract_test.js` protege el handler y el manifest. Audit focal 150 → 148; estricto 1 → 0, sin rebaseline.

## Continuidad 2026-09-25 — lista/importación de precios

- Los siete hallazgos de `views/precios.php` adoptan CoreField en filtros y controles de importación. Los checks preservan atributos del bulk controller y el file input sigue limitado a CSV/TXT; el textarea existente permanece mono.
- `tools/precios_uix_contract_test.js` comprueba filtros, HX-target/swap, multipart y action/permiso. Audit focal 160 → 150 (strict 8 → 1), sin rebaseline.

Siguiente paso exacto: reauditar ranking global, cruzar deuda con `git status` y escoger un módulo externo limpio. Candidato pequeño ya observado: `gob_clientes360` (2 campos y 1 botón estrictos); confirmar docs/manifest/callers antes de editar. Excluir `modules_lab/` y `docker/`, preservar cambios ajenos y no rebaselinear.

## Continuidad 2026-09-25 — estudios y filtros

- `views/mercado.php` adopta CoreField en 11 controles de búsqueda, selección masiva y modal; el estado masivo conserva `gobm-bulk-estado`. El submit usa CoreButton y retiene bloqueo, animación y copy basados en `enviando`.
- `tools/mercado_uix_contract_test.js` verifica clases, `data-gob-check-all`, `.gob-row-check`, debounce/HTMX, actions y el estado Alpine con Alpine real. Audit focal 178 → 160 (strict 19 → 8), sin rebaseline.

Siguiente paso exacto: revisar los siete controles de `views/precios.php` por tipo y comportamiento; verificar filtros, importación, edición y actions del manifest antes de aplicar CoreField. Excluir `modules_lab/` y `docker/`, preservar rutas/POST/HX y no rebaselinear.

## Continuidad 2026-09-25 — ajustes y fuentes

- `views/fuentes.php` adopta CoreField para 13 campos de settings y alta/edición; los checkbox «Borrar clave», «Usar IA» y «Fuente activa» consumen `choice`. «Usar IA» deja de declarar erróneamente la variante select.
- `tools/fuentes_uix_contract_test.js` verifica variantes, names, condiciones Alpine, actions/permiso del manifest y HX-Target/Swap. Audit focal 193 → 178 (strict 32 → 19), sin rebaseline, cambio de ruta o payload. Guard JS de módulos pasa; `validate_module_manifests.php` sigue fallando por drift ajeno en otros cuatro paquetes y 59 warnings globales.

Siguiente paso exacto: inspeccionar `views/mercado.php` y sus callers/actions del manifest para los 11 campos detectados; clasificar filtros y formularios por comportamiento antes de normalizar. Mantener `modules_lab/` y `docker/` fuera, no cambiar permisos/contratos y no rebaselinear.

## Continuidad 2026-09-25 — formulario compartido de precio

- `includes/precio_form.php`, reutilizado por `gobm_estudio_detalle` y `gobm_precios`, adopta CoreField para sus 17 campos y CoreButton para Cancelar/Guardar.
- `tools/precio_form_uix_contract_test.js` renderiza ambos contextos y comprueba controles, nombres, HTMX, actions, prellenado contextual y tipos de botones. Audit focal 219 → 193 (estrictos 50 → 32), sin rebaseline.

Siguiente paso exacto: inspeccionar `views/fuentes.php` y sus acciones del manifest/callers (13 campos auditados); separar configuración de buscador y diagnóstico para normalizar solo controles mapeables. Excluir `modules_lab/` y `docker/`, mantener intactos los contratos de action/HTMX y no rebaselinear.



## Relevo 2026-09-21 — Alpine en fragmentos HTMX

- Hecho: llamada a `gobAlpine()` en las vistas con `x-data`: mercado, precios, fuentes, estudio_detalle.
- Límite: probado con arnés (render de vistas + arnés de `gobAlpine` en Node con DOM/Alpine simulados); falta confirmarlo a ojo en el CRM real.
- Siguiente paso exacto: abrir las vistas afectadas en el CRM y comprobar que la consola queda limpia y los modales abren.

## Relevo 2026-09-11 — alineación con el core (segunda pasada hecha)

- Hecho: barrido de conformidad (guard, endpoints públicos, hooks IA, manifiesto, docs) y segunda pasada (piel a primitivas del core, `data-fragment-script`, `nxConfirm()`, carpetas de negocio fuera del paquete); detalle en `CHANGELOG.md` y en la sección «Alineación con el contrato del core» de `README.md`.
- Siguiente paso exacto: **comprobar a ojo en el CRM real** que botones, campos y etiquetas migrados a las primitivas se ven bien (mismo alto que los del core; si un campo sale a ancho completo donde antes era estrecho, pedir `width = 'auto'`), y ejecutar desde la raíz del core `php scripts/validate_module_manifests.php` y `php scripts/audit_module_ui_primitives.php gob_mercado_precios`; el techo de UI no debe subir. Después, atacar las desviaciones listadas en el README por tipo y fichero.

Continuidad interna del módulo: decisiones, trampas y siguiente paso concreto.

## 2026-08-14 — Creación del módulo

### Por qué existe
El usuario pidió «una sección para guardar todas las búsquedas y descargas estructuradas sobre
precios de construcción (movimiento de tierras en Carmona, Sevilla…), que vaya mostrando listas de
precios actuales, se pueda ir ampliando y sirva luego para Presupuestos IA».

Lo que ya existía y **no** cubría esto:
- `gob_precios` (Banco de precios de `gob_presupuestos`): guarda precios, pero **sin ubicación, sin
  fecha de vigencia y sin origen**. No sabe distinguir Carmona de Sevilla capital.
- `gob_mercado` (`gob_ia`): solo €/m² por zona con tendencia, no precios por partida.
- `gobp_pre_precio_mercado`: pregunta a la IA un rango orientativo y **no lo guarda en ningún sitio**.

### Decisiones de diseño
1. **Módulo nuevo, no sección** (elección del usuario): módulo 12 de la suite, activable aparte.
2. **Búsqueda web de verdad**, no estimación de la IA. El motor DeepSeek del CRM **no navega**: por
   eso la cadena es buscar → descargar → que la IA *lea* lo descargado. La IA nunca aporta cifras
   propias; el prompt se lo prohíbe explícitamente y devuelve lista vacía si el texto no trae precios.
3. **DuckDuckGo HTML como proveedor por defecto**: no exige contratar clave ni tarjeta. Brave y
   Serper quedan disponibles como alternativa configurable si el ritmo se limita.
4. **Fiabilidad por dominio**, heredada por el precio. Pero un importe cazado por el extractor
   heurístico se degrada a fiabilidad **baja** aunque el dominio sea de confianza: lo dudoso no es la
   cifra, es a qué partida corresponde.
5. **Promoción explícita al banco**, nunca automática: el paso de «dato de internet» a «precio que
   usa el motor de presupuestos» lo decide una persona.
6. **Código de banco estable** `MP-<UNIDAD>-<hash(concepto|municipio|unidad)>` para que repromocionar
   actualice en vez de duplicar.

### Trampas encontradas (y resueltas)
- **La extracción con regex es el punto que falla de verdad.** Un `preg_match` ingenuo lee «2.500 €»
  como «000 €» por el separador de miles. Se escribió `gobm_parse_money_es()` con la regla del
  separador decimal = el que está más a la derecha; 14/14 casos verificados.
- **Primera versión de la heurística promediaba todos los importes de la misma unidad**, produciendo
  horquillas como «3,04 – 405,14 €/m²» que mezclaban excavación con muros de contención: un dato
  falso con apariencia de bueno. Reescrita para emitir **un registro por importe con su contexto**.
- Muchas páginas de los primeros resultados son webs de empresa **sin precios**. El módulo lo dice
  («no se ha inventado ninguno») en vez de forzar una cifra. Las páginas útiles suelen estar más
  abajo en los resultados: por eso existe «Capturar las N pendientes».
- El aviso `module_hero.php` al renderizar en el sandbox viene de `gob_base/includes/ui.php:114`
  (include del parcial del core sin `is_file`), es **preexistente y afecta igual a los 11 módulos
  hermanos**; en producción el fichero existe. No se tocó.

### Verificación
SQLite + **MariaDB 10.11 real** (harness reconstruido en el scratchpad de la sesión, ver README §9).
9 renders de vista y 22 acciones contra MySQL sin un solo error SQL. Ciclo real completo ejecutado
contra internet: 10 resultados reales de una búsqueda de «movimiento de tierras Carmona», 10 páginas
capturadas, precios extraídos de 5 de ellas, promoción al banco idempotente.

### Siguiente paso exacto
1. En el CRM: activar el módulo y pulsar **Fuentes y ajustes → Diagnóstico**. Confirma si el servidor
   de producción tiene salida HTTPS a internet (en el sandbox la tiene, pero el servidor del CRM
   puede estar tras un cortafuegos). Si falla ahí, hay que abrir las conexiones salientes.
2. Lanzar el estudio real «movimiento de tierras · Carmona» y comprobar que la extracción **con IA**
   (DeepSeek con saldo) da partidas mucho más limpias que el extractor heurístico probado aquí.
3. Promocionar 2-3 precios y verificar en *Presupuestos IA → Banco de precios* que aparecen con
   fuente `mercado` y que el motor los recoge al consolidar una partida sin tarifa de proveedor.
