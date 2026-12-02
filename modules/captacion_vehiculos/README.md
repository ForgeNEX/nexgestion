# Captación de vehículos · módulo NEXGESTION

Módulo externo para concesionarios de compraventa. Centraliza las oportunidades
de **compra** de vehículos que los comerciales detectan en portales, redes
sociales y subastas, y garantiza que **dos comerciales nunca trabajen el mismo
propietario ni el mismo vehículo a la vez**.

- Slug: `captacion_vehiculos`
- Prefijo de vistas: `capt_` · de tablas y funciones: `cv_`
- Depende de: `crm_core`. Sugiere: `flota` (para el volcado a Inventario).

## Qué resuelve

1. **Bloqueo de captación.** Cada captación pertenece a un comercial, con su
   nombre y fecha de asignación siempre visibles. Los demás comerciales ven la
   ficha completa —incluidos los datos de contacto del propietario— en solo
   lectura: la protección no es ocultar información, es la propiedad visible más
   la auditoría de cada intento de duplicado.
2. **Detección inteligente de duplicados.** Además de la coincidencia exacta,
   detecta el mismo teléfono con o sin prefijo internacional, espacios o guiones;
   la misma matrícula escrita distinto o con caracteres confundibles
   (0/O, 1/I, 8/B, 5/S, 2/Z); nombres muy similares en la misma población; el
   mismo email, bastidor o anuncio de origen ignorando parámetros de seguimiento.
   Por encima del 90 % bloquea el guardado; entre el 60 % y el 90 % avisa y exige
   confirmación explícita, que queda registrada con el nombre del usuario.
3. **Archivado automático de captaciones abandonadas.** Umbral configurable
   (global y por estado), preaviso, botón «Mantener activa» limitado, y archivo
   que **sigue apareciendo en las búsquedas y en el control de duplicados**: quien
   teclee ese teléfono o esa matrícula verá el histórico y podrá reactivar la
   captación en lugar de empezar de cero.
4. **Volcado a Inventario.** Con la captación en «Cerrada · Comprada» y superadas
   las validaciones previas, el vehículo se crea en el módulo `flota` con toda su
   información, fotos y documentos, sin reescribir un solo dato, y con enlace
   bidireccional permanente entre ambas fichas.

## Vistas

| Vista | Fichero | Contenido |
|---|---|---|
| `capt_panel` | `views/panel.php` | Listado principal, kanban ⇄ tabla, KPIs, filtros, exportación y acciones masivas |
| `capt_ficha` | `views/ficha.php` | Ficha completa por pestañas (resumen, vehículo, propietario, documentación, valoración, compromiso, contactos, fotos, notas, historial) |
| `capt_form` | `views/form.php` | Alta (con comprobación previa obligatoria del propietario) y edición, con control de duplicados en vivo |
| `capt_archivo` | `views/archivo.php` | Captaciones archivadas, con reactivación |
| `capt_dashboard` | `views/dashboard.php` | KPIs y gráficas del periodo |
| `capt_ranking` | `views/ranking.php` | Ranking de comerciales |
| `capt_importar` | `views/importar.php` | Importación masiva desde CSV (plantilla del módulo o fichero del scrapper) con control de duplicados |
| `capt_scrapeados` | `views/scrapeados.php` | Bandeja de importados pendientes de repartir: asignación a comerciales y aviso de teléfono ya registrado |
| `capt_config` | `views/config.php` | Editor de campos, bloques, pestañas, desplegables, checklist, ajustes y perfiles (solo administrador) |

Las acciones (`actions/*.php`) están declaradas en `manifest.json` con su vista,
permiso y métodos. Todas pasan por el guard común `actions/_guard.php`
(`capt_action_bootstrap`), que valida método, Same-Origin en mutaciones, usuario
autenticado, módulo habilitado, acceso del grupo y permiso granular.

## Companion Flutter (MVP)

