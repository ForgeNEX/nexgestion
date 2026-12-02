# Inventario de internacionalización de NEXGestion

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **VIGENTE**. El diagnostico central sigue siendo exacto;
> las cifras ya se han desviado y NO deben usarse para dimensionar sin regenerarlas.
> SIGUE SIENDO CIERTO: `src/I18n` no existe; no hay `crm_t()`, `crm_locale()`,
> `crm_module_t()` ni `window.CRMI18n` en todo el repositorio; `resources/lang/es.php` es el
> catalogo de Valitron, no de interfaz; ningun modulo tiene catalogo; `app_scrapper/lang/es.json`
> tiene exactamente 1.353 claves, dato verificado.
> CIFRAS DESVIADAS desde el barrido del 2026-08-06:
> - Modulos: dice 76 manifiestos; hoy son **81**. Cinco altas: `coaching`,
>   `gob_mercado_precios`, `transfers`, `whatsapp`, `zulip`. La tabla por modulo no los incluye.
> - Familia NEX Obras: dice 11 modulos; hoy son 12. OFTA (11) y ERP (7) siguen correctos.
> - Volumen: dice 2.984 PHP en modulos; hoy 3.165. Dice 76 Dart; hoy 96 en
>   `app_android_flutter/lib`. Dice 112 TS/TSX en Labs; hoy 151.
> - La metrica de `lang=` fijo NO reproduce: decia 89 ficheros, hoy el mismo barrido da 350.
> SIGUIENTE PASO EXACTO: reejecutar el barrido con los comandos de conteo versionados dentro
> del propio documento y republicar la tabla de 81 modulos, antes de que nadie use estas
> cifras para dimensionar el trabajo.
> TAMANO REAL DEL PROBLEMA, medido hoy: ~39.400 lineas con texto espanol acentuado
> (33.064 en `modules/`, 2.969 en `views/`, 3.412 en `src/`+`actions/`+`api/`); 388 ficheros
> con `number_format()`; 2.078 ocurrencias de `left|right` en CSS para la fase RTL;
> 81 manifiestos con literales espanoles.
<!-- /auditoria-planes -->

Fecha del barrido: 2026-08-06
Estado: inventario estructural completado; no implica que una superficie esté traducida.

## Alcance y método

El barrido cubre el CRM PHP/HTMX, sus superficies públicas y API, los 76 módulos
instalables, Flutter, Modules Lab, Control Plane y Scrapper. Se revisaron entry
points, manifiestos, mecanismos de locale existentes, formateadores, HTML/PDF,
mensajes de acciones, correo y familias modulares. Graphify se usó para localizar
el runtime modular y los puntos de entrada relacionados.

Las cifras de «candidatos» son una señal estática reproducible basada en archivos
con vocabulario visible o caracteres españoles. Sirven para ordenar el trabajo, no
son un recuento exacto de cadenas ni sustituyen la revisión funcional de cada
pantalla.

## Resultado ejecutivo

- No existe un runtime i18n del CRM. `src/I18n/` está vacío.
- `resources/lang/es.php` pertenece únicamente a los mensajes de Valitron; no es
  un catálogo de interfaz y no debe ampliarse para el CRM.
- El Scrapper sí tiene `LanguageManager`, pero está aislado, mantiene un único
  `lang/es.json` de 1.353 claves y su selector continúa fijado a español.
- Ninguno de los 76 módulos declara catálogos propios. Sus nombres, descripciones,
  vistas, mounts y labels llegan al shell como literales del `manifest.json`.
- El runtime de módulos persiste `name` y `description` del manifiesto en la tabla
  `modules` y entrega títulos/labels literales a navegación, permisos, mounts y
  contratos móviles. Traducir esos campos en base de datos rompería la fuente de
  verdad y debe evitarse.
- No hay `flutter_localizations`, ARB ni `AppLocalizations` en Flutter; Modules Lab
  tampoco usa `next-intl`, `i18next` o equivalente; Control Plane no usa gettext o
  Babel.
