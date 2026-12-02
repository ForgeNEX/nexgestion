# Internacionalización segura de NEXGestion

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **VIGENTE**. Contrato en papel, CERO ejecucion.
> Es de los pocos planes cuyos checkboxes no mienten: ninguna de las diez casillas esta
> marcada y el codigo lo confirma.
> Verificado por ausencia: `src/I18n/` no existe -es el corazon del plan-; `resources/` solo
> tiene `lang/es.php` y `schemas/theme-v2.schema.json`, sin un solo `.json` de dominio;
> 0 de 81 modulos tienen directorio `i18n/`; `crm_locale()`, `crm_t()`, `crm_module_t()` y
> `window.CRMI18n` tienen 0 definiciones -los unicos aciertos de `crm_t` son falsos positivos
> como `crm_tasks` y `crm_tickets`-; no hay comando de scaffold ni de diff en `bin/`,
> `tools/` ni `scripts/`.
> Un mes sin movimiento: ultimo commit `9e4ecba` (2026-08-07). Todo el trabajo posterior es
> de UI.
> DECISION PREVIA NECESARIA: el plan presupone 76 modulos y hoy hay 81; el orden de
> migracion por familias debe recalcularse antes de empezar.
> SIGUIENTE PASO EXACTO: aprobar el contrato y crear `src/I18n/` con `Locale` y `Translator`
> -cargador con lista blanca de rutas, sin construir rutas desde HTTP- mas pruebas de
> fallback, traversal y catalogo corrupto. Nada mas en ese lote.
> TAMANO: el mayor pendiente del repositorio. Piloto (tareas 1-5): runtime nuevo, 13
> catalogos de dominio core y selector con recarga. Total: ~39.400 lineas con texto espanol,
> 81 paquetes de modulo, 4 aplicaciones satelite con toolchains distintos y una fase RTL que
> toca 2.078 referencias direccionales en CSS.
<!-- /auditoria-planes -->

Estado: activo · Inicio: 2026-08-06
Inventario: `inventario-internacionalizacion-crm.md`

## Objetivo

Mantener `es-ES` como idioma fuente y fallback, permitir que un tenant y cada usuario
elijan una locale instalada (`en-US`, `ru-RU`, etc.) y traducir progresivamente core,
módulos y apps sin cambiar rutas, permisos, IDs, estados persistidos ni contenido del
usuario.

## Decisión arquitectónica

Se debe **extraer una capacidad i18n transversal al core** y hacer que las áreas y
módulos la consuman. El Scrapper conserva su runtime local y se alinea después; el
archivo de Valitron `resources/lang/es.php` queda separado.

- Usar etiquetas BCP 47 con guion: `es-ES`, `en-US`, `ru-RU`; no `esES`.
- Catálogos core en `resources/i18n/<locale>/<dominio>.json`: `common`, `shell`,
  `auth`, `dashboard`, `clients`, `prospects`, `tasks`, `calendar`, `configuration`,
  `portal`, `documents`, `mail` y los dominios que aparezcan al migrar. Un archivo no
  debe superar el límite acordado sin dividirse por responsabilidad.
- Catálogos de módulo en `modules/<directorio>/i18n/<locale>/<namespace>.json`.
  La namespace usa el slug de `manifest.json`; la ruta real la entrega
  `GestorModulos` y nunca se construye desde input HTTP.
- Mantener los literales españoles actuales del manifiesto como fallback compatible.
  Las claves derivadas usan IDs estables: `module.name`, `module.description`,
  `views.<id>.title`, `mounts.<id>.title`, `clickup_show.<view>.label` y equivalentes
  para móvil. No persistir traducciones en la tabla `modules`.
- Exponer una API pública pequeña: `crm_locale()`, `crm_t()`, `crm_module_t()` y
  formateadores de fecha, número, porcentaje y moneda. PHP usa `ext-intl` y fallback
  seguro; JavaScript consume `window.CRMI18n`, `Intl.*` y catálogos registrados por
  la vista/fragmento, sin exponer rutas físicas de módulos.
- Precedencia staff: `user_settings.ui_locale` → `settings.app_locale` → `es-ES`.
  Portal/público: preferencia autenticada o cookie válida → locale del tenant →
  `es-ES`. Jobs, correo y PDF reciben locale explícita en su payload/contexto.
- Cambiar idioma persiste la preferencia y realiza una recarga completa controlada.
  Es la opción segura para no mezclar fragmentos HTMX antiguos y nuevos.
- Las claves faltantes, catálogos inválidos o placeholders incompatibles degradan a
  `es-ES`; nunca impiden abrir una pantalla o activar un módulo.
- Slugs, permisos, rutas, códigos API, estados y valores fiscales no se traducen.
  Sus labels sí. El contenido creado por usuarios/tenants tampoco se traduce de forma
  automática.
- No usar Google Translate sobre el DOM ni traducción automática en runtime.

## Método para crear un idioma

Un comando del core debe crear la estructura de una locale desde `es-ES` conservando
las claves y dejando valores vacíos/marcados como pendientes. El runtime trata vacío
como ausente y aplica fallback; el validador compara claves, placeholders y formato.
La locale sólo aparece en el selector cuando los namespaces core obligatorios están
completos. Un módulo puede faltar y caer a español sin ocultarse ni romperse.

Las apps satélite conservan catálogos propios porque sus toolchains son distintas:

- Flutter: `flutter_localizations` + `intl` + ARB/gen_l10n. Los módulos dinámicos
  reciben títulos ya localizados por la API usando la locale del token/header.