El módulo declara `staff_mobile` v1 con renderer nativo `vehicle_capture_v1`.
El catálogo seguro aparece en `GET /api/v1/staff/modules` solo cuando el módulo,
el grupo y `capt_panel.ver` están autorizados. Las operaciones se ejecutan por
`/api/v1/staff/modules/captacion_vehiculos/{operation}` y el dispatcher vuelve a
validar permiso y método en cada petición.

El MVP móvil cubre:

- `board`: kanban y tabla resumida, búsqueda y contadores;
- `detail`: ficha resumida, contactos, seguimientos e historial de auditoría;
- `new_schema`, `duplicate_check`, `duplicate_confirm` y `create`: alta con
  nombre/teléfono obligatorios, normalización, duplicados y tarea de primer
  contacto;
- `update_status`, `claim` y `transfer_request`: pipeline, reclamación de
  captaciones liberadas y solicitud de traspaso.
- `activity_schema`, `contact_create`, `followup_create` y
  `followup_complete`: lectura de opciones, registro de contactos y creación,
  finalización o reprogramación de seguimientos desde la ficha.

La app solo pinta las acciones presentes en el descriptor autorizado. El
adaptador `api/staff_mobile.php` reutiliza el dominio del módulo y vuelve a
aplicar ownership, auditoría, `cv_touch` y reglas de duplicados en servidor.
La lectura de actividad requiere `capt_ficha.ver`; las mutaciones requieren
`capt_ficha.editar` y además respetan `cv_puede_editar`, por lo que solo el
comercial propietario o un administrador puede registrar actividad.

## Datos

20 tablas con prefijo `cv_`. La maestra es `cv_captaciones` (bloques A-K del
pedido: origen del anuncio, ubicación, propietario, identificación del vehículo,
situación legal, documentación, equipamiento, estado físico, valoración, tipo de
captación y compromiso, seguimiento).

Tablas de contenido: `cv_contactos`, `cv_notas`, `cv_fotos`, `cv_documentos` (con
`cv_doc_items` como definición del checklist), `cv_auditoria` (inmutable),
`cv_duplicados`, `cv_transferencias`, y desde v1.5.0 `cv_seguimientos`
(seguimientos programados), `cv_import_lotes` (lotes de importación) y
`cv_anuncio_eventos` (ciclo de vida del anuncio: alta, cambios, bajadas de
precio, retirado, republicado).

Tablas de configuración: `cv_opciones` (todos los desplegables, con color, icono,
orden y valor por defecto), `cv_pestanas`, `cv_bloques`, `cv_campos`,
`cv_valores` (campos personalizados), `cv_perfiles`, `cv_config_log`,
`cv_settings`.

Las columnas `*_norm` y `matricula_fuzzy` guardan las formas normalizadas en las
que se apoyan los índices y la detección de duplicados: las rellena siempre
`cv_normalizar_fila()` antes de cualquier INSERT o UPDATE.

## Importación desde el scrapper (v1.5.0)

`capt_importar` acepta dos formatos y los distingue solo por las cabeceras:

- **Plantilla del scrapper** (la que se descarga por defecto): CSV con las 20
  cabeceras exactas del robot — Portal, ID Anuncio, Título, Enlace, Marca,
  Modelo, Año, Kilómetros, Combustible, Cambio, Potencia (CV), Precio (€),
  Precio Formato, Precio Anterior, Ratio €/Km, Ciudad, Provincia, Tipo Vendedor,
  Nombre Vendedor, Numero. Lo importado con ella cae en la bandeja
  **Scrapeados**, sin comercial, listo para repartir. `Precio Formato` y
  `Ratio €/Km` se aceptan pero no se guardan.
- **Plantilla completa del módulo** (modo `plantilla`, enlace secundario en la
  misma pantalla, `&formato=completa`): sigue al motor de campos y admite todas
  las columnas configuradas.
- **CSV del scrapper** (modo `scrapper`): el fichero de Milanuncios / Wallapop /
  coches.net tal cual sale del robot. Se detecta cuando aparecen al menos 4 de
  las cabeceras características (Portal, ID Anuncio, Enlace, Tipo Vendedor,
  Nombre Vendedor, Numero, F. Publicación, Estado Captación); la fila decorativa
  de grupos (IDENTIFICACIÓN / VEHÍCULO / PRECIO / …) y las filas separadoras de
  portal se saltan solas. Un Excel debe guardarse antes como CSV.

