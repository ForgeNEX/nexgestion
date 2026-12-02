# NEX Obras · Estudios de precios de mercado (`gob_mercado_precios`)

Módulo 12 de la suite **NEX Obras** (`gob_*`). Guarda de forma estructurada todo el trabajo de
investigación de precios de construcción y reformas: **cada búsqueda**, **las páginas reales que se
encontraron** y **los precios que se sacaron de ellas**, con su fuente, su fecha y su fiabilidad.
Desde ahí, un precio se promociona al **Banco de precios** que alimenta el motor de *Presupuestos IA*.

Ejemplo de uso real: *«movimiento de tierras, m³, Carmona, Sevilla»* → el módulo busca en internet,
guarda las 10 páginas encontradas, descarga su texto, extrae los precios que aparecen en ellas y te
deja la horquilla mín/medio/máx con el enlace a cada origen.

---

## 1 · El principio que gobierna todo el módulo

**Nunca se inventa un precio.** Es la regla de la que dependen todas las decisiones de diseño:

| Pieza | Qué hace | Qué NO hace |
|---|---|---|
| Búsqueda | Consulta un buscador real y guarda URLs reales | No fabrica resultados si no hay internet: lo dice |
| Captura | Descarga la página y guarda su texto | No adivina el contenido de una página que no respondió |
| Extracción IA | **Lee** el texto ya descargado y lo ordena en partidas | No aporta precios de su propio conocimiento; si el texto no trae cifras devuelve lista vacía |
| Extracción automática | Detecta patrones «importe €/unidad» en el texto | No promedia partidas distintas: un registro por importe, con su contexto |
| Alta manual | Guarda lo que teclea una persona | — |

Todo precio guarda **de dónde salió** (`fuente_url`), **cómo se obtuvo** (`metodo`) y **si lo ha
revisado una persona** (`verificado`). Un precio no verificado se muestra marcado como tal.

---

## 2 · Vistas

| Vista | Qué es |
|---|---|
| `gobm_mercado` | Listado de estudios. Alta + búsqueda en un paso. |
| `gobm_estudio_detalle` | Fuentes encontradas (capturar → extraer → descartar) y precios obtenidos. |
| `gobm_precios` | Lista acumulada de TODOS los precios, con el resumen por concepto y ubicación. |
| `gobm_fuentes` | Catálogo de dominios con su fiabilidad, ajustes del buscador y **diagnóstico**. |

## 3 · Tablas propias (4)

| Tabla | Contenido |
|---|---|
| `gob_mp_estudios` | Cada búsqueda guardada: concepto, unidad, municipio, provincia, consulta lanzada, estado, horquilla obtenida. |
| `gob_mp_resultados` | Páginas encontradas: URL, dominio, estado, texto capturado, nº de precios. |
| `gob_mp_precios` | **El activo**: concepto, unidad, mín/medio/máx, IVA y mano de obra, ubicación, vigencia, fuente + URL, fiabilidad, método, verificado, `banco_id`. |
| `gob_mp_fuentes` | Dominios de confianza con tipo y fiabilidad (dato maestro en el install). |

El `uninstall` dropea **solo** esas cuatro.

---

## 4 · Buscador: qué necesita el servidor

Por defecto usa **DuckDuckGo**, que no requiere contratar nada ni configurar claves. Requisitos:

- El servidor debe poder hacer **peticiones HTTPS salientes** (cURL, o `allow_url_fopen`).
- Si el buscador limita el ritmo, se puede cambiar a **Brave Search API** o **Serper.dev** en
  *Fuentes y ajustes → Buscador*, aportando la clave correspondiente (se guarda en `gob_settings`).

El botón **Diagnóstico** comprueba en vivo las cuatro piezas externas (salida a internet, buscador,
IA y Banco de precios) y dice cuál está fallando. Es lo primero que hay que mirar si algo no va.

## 5 · Extracción con IA

Usa el motor del CRM (`\App\AI\AIEngine`, DeepSeek), igual que `gobp_pre_precio_mercado`. **El motor
no navega por internet**: aquí solo se le pasa el texto que el módulo ya ha descargado, con
instrucción explícita de no aportar cifras propias. Si no hay clave o saldo, el módulo lo dice y cae
al extractor automático, marcando lo obtenido como `heuristico` y **fiabilidad baja** (la cifra es
real, pero a qué partida corresponde no está garantizado).