- Hay 89 archivos con `lang="es"` o `lang="en"` fijo y 176 archivos con locale
  española explícita en formateadores, calendarios, búsquedas o componentes.
- Se localizaron 25 archivos core y 362 archivos de módulos con `number_format()`;
  además hay fechas, moneda EUR y `Europe/Madrid` fijados en varias superficies.
- 184 archivos participan potencialmente en correo y 345 en documentos/PDF. La
  locale de trabajos asíncronos y destinatarios debe formar parte del contrato.
- 1.470 archivos producen o consumen feedback/mensajes potencialmente visibles.
  Traducir sólo las vistas dejaría gran parte del producto en español.
- Los estados y enums mezclan códigos ingleses y españoles (`draft`, `pendiente`,
  `por_hacer`, `realizada`, etc.). Son datos/contratos y no deben renombrarse como
  parte de i18n; sólo se traducen sus etiquetas visibles.

## Superficies y volumen

| Superficie | Evidencia estructural | Situación actual |
| --- | ---: | --- |
| Shell y runtime core | 607 PHP, 41 JS, 556 archivos candidatos | Literales en PHP/HTML/JS; navegación core definida en `GestorModulos` |
| API | 48 PHP, 48 candidatos | Mensajes humanos sin negociación de idioma; no hay `Accept-Language` ni códigos de error uniformes en todo el legado |
| Portal y públicas | 15 PHP en el conjunto principal, 7 candidatos; muchas superficies públicas adicionales viven en módulos | `lang="es"`, fechas y textos fijados; requieren locale de tenant/cookie |
| Operación/instalación | 21 PHP, 20 candidatos | Instalador, acceso, recuperación, checkout y páginas técnicas en español |
| Módulos externos | 76 manifiestos, 2.984 PHP, 925 campos declarativos visibles, 2.873 archivos candidatos | Sin contrato i18n; JavaScript suele estar embebido en PHP |
| Flutter | 76 Dart, 51 archivos candidatos y unas 3.197 líneas con literales | Sin infraestructura l10n |
| Modules Lab | 112 TS/TSX de aplicación, 47 candidatos | Sin catálogos; el checker alcanzó su tope de 100 hallazgos |
| Control Plane | 24 Python/HTML, 16 candidatos | Sin gettext/Babel; plantillas y mensajes mezclados en código |
| Scrapper | 19 Python, 1 catálogo español de 1.353 claves, 267 usos detectados | Mecanismo local aprovechable sólo dentro del Scrapper; catálogo monolítico |

## Clases de texto que no deben mezclarse

1. **Interfaz del producto:** botones, títulos, ayudas, validaciones y mensajes del
   sistema. Deben usar claves y catálogos.
2. **Datos y contratos:** slugs, IDs, permisos, rutas, estados persistidos, payloads
   API y códigos fiscales. Deben permanecer estables; sólo su label se traduce.
3. **Contenido del tenant o del usuario:** nombres, notas, plantillas editadas,
   artículos, campañas y documentos redactados. No se traduce automáticamente.
4. **Contenido saliente del sistema:** emails, push, PDFs, CSV con cabeceras y
   plantillas stock. Debe renderizarse con la locale explícita del destinatario o
   del tenant, nunca con una variable global implícita del worker.

## Riesgos que gobiernan el plan

- Cambiar textos almacenados en `modules` o valores de estados produciría daños de
  compatibilidad y datos; la traducción debe resolverse al presentar.
- Un cambio de idioma sólo en el navegador no alcanza respuestas HTMX, acciones,
  correo, PDF, jobs, portal, móvil o API.
- Traducir el DOM con Google Translate —como propone la referencia histórica
  `PROMPTS/referencias/estrategias/idioma.html`— añade un tercero, modifica nodos
  después del render, no cubre backend ni documentos y es frágil con HTMX. No es
  una base aceptable para el CRM.