En modo scrapper el requisito por fila es solo que sea **identificable**: enlace,
o portal + id de anuncio, o teléfono. El parseo es tolerante con los datos reales
del robot: precios con punto de miles (`cv_scrap_precio`), fechas sucias con años
imposibles tipo `24/06/0206` (`cv_scrap_fecha`), teléfonos con espacios, estados
en texto libre (`cv_estado_desde_texto`), id extraído del enlace si la celda
viene vacía (`cv_anuncio_id_desde_url`) y comercial resuelto por nombre contra
los usuarios del core. «Resultado Contacto» crea el contacto, «Notas» crea la
nota y, si contiene un patrón `CITA: dd/mm/aaaa hh:mm`, programa el seguimiento.

**Sincronización por lotes.** Cada importación queda registrada en
`cv_import_lotes` con sus contadores. Al reimportar, cada fila se busca por
(plataforma, id de anuncio) → URL normalizada → motor difuso de duplicados, y se
clasifica: nueva / actualizada (cambian precio, km, título, fotos o descripción:
se refresca el snapshot y se registra el evento, incluido `precio_baja`) /
sin cambios / ya gestionada (NUNCA se pisan el estado, el comercial ni los datos
comerciales; solo se refrescan las columnas del anuncio) / republicada. Los
eventos viven en `cv_anuncio_eventos` y se consultan desde el historial de lotes
(`lote_detalle`).

**Retiradas y republicados.** Si al importar se marca «El fichero contiene todos
los anuncios activos de sus portales», las captaciones activas de esos portales
que lleven `cv_scrap_retirado_lotes` lotes sin aparecer se marcan
`anuncio_estado = retirado` (posible vendido, se avisa al comercial); si el
anuncio reaparece después, pasa a `republicado`. El ciclo del ANUNCIO es
independiente del estado comercial, que no se toca nunca.

## Seguimientos, llamadas y agenda (v1.5.0)

- **Registro de llamada completo** en la pestaña de contactos: duración,
  objeción (lista `objecion`, 17 valores), interés, disponibilidad, precio
  esperado, estado del coche, grabación de audio (streaming vía
  `contacto_audio`) y próximo seguimiento en el mismo formulario.
- **Seguimientos programados** (`cv_seguimientos`): pendientes con prioridad y
  vencimiento en la ficha; completar admite resultado y nueva fecha (el
  seguimiento queda `reprogramado` y se encadena el siguiente).
- **Agenda del día** en `capt_dashboard`: seguimientos de hoy, vencidos, leads
  olvidados (> `cv_lead_olvidado_dias` días sin contacto), rachas de
  «no contesta» (≥ `cv_nocontesta_max`), bajadas de precio, anuncios retirados
  sin gestionar y republicados. Gráficas nuevas: distribución de objeciones,
  embudo del pipeline y conversión por plataforma.
- **Ranking con actividad**: además de las 13 columnas clásicas, llamadas,
  contestadas, % contacto, WhatsApps, emails, seguimientos hechos, interesados,
  citas, contratos firmados y duración media de llamada. La exportación
  (CSV/Excel/PDF) incluye las 23 columnas con selección.

## Pipeline de estados (v1.5.0)

A los estados de sistema se suman opciones **no-sistema** (borrables por el
administrador): `pendiente_llamada`, `no_contesta`, `interesado`, `seguimiento` y
`contrato_firmado`, con el re-etiquetado del pipeline comercial (Nuevo lead →
Contactado → Interesado → Cita agendada → Contrato firmado → Vehículo comprado).
Todo cambio de estado pasa por `cv_estado_cambiar()` (dominio), que audita
siempre y deja la entrada expresa «Cierre de compra» al cerrar como comprada.

## Campos protegidos