- Modules Lab: catálogos por namespace con `next-intl` o equivalente nativo de Next.
- Control Plane: gettext/Babel para Python/Jinja.
- Scrapper: evolucionar `LanguageManager`, normalizar BCP 47 y dividir su catálogo
  de 1.353 claves por áreas sin romper `lang.get()` durante la transición.

## Plan de ejecución

- [ ] 1. Congelar el contrato i18n en arquitectura y módulos: estructura de
  catálogos, claves, precedencia, fallback, separación texto/dato y API pública. →
  Verificar: ADR/contrato revisado, ejemplos core/módulo y ninguna ruta o ID cambia.
- [ ] 2. Implementar `src/I18n/` con resolución de locale, loader seguro, caché,
  placeholders y formateadores; añadir health check de `ext-intl` y feature flag de
  desactivación. → Verificar: unit tests de fallback, plural/placeholder, traversal,
  catálogo corrupto y coste de carga.
- [ ] 3. Crear herramientas de catálogo: scaffold de locale, diff de claves,
  placeholders, vacíos, duplicados, cobertura y detector de nuevos literales en
  scopes migrados. → Verificar: `es-ES` es completo; un `en-US` incompleto cae a
  español y no puede publicarse por error.
- [ ] 4. Integrar locale de tenant/usuario y selector con recarga completa; propagar
  `lang`, `dir` y contexto a shell, HTMX, portal y superficies públicas. → Verificar:
  dos usuarios del mismo tenant pueden usar idiomas distintos sin contaminar sesión,
  caché ni URL.
- [ ] 5. Migrar un piloto core vertical: login/recuperación, shell/navegación,
  dashboard y una ruta HTMX con acción/feedback. Mantener snapshots españoles. →
  Verificar: `es-ES` conserva salida y flujo; `en-US` cambia shell, fragmento y error
  de servidor; rollback por flag restaura el comportamiento previo.
- [ ] 6. Extender el contrato a manifest y módulos con resolución tardía. Pilotos:
  `modulo-prueba`, `gob_base`, `ofta_core`, `erp_logistica_catalogo` y una superficie
  pública de `taller_reparaciones`. → Verificar: ZIP sigue instalable, navegación y
  permisos conservan IDs, falta de catálogo usa literal español y los validadores de
  manifiesto permanecen en verde.
- [ ] 7. Migrar formateadores y salidas: CoreDatepicker/FullCalendar, fechas, números,
  moneda, correo, push, PDF/HTML y CSV stock. La locale viaja con jobs y destinatario.
  → Verificar: formatos `es-ES`, `en-US` y `ru-RU`, reintentos de jobs deterministas y
  documentos fiscales sin alterar importes/códigos.
- [ ] 8. Migrar core por dominios y módulos por dependencias: core crítico; OFTA desde
  `ofta_core`; NEX Obras desde `gob_base`; ERP desde catálogo; independientes por
  riesgo/tamaño. → Verificar por lote: cobertura, lint, contratos HTMX/API, smoke de
  vistas, correo/PDF si aplica y ausencia de nuevos literales en scopes cerrados.
- [ ] 9. Internacionalizar Flutter, Labs, Control Plane y Scrapper con sus runtimes
  locales y el mismo contrato de locale/fallback. → Verificar: cambio persistente,
  API dinámica de módulos, builds/tests de cada producto y español intacto.
- [ ] 10. Ejecutar cierre transversal en SQLite/MySQL y tenants piloto: rendimiento,
  caché, accesibilidad, expansión de texto, búsquedas Unicode y observabilidad de
  claves faltantes sin datos sensibles. RTL se publica sólo tras su auditoría CSS. →
  Verificar: canary, métricas de misses, rollback ensayado y aprobación por lote.

## Orden recomendado de idiomas

1. `es-ES`: extraer el texto actual sin cambiar comportamiento.
2. `en-US`: valida pluralización, expansión/contracción y contratos internacionales.
3. `ru-RU`: valida cirílico, pluralización más compleja y fuentes/exportaciones.
4. Una locale RTL sólo después de migrar propiedades direccionales y probar PDFs,
   tablas, calendarios, overlays y módulos.

## Compuertas de seguridad

- Primera entrega sin migración destructiva de datos: `settings` y `user_settings`
  ya permiten guardar las dos preferencias.
- Feature flag global y allowlist de locales por tenant; ninguna locale incompleta se
  publica automáticamente.
- Fallback en cada lookup, no sólo al arrancar, y registro agregado de misses sin
  parámetros ni contenido sensible.
- Catálogos cacheados por `(locale, namespace, versión)`; invalidación por despliegue
  o actualización de módulo.
- No cambiar en el mismo lote códigos de estado, esquema de permisos, rutas o payloads
  API. Si se normalizan estados, será otra iniciativa con migración propia.
- Cada lote es reversible retirando la locale o desactivando i18n; `es-ES` y los
  literales legacy permanecen disponibles hasta cerrar toda la migración.

## Criterios de cierre

- El selector cambia idioma de forma persistente y coherente tras una recarga.
- Core, módulos instalados y superficies salientes usan la misma locale resuelta.
- Un idioma o catálogo ausente nunca genera error fatal ni oculta capacidades.
- Las traducciones viven con su dueño: core por dominio, módulo dentro de su paquete,
  app satélite dentro de su producto.
- CI impide claves faltantes, placeholders incompatibles y nuevos literales en áreas
  declaradas como migradas.
- Español mantiene contratos, flujos, importes, datos y resultados funcionales.

## Siguiente paso exacto

Revisar y aprobar este contrato. Después ejecutar únicamente las tareas 1–3 y un
piloto `es-ES` sin selector público; no iniciar la migración de los 76 módulos hasta
que fallback, herramientas y rollback estén demostrados.