- El shell HTMX persiste fragmentos. Cambiar locale sin recarga dejaría texto de dos
  idiomas; el primer contrato debe persistir la elección y hacer una recarga
  completa controlada.
- Los módulos instalados por ZIP no pueden depender de internals. Necesitan un
  helper público y catálogos dentro de su propio paquete.
- Flutter no puede compilar traducciones de módulos externos desconocidos. Los
  descriptores dinámicos deben llegar ya localizados desde servidor y conservar un
  literal español de fallback.
- La cobertura RTL futura exige propiedades lógicas CSS. El barrido encontró 2.820
  referencias direccionales `left/right` en CSS y UI; no bloquea inglés/ruso, pero
  sí obliga a una fase específica antes de publicar árabe o hebreo.

## Familias modulares

- OFTA: 11 módulos; migrar primero `ofta_core` y después sus dependientes.
- NEX Obras (`gob_*`): 11 módulos; migrar primero `gob_base`.
- ERP logística: 7 módulos; migrar primero `erp_logistica_catalogo` y respetar el
  orden de dependencias del manifiesto.
- Independientes: 47 módulos; priorizar por riesgo y superficies públicas, no sólo
  por tamaño.

Los directorios `docuinmo`, `gestion_documental`, `mascotas`, `modulo-prueba`,
`sistema_seguimientos` y `workflow-planner` no coinciden exactamente con su slug de
manifiesto. Las claves usan el **slug canónico del manifiesto**, mientras el loader
usa la ruta real ya validada por `GestorModulos`.

## Inventario por módulo

`Candidatos` incluye PHP/JSON/JS con señales de texto visible; `Manifest` cuenta
campos `name`, `description`, `title`, `label`, `placeholder` y `help`.