`matricula`, `prop_tel1`, `comercial_id`, `estado` y `tipo_adquisicion` se pueden
renombrar pero no ocultar ni borrar: el control de duplicados y el volcado a
Inventario dependen de ellos.

## Ajustes (`cv_settings`)

| Clave | Por defecto | Significado |
|---|---|---|
| `cv_archivo_activo` | 1 | Archivado automático activado |
| `cv_archivo_dias` | 30 | Días de inactividad antes de archivar |
| `cv_archivo_dias_por_estado` | `{"nueva":15,"contactada":15,"negociando":45}` | Umbral distinto por estado |
| `cv_archivo_preaviso_dias` | 3 | Días de preaviso |
| `cv_mantener_activa_max` | 2 | Veces consecutivas que se puede pulsar «Mantener activa» |
| `cv_dias_sin_contacto_tarea` | 7 | Días sin contacto que generan tarea de seguimiento |
| `cv_compromiso_aviso_dias` / `cv_compromiso_aviso_dias2` | 15 / 5 | Preavisos de vencimiento del compromiso |
| `cv_dup_bloqueo_pct` / `cv_dup_aviso_pct` | 90 / 60 | Umbrales de duplicado bloqueante y de aviso |
| `cv_inventario_exigir_docs` | 0 | Exigir documentación, justificante de cancelación de cargas y al menos una foto antes de pasar un vehículo a Inventario. Desactivado por defecto desde 1.5.3: el volcado solo comprueba los datos imprescindibles del vehículo (matrícula, marca, modelo, año, kilómetros y precio acordado) |
| `cv_reactivar_sin_aprobacion` | 1 | Si un comercial puede reactivar captaciones archivadas de otro sin aprobación |
| `cv_scrap_retirado_lotes` | 2 | Lotes consecutivos sin aparecer (mismo portal) para marcar un anuncio como retirado |
| `cv_lead_olvidado_dias` | 10 | Días sin contacto para que un lead activo cuente como «olvidado» en la agenda |
| `cv_nocontesta_max` | 4 | Llamadas seguidas sin respuesta que disparan la alerta de racha «no contesta» |
| `cv_form_bloque_primero` | `propietario` | Bloque que abre el formulario de alta. Vacío = orden puro de Configuración → Campos y bloques |
| `cv_notif_*` | 1 | Activación individual de cada notificación |

### Alta con comprobación previa

«Nueva captación» abre pidiendo **solo el nombre y el teléfono del propietario**
y un botón *Comprobar*: hasta que no se comprueba, el resto del formulario no se
muestra y no se puede guardar. Si esa persona ya está en el sistema aparece un
aviso rojo con **quién la está gestionando y desde cuándo**, el vehículo, la
plataforma, el estado actual y el último contacto, con acceso directo a la ficha
existente y a solicitar el traspaso. Si el nivel es de bloqueo no se puede
continuar (solo un administrador puede forzarlo, y queda auditado); en avisos y
en captaciones archivadas se puede continuar confirmándolo expresamente. Al
editar una captación ya existente no aparece este paso.

### Liberar y borrar

**Liberar** (solo administrador) quita la captación a su comercial: pasa al
estado «Liberada», deja de tener dueño y cualquier comercial puede reclamarla;
al reclamarla vuelve al estado en el que estaba y se autoasigna a quien la
reclama. El diálogo pide el motivo y todo queda en el historial. Como una
liberada puede dejar de encajar con el filtro que tuvieras puesto, el panel
avisa de dónde ha ido y ofrece verla, reclamarla o listar las liberadas; en el
kanban aparecen en la columna «Otros estados».

**Borrar** es una baja lógica: la captación sale de los listados pero se
conserva. El aviso posterior ofrece «Deshacer» mientras está visible
(`captacion_restaurar`, solo administrador) y tanto la baja como la
recuperación quedan auditadas.

### Bandeja «Scrapeados»