Se puede desactivar la IA en los ajustes.

---

## 6 · Puente con Presupuestos IA

`gobm_precio_promover` inserta o actualiza la partida en **`gob_precios`** (tabla de
`gob_presupuestos`), que es la **4ª fuente de la cascada** del motor de precios
(tarifa de proveedor → catálogo → histórico de aceptados → **banco** → manual).

- Código estable `MP-<UNIDAD>-<hash>`: repromocionar **actualiza**, no duplica.
- Los cambios de importe quedan en `gob_banco_precios_historico` con `origen='mercado'`.
- Se etiqueta con `fuente='mercado'` para distinguirlo del banco propio y de los importados BC3.
- **Degradación**: sin `gob_presupuestos` instalado, el módulo funciona igual (investigar, guardar,
  exportar) y los botones de promoción se ocultan con un aviso explícito.

## 7 · Integración con el resto de la suite

- `depends_on`: `crm_core`, `gob_base`.
- `suggests`: `gob_presupuestos` (banco de precios), `gob_compras`, `gob_ia`.
- Sin escritura en tablas ajenas salvo `gob_precios` (con probe previo) y su histórico.
- Catálogos configurables por empresa registrados en `gob_catalog_registry()` de `gob_base`
  (unidades, estados de estudio, estados de fuente, tipos de fuente).

## 8 · Acciones IA del módulo

| Acción | Entrada | Salida | Efecto | Permiso |
|---|---|---|---|---|
| `gobm_res_extraer` | `id` del resultado, `motor` (auto\|ia\|heuristico) | `{ok, msg, n}` | Crea filas en `gob_mp_precios` a partir del texto capturado | `gobm_estudio_detalle.editar` |

La IA **no** decide precios ni promociona nada al banco: eso siempre lo hace una persona.

## 9 · Verificación hecha (14-ago-2026)

- `php -l` de todo el módulo: 0 errores. Manifest JSON válido.
- Render de las 4 vistas en SQLite y **9 combinaciones vista+filtros en MySQL/MariaDB real**: 0 fallos.
- **22 acciones ejercitadas contra MySQL real**: 0 errores SQL/PHP.
- Install idempotente ×2 y uninstall exacto, en SQLite y MySQL.
- Parseo de importes españoles: 14/14 casos (incluido `2.500,75` → 2500.75).
- **Ciclo real end-to-end**: búsqueda en internet (10 resultados reales) → captura de 10 páginas →
  extracción → promoción al banco → repromoción idempotente.
- Smoke greps del BUILD_SPEC §6: sin funciones SQLite, sin `||` en SQL, todo `target="_blank"` con
  `hx-boost="false"`, sin residuos `go_`.
- Regresión: los 11 módulos hermanos siguen renderizando limpios.

**Pendiente de comprobar en producción:** que el servidor del CRM tenga salida HTTPS a internet
(el sandbox sí la tiene). Si no la tuviera, el módulo lo dirá en el Diagnóstico y seguirá siendo
utilizable para alta manual e importación de tarifas.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: legacy — cabecera propia del módulo; migrar a `views/partials/module_hero.php` en el siguiente lote.
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en 27 controles de vistas/kits compartidos (2026-09-11), más 49 campos y tres botones normalizados en 2026-09-25. El audit focal tiene cero desvíos estrictos de campo, botón, insignia o estado seleccionado; permanecen 148 avisos de paleta en superficies fuera de este corte, bajo `scripts/module_ui_primitives_baseline.json`.
- Selectores: compatible — `<select>` nativo; formularios/listas de precios, ajustes/fuentes y estudios declaran CoreField por variante; casillas usan `choice`, incluida selección masiva.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()`.
- Estados e insignias: adopted con `ui_badge_classes()` por tono semántico (kit compartido).
- Excepciones: `public/*.php` (documento HTML propio fuera del shell staff).

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**



**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 27 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **56** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php gob_mercado_precios`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php gob_mercado_precios`.