| Módulo | Familia | PHP | Candidatos | Manifest |
| --- | --- | ---: | ---: | ---: |
| `blog` | independiente | 42 | 41 | 18 |
| `broker_hipotecario` | independiente | 39 | 39 | 13 |
| `captacion_vehiculos` | independiente | 101 | 101 | 19 |
| `chat_interno` | independiente | 15 | 13 | 5 |
| `colaboradores` | independiente | 45 | 38 | 12 |
| `contracts` | independiente | 16 | 16 | 6 |
| `correduria_seguros` | independiente | 199 | 196 | 47 |
| `docuinmo` (`docinmo`) | independiente | 43 | 42 | 9 |
| `elearning` | independiente | 11 | 8 | 7 |
| `email_studio` | independiente | 15 | 14 | 6 |
| `energia` | independiente | 70 | 72 | 26 |
| `erp_logistica_almacenes` | ERP | 26 | 18 | 10 |
| `erp_logistica_catalogo` | ERP | 26 | 18 | 10 |
| `erp_logistica_compras` | ERP | 11 | 9 | 5 |
| `erp_logistica_envios` | ERP | 14 | 11 | 6 |
| `erp_logistica_pos` | ERP | 11 | 8 | 5 |
| `erp_logistica_recepcion` | ERP | 5 | 4 | 3 |
| `erp_logistica_ventas` | ERP | 21 | 17 | 10 |
| `escuela_natacion` | independiente | 52 | 52 | 14 |
| `fichador` | independiente | 21 | 19 | 5 |
| `firmas_digitales` | independiente | 6 | 6 | 3 |
| `flota` | independiente | 44 | 44 | 12 |
| `gastos` | independiente | 13 | 13 | 7 |
| `gestion_documental` (`gestdoc`) | independiente | 43 | 43 | 9 |
| `gestion_obras` | independiente | 237 | 236 | 47 |
| `gestor_rrss` | independiente | 93 | 93 | 22 |
| `gob_base` | NEX Obras | 25 | 25 | 8 |
| `gob_clientes360` | NEX Obras | 14 | 14 | 6 |
| `gob_compras` | NEX Obras | 39 | 39 | 11 |
| `gob_finanzas` | NEX Obras | 50 | 50 | 10 |
| `gob_ia` | NEX Obras | 23 | 23 | 5 |
| `gob_obras` | NEX Obras | 40 | 40 | 8 |
| `gob_postventa` | NEX Obras | 22 | 22 | 7 |
| `gob_presupuestos` | NEX Obras | 61 | 61 | 11 |
| `gob_reservas` | NEX Obras | 14 | 14 | 5 |
| `gob_rrhh` | NEX Obras | 50 | 50 | 12 |
| `gob_seguimientos` | NEX Obras | 32 | 31 | 5 |
| `google_bussines` | independiente | 87 | 87 | 18 |
| `hestiacp` | independiente | 13 | 13 | 7 |
| `horeca` | independiente | 13 | 13 | 5 |
| `hospitality_ops` | independiente | 47 | 42 | 13 |
| `imprenta_ops` | independiente | 33 | 30 | 18 |
| `informatica_ti` | independiente | 41 | 39 | 11 |
| `inventario` | independiente | 37 | 33 | 15 |
| `inventory_sat` | independiente | 12 | 12 | 7 |
| `landing_builder` | independiente | 9 | 8 | 4 |
| `mascotas` (`clientes_peludos`) | independiente | 31 | 24 | 13 |
| `modulo-prueba` (`modulo_prueba`) | independiente | 22 | 15 | 13 |
| `ofta_agenda` | OFTA | 49 | 48 | 19 |
| `ofta_core` | OFTA | 43 | 41 | 15 |
| `ofta_estadisticas` | OFTA | 19 | 18 | 14 |
| `ofta_exploraciones` | OFTA | 81 | 80 | 36 |
| `ofta_informes` | OFTA | 44 | 44 | 10 |
| `ofta_ingresos` | OFTA | 45 | 44 | 21 |
| `ofta_refractiva` | OFTA | 21 | 20 | 10 |
| `ofta_stock` | OFTA | 50 | 49 | 17 |
| `ofta_tratamientos` | OFTA | 59 | 58 | 19 |
| `ofta_urologia` | OFTA | 18 | 18 | 12 |
| `ofta_utilidades` | OFTA | 34 | 33 | 13 |
| `peluqueria_canina` | independiente | 17 | 16 | 13 |
| `proposals` | independiente | 11 | 11 | 7 |
| `proveedores` | independiente | 88 | 84 | 17 |
| `proyectos` | independiente | 85 | 85 | 18 |
| `real_estate` | independiente | 26 | 26 | 10 |
| `recursos_humanos` | independiente | 42 | 40 | 16 |
| `servicios_recurrentes` | independiente | 17 | 16 | 10 |
| `sistema_seguimientos` (`gestion_prospectos_clientes`) | independiente | 133 | 127 | 19 |
| `store_builder` | independiente | 28 | 28 | 12 |
| `taller_reparaciones` | independiente | 42 | 41 | 22 |
| `tarjeta_presentacion` | independiente | 6 | 7 | 4 |
| `time_tracker` | independiente | 13 | 12 | 8 |
| `voip_bridge` | independiente | 8 | 7 | 4 |
| `whatsapp_bridge` | independiente | 11 | 9 | 5 |
| `work_reports` | independiente | 36 | 33 | 12 |
| `workflow-planner` (`workflow_planner`) | independiente | 11 | 10 | 7 |
| `wp_connector` | independiente | 13 | 12 | 7 |

## Conclusión del barrido

La idea de mantener traducciones junto a cada módulo es correcta. La parte que debe
cambiar es el mecanismo: no conviene duplicar el CRM entero por idioma ni crear un
archivo monolítico por locale. El core necesita un runtime único y catálogos por
dominio; cada módulo conserva catálogos namespaced dentro de su paquete y hereda
resolución, fallback y formateadores del core. Las apps de otra tecnología mantienen
catálogos locales propios, pero comparten códigos BCP 47, precedencia y política de
fallback.