Botón *Scrapeados* en el panel. Recoge las captaciones importadas que están
**pendientes de repartir** y muestra nombre, teléfono, coche y fecha de entrada
(más portal, precio, provincia y el aviso de duplicado). Pulsando el nombre se
entra en la ficha con toda la información importada.

Se seleccionan una o varias filas, se elige comercial y se pulsa **Asignar**: la
captación pasa a ese comercial en la fase **Nuevo lead** de su pipeline, se
registra en el historial y se le notifica. El botón **«Pasar a captación»** de
cada fila es el camino corto: el comercial se la queda él mismo y se abre la
ficha para empezar a trabajarla. Si el teléfono de una fila ya existe
en el sistema —en otra captación, archivada o en seguimiento de cualquier
comercial, o en un cliente del CRM— se marca en rojo como «Ya registrado» y al
pulsarlo se ve quién la gestiona y desde cuándo.

Las importaciones del scrapper llegan aquí automáticamente: solo se asignan
solas cuando el propio fichero trae un «Agente Asignado» reconocible.

**Mientras están en la bandeja no son captaciones en curso**: no aparecen en el
panel de Captaciones, no cuentan en sus indicadores, ni en el dashboard, ni en
el ranking, y el archivado automático no las toca. Entran en el pipeline en
cuanto se asignan o se pulsa «Pasar a captación». Sí las ve, en cambio, la
detección de duplicados: si alguien teclea un teléfono que ya está en la
bandeja, se avisa igualmente. Abriendo una ficha desde aquí, el enlace de vuelta
regresa a Scrapeados.

### Lo mínimo para dar de alta un lead

El formulario abre por **Propietario** y lo único que bloquea el guardado es el
**nombre** y el **teléfono principal**: es lo que hace falta para poder llamar, y
el teléfono es además la clave de la detección de duplicados. Matrícula y
plataforma son opcionales y se completan más tarde (una llamada entrante o un
anuncio del scrapper rara vez las traen). Estado, prioridad, tipo de captación y
comercial se rellenan solos con su valor por defecto.

La matrícula vuelve a ser imprescindible en el **preflight de Inventario**: sin
ella no se puede pasar el vehículo a Flota. Cualquier administrador puede volver
a marcar campos como obligatorios desde Configuración → Campos y bloques.

## Integraciones

- **Clientes**: detección automática mientras se teclea el teléfono, vinculación
  y conversión del propietario en cliente con los datos precargados. El alta se
  adapta al esquema REAL de la tabla `clients` del core (se leen columnas, tipos,
  nulabilidad y valores por defecto) y rellena, si existen, propiedad del
  registro, estado, borrado lógico, tipo, origen y fechas, además de cualquier
  columna obligatoria sin valor por defecto; así el contacto queda visible en el
  listado de Clientes en cualquier instalación.
- **Inventario / Flota**: botón «Pasar a inventario» con validación previa,
  pantalla de confirmación a dos columnas y enlace bidireccional.
- **Calendario**: el mount `calendar.providers` proyecta cuatro orígenes —citas,
  vencimientos de compromiso, la **próxima acción** de cada captación viva y los
  **seguimientos pendientes**—. Los vencidos se distinguen en el título, cada
  evento enlaza a su ficha y se imputa al comercial que la lleva.
- **Tareas**: «Primer contacto» al crear, seguimiento a los N días sin contacto y
  aviso de vencimiento de compromiso.
- **Notificaciones**: siempre por el canal común del core (`core_notify`).
- **Medios**: los documentos se guardan en la mediateca del core
  (`uploads/media/capt_ficha/<id>/`).
- **IA**: hook `ai.context.customer` con las captaciones del contacto.

## Endpoint público

`public/status.php` (alias sugerido `captacion/status`): JSON con el estado del
módulo, versión y recuento de tablas. Solo lectura, sin datos de negocio.

## Instalación

El core ejecuta `db/install.mysql.sql` (producción) o `db/install.sqlite.sql`
(preview). Ambos son idempotentes y siembran los maestros: pestañas, bloques,
ítems del checklist, todos los desplegables y los ajustes por defecto.

## Adopción UIX

Según `modules/STACK_CORE_UI.md` (estados `adopted` / `compatible` / `legacy` / `exception`):

- CoreHero: adopted (`views/partials/module_hero.php`).
- Primitivas de piel (`ui_button_classes()`, `ui_field_classes()`, `ui_field_label_classes()`): adopted en los kits compartidos y en `views/importar.php`, `views/config.php` y `views/form.php`; las demás vistas conservan deuda registrada por el auditor estricto, sin rebaseline.
- Selectores: `views/config.php` adopted con `data-core-select` / `CoreSelect`; el resto se mantiene por vista según su estado de adopción.
- Overlays y confirmaciones: compatible — modales propios HTMX-safe; sin `window.confirm()`.
- Estados e insignias: adopted con `ui_badge_classes()` por tono semántico (kit compartido).
- `views/importar.php` (2026-09-23): pasos, estados de sincronización, resultados, controles y acciones consumen Theme V2 y primitivas oficiales; el flujo `import_preview` → `import_commit`, nombres del payload, permiso y destinos HTMX permanecen intactos. Auditoría focal: 137 → 0 hallazgos; Captación 1177 → 1040, sin regrabar la línea base. El smoke autenticado de presentación sigue pendiente.
- `views/config.php` (2026-09-23): controles, acciones, badges y selección pasan por primitivas oficiales; los selects renderizados y el selector dinámico de destino montan CoreSelect. Se conservan las seis pestañas, preview HTMX, opciones de configuración, permisos, acciones y nombres de formulario. Auditoría focal: 347 → 140 (0 campos, 0 botones, 0 seleccionados; 1 insignia de color configurable y 139 matices/superficies aún por clasificar); módulo 1040 → 833, sin rebaseline. El render de las seis pestañas y el partial preview pasa en SQLite in-memory; queda smoke autenticado/visual.
- `views/form.php` (2026-09-24): el teléfono de preflight y la casilla de confirmación adoptan CoreForm/CoreChoice; las acciones estáticas y dinámicas usan CoreButton y reciben clases desde el `data-cv-cfg` existente. Los estados de duplicado usan tonos Theme V2 (`danger`, `warning`, `info`, `neutral`, `special`, `success`), con errores anunciables. Se preservan flujo, payloads/rutas, permisos, tokens y barrera de guardado. Tests SQLite `:memory:` y JSDOM, PHP lint y guard JS pasan; vista sin campo/botón/paleta detectados y módulo 833 → 675, sin rebaseline.
- `views/panel.php` (2026-09-24): picker compartido con CorePines/CoreSelect y texto dinámico seguro; filtros CoreForm/CoreChoice, conmutador de vistas CoreSelectable y acciones masivas CoreButton. Se conservan filtros GET, callbacks, permisos, payloads, preferencia `cvVista`, target/swap y colores configurables del kanban. Runtime JSDOM, PHP lint, guard JS y auditoría focal pasan; vista sin campos/botones/seleccionados pendientes y módulo 675 → 640, sin rebaseline.
- `includes/export.php` (2026-09-25): `cv_export_menu()` adopta CoreField/CoreSelect nativo y CoreButton compacto para el panel y el archivo. Se mantienen POST, filtros ocultos, periodos, formatos, destino `_blank`, `hx-boost=false`, toggles y los permisos/actions del manifest. `tests/captacion_export_menu_ui_contract_test.php` protege helper, dos callers y métodos/permisos; PHP lint y prueba pasan. Auditoría del módulo 640 → 619, sin rebaseline.
- `views/ranking.php` (2026-09-25): exportación y filtros adoptan CoreField/CoreSelect nativo; checks de columnas, CoreChoice; botones de formato, CoreButton. Se corrige la adopción falsa que vestía los dos inputs de fecha de filtro con clases de label. Se preservan query GET, HX-target/swap/trigger/sync, filtros sincronizados tras swaps, POST `ranking_export`, columnas y permiso. Contrato focal y PHP lint pasan; audit 619 → 597, sin rebaseline.
- Excepciones: gráficas (ECharts vía `CRMECharts`), arrastrar y soltar, `public/*.php` (documento HTML propio fuera del shell staff).

## Alineación con el contrato del core (2026-09-11)

Barrido contra `modules/EXTERNAL_DEV_GUIDE.md`, `modules/README.md`, `modules/INICIAR_IA.md`, `modules/CORE_CAPABILITIES.md` y `modules/STACK_CORE_UI.md` (revisión del 10-sep-2026). Sin cambios funcionales: solo lo que el core exige o recomienda.

**Verificado y conforme:** `manifest.json` (slug, `install_sql_*`/`uninstall_sql_*` por motor, ids de vista `[a-z_]` sin dígitos, `permissions` no vacíos, claves de permiso `vista.permiso` sin dígitos, `methods` en cada acción, rutas relativas a su superficie y `public_endpoints[].file` con prefijo `public/`), guard común en todas las acciones staff (método HTTP, Same-Origin en mutaciones, sesión real, módulo habilitado, acceso del grupo y permiso granular, con el slug del manifiesto), `php -l` limpio, sin rutas legacy `?module=`, sin routers ni dispatchers propios y sin aliases reservados del core.

**Cambios aplicados en este barrido:**

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Endpoints públicos autocontenidos (`public/status.php`): el bootstrap busca primero `<raíz>/db.php` del core real y solo después `modules/db.php`, que el core define como harness legado de preview y no como bootstrap válido. Al entrar por `router.php` no cambia nada.
- Hooks IA (`hooks/ai_customer_context.php`): el callable acepta además `$collector` y registra el bloque con `addBlock()` cuando el core lo pasa; conserva el retorno de texto plano.


**Segunda pasada (2026-09-11) — desviaciones corregidas:**

- **Piel: kit compartido migrado a las primitivas del core.** `includes/ui.php` (`cv_btn`, `cv_input_cls`, `cv_label`) ahora delega en `ui_button_classes()`, `ui_field_classes()` y `ui_field_label_classes()`. El fichero lleva un bloque de *shims* (`if (!function_exists('ui_button_classes'))`) que solo se ejecuta fuera del core (harness de preview) y reproduce la piel anterior; en producción gana la primitiva real.
- **2 `<script>` inline marcados con `data-fragment-script`** (patrón HTMX-safe de STACK_CORE_UI.md) en `views/` y `mounts/`.
- **Sin ficheros de negocio en el paquete:** `storage/fotos y storage/docs` movida a `modules/_legacy_storage/captacion_vehiculos/` (reversible). El código ya escribía por `app_module_upload_dir('captacion_vehiculos', …)`; la carpeta era resto de seeds/pruebas.
- `db/seed.preview.php` ya no escribe en `storage/` del módulo: usa `app_module_upload_dir()` o un temporal del sistema.


**Tercera pasada (2026-09-11) — resto de piel, insignias y guards:**

- **Piel: 71 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **141** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.
- **Insignias por tono semántico:** `xx_badge()` y `xx_countdown_chip()` del kit traducen el token de color del catálogo (`emerald`, `amber`, `red`, `indigo`…) a `ui_badge_classes('success'|'warning'|'danger'|'info'|'special'|'neutral', 'soft', 'sm')` mediante `xx_badge_tone()`; el punto de estado hereda el color (`bg-current`). Los catálogos no cambian.

**Desviaciones conocidas (documentadas, no corregidas para no alterar el módulo):**

- Marcado staff con piel escrita a mano que aún queda (ver «Segunda pasada»): deuda bajo el trinquete de UI del core; **no aumentar** la cifra de `php scripts/audit_module_ui_primitives.php captacion_vehiculos`.

**Validación antes de entregar** (desde la raíz del core): `php scripts/validate_module_manifests.php`, `php scripts/audit_public_endpoints.php`, `php scripts/audit_public_aliases.php`, `php scripts/audit_public_dispatchers.php` y `php scripts/audit_module_ui_primitives.php captacion_vehiculos`.
