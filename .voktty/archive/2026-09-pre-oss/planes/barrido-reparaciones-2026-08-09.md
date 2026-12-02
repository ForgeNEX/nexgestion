# Barrido de estabilidad y seguridad — 2026-08-09

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **SUPERADO / HISTORICO**. Cerrado y archivado.
> Sus cifras de linea base son de 2026-08-09 y YA NO SON REPRODUCIBLES: decia "77 manifiestos"
> y hoy son 81; decia "88 PASS, 5 FAIL de 93 runners" y hoy hay 229 ficheros de prueba en
> `tests/`. Dejarlo en `activos/` induce a error a quien lo lea como estado presente.
> Su contenido vivo ya migro: `registro-hallazgos-mantenimiento.md:22-26` confirma que
> `MNT-20260809-001` lo reconcilio y materializo alli solo lo abierto. Ese es el documento de
> estado; este es la fuente historica.
> Sus entregas existen y estan verificadas: `tests/smoke/http_error_radar.php` (RPR-014),
> `tests/app_base_path_contract_test.php` (RPR-012/015),
> `tests/error_experience_runtime_integration_test.php` (RPR-017). Los ocho ficheros de
> prueba que cita existen todos.
> HERENCIA PENDIENTE, trasladada a `registro-hallazgos-mantenimiento.md`: los dos candidatos
> que dejo sueltos sin ID. Uno sigue roto en codigo (`views/tareas.php:3064`, importador CSV
> de Tareas); el otro es `view=correo`.
<!-- /auditoria-planes -->

## Estado y alcance

Primera ejecución diagnóstica del
[`plan-reparaciones-dirigidas-multimodelo.md`](plan-reparaciones-dirigidas-multimodelo.md).
El barrido cubre sintaxis, pruebas, contratos HTTP, superficies web raíz,
dependencias, caché, primitives y señales de monolito. No se han aplicado
correcciones de aplicación ni se han ejecutado payloads mutantes contra una
base real.

Rama observada: `feature/corechat-publication-visual`. El worktree ya contenía
cambios en Configuración, CorePines, pruebas y continuidad; quedan fuera de los
paths permitidos de todos los lotes hasta que su autor los cierre.

## Línea base ejecutada

| Control | Resultado |
| --- | --- |
| PHP lint en `src/`, `api/`, `actions/`, `views/`, `public/` y `mounts/` | PASS |
| `node --check` sobre JavaScript core no vendorizado | PASS |
| Pruebas JavaScript | 2/2 PASS |
| Runners PHP | 88 PASS, 5 FAIL de 93 |
| OpenAPI | externa 208/209 documentadas, agent 46/46, staff 56/56, portal 18/18, companion 2/2; sin rutas runtime ausentes |
| Endpoints públicos | 57/57 declarados; 20 mutantes |
| Alias públicos | 57/57 cubiertos por 76 manifiestos |
| Dispatchers | 7/7 gestionados, sin warnings |
| Manifiestos | 77 válidos |
| Guard CoreList | 11/11 superficies PASS |
| `git diff --check` | PASS |

Segundo pase HTTP aislado (SQLite temporal, sin datos reales): 19 superficies
públicas/core, 133 rutas GET únicas extraídas de OpenAPI y 13 assets locales.
Tras las correcciones `RPR-20260809-012/013`, el radar terminó con 23/23
comprobaciones PASS y el log no recibió nuevas excepciones.

Los cinco fallos PHP se aislaron como deriva de pruebas o fixtures; no hay
evidencia de que el comportamiento runtime correspondiente esté roto.

## Hallazgos validados

### RPR-20260809-001 — smoke CoreChat ubicado en la raíz

- **Estado/modelo:** cerrado como limpieza pequeña por `gpt-5.6-luna high`; no
  es un defecto del CRM.
- **Evidencia:** `scratch_test.php` era una línea de smoke con un bootstrap ya
  inexistente, identidad fija y llamada a `corechat_create_channel()`.
- **Corrección aplicada:** movido a
  `tests/smoke/corechat_create_channel_smoke.php`, adaptado al bootstrap actual
  y protegido como ejecución manual CLI que exige `--execute`.
- **Despliegue:** antes sí entraba en Docker porque la imagen copia la raíz; al
  vivir bajo `tests/`, queda excluido por `.dockerignore`.

### RPR-20260809-002 — smoke SQL de imprenta ubicado en la raíz

- **Estado/modelo:** cerrado como limpieza pequeña por `gpt-5.6-luna high`; no
  se trata como reparación del runtime.
- **Evidencia:** `run_sql.php` era una utilidad puntual que aplicaba
  `modules/imprenta_ops/db/consumables_update.sql` sobre la base configurada.
- **Corrección aplicada:** movido a
  `tests/smoke/imprenta_consumables_schema_smoke.php`, con rutas actuales,
  ejecución exclusiva por CLI y confirmación explícita `--execute`.
- **Despliegue:** queda fuera de la imagen Docker al residir bajo `tests/`.

### RPR-20260809-003 — lock Composer con avisos de seguridad vigentes

- **Estado/modelo:** aplazado por decisión del 2026-08-09; riesgo de cadena de
  suministro conocido, fuera del barrido actual. Una auditoría futura dedicada
  se asignará a `gpt-5.6-sol high`.
- **Evidencia:** `composer audit --locked` devuelve advisories para siete
  paquetes: `aws/aws-sdk-php`, `dompdf/dompdf`, `guzzlehttp/guzzle`,
  `guzzlehttp/psr7`, `mtdowling/jmespath.php`,
  `phpoffice/phpspreadsheet` y `web-token/jwt-library`.
- **Versiones directas relevantes:** AWS SDK `3.300.0` frente a `3.391.1`,
  Dompdf `2.0.8` frente a `3.1.6` y PhpSpreadsheet `5.7.0` frente a `5.9.0`.
- **Exposición observada:** PhpSpreadsheet sólo aparece como writer en el
  exportador común; no se encontró reader de hojas subidas. AWS se usa en el
  driver S3. Guzzle se usa transitivamente y en el cliente AEAT. Dompdf procesa
  HTML generado en informes, facturación, contratos y módulos. Esta revisión
  reduce falsos positivos, pero no permite ignorar el lock vulnerable.
- **Auditoría futura:** volver a generar advisories, separar dependencias
  directas/transitivas y caracterizar PDF/S3/WebPush/AEAT antes de proponer
  actualizaciones. No ejecutar `composer update` dentro de reparaciones del
  código propio ni considerar el riesgo cerrado por quedar aplazado.

### RPR-20260809-004 — baseline NPM con 25 vulnerabilidades

- **Estado/modelo:** aplazado por decisión del 2026-08-09; riesgo de cadena de
  suministro conocido, fuera del barrido actual. Una auditoría futura dedicada
  se asignará a `gpt-5.6-sol high`.
- **Evidencia:** `npm audit --json` informa 25 vulnerabilidades: 6 altas,
  18 moderadas y 1 baja, sin críticas. Los directos afectados incluyen
  `@excalidraw/excalidraw`, `cal-heatmap`, `jspdf`, `jspdf-autotable`,
  `tailwindcss` y `esbuild`; varios no tienen fix automático disponible.
- **Exposición observada:** Excalidraw se compila en
  `assets/js/whiteboards-excalidraw.bundle.js`; Tailwind y esbuild son tooling,
  mientras jsPDF y CalHeatmap son dependencias runtime.
- **Auditoría futura:** regenerar el baseline, separar tooling de runtime,
  mapear cada advisory al bundle publicado y probar build/whiteboards/PDF antes
  de actualizar o sustituir paquetes. No ejecutar `npm audit fix` ni upgrades
  globales dentro del barrido de funciones propias.

### RPR-20260809-005 — deserialización de caché permite objetos PHP

- **Estado/modelo:** cerrado por `gpt-5.6-terra high`; gravedad media y
  condicionada a manipulación previa de Redis o de `storage/cache`.
- **Evidencia:** `FileCache` y `RedisCache` llaman `unserialize()` sin
  `allowed_classes => false`. Los consumidores encontrados guardan escalares y
  arrays de sesión, rate limit, idempotencia, estadísticas y metadatos; no se
  encontró una necesidad actual de reconstruir objetos.
- **Impacto:** si un actor logra envenenar el backend de caché, una lectura puede
  instanciar clases disponibles y ampliar el impacto mediante gadget chains.
- **Corrección:** `SerializedCachePayload` centraliza `allowed_classes=false`,
  valida forma canónica y valores sin objetos/recursos ni profundidad excesiva.
  File/Redis tratan datos inválidos como miss sin warnings; la regresión cubre
  escalares, arrays, corruptos, trailing data, sobres y `__wakeup` bloqueado.

### RPR-20260809-006 — contratos SPA conservan `HX-Redirect` obsoleto

- **Estado/modelo:** cerrado por `gpt-5.6-luna high`; deriva de pruebas.
- **Evidencia:** `tests/espacios_shell_contract_test.php` y
  `tests/prospect_conversion_redirect_contract_test.php` fallan porque buscan
  `HX-Redirect`. `FRAMEWORK.md`, `CORE.md`, `RUTAS_CONTRATOS.md` y el router
  actual exigen `HX-Retarget`, `HX-Reswap` y `HX-Push-Url` para cambios internos
  de contexto.
- **Causa:** pruebas no actualizadas tras cerrar el contrato SPA global.
- **Corrección:** las dos regresiones comprueban la tríada SPA y el render del
  fragmento. `router.php` no cambió y `scroll_preservation_contract_test.php`
  confirma que no reaparece el hard refresh.

### RPR-20260809-007 — prueba de permiso acoplada a un literal único

- **Estado/modelo:** cerrado por `gpt-5.6-luna high`; deriva de prueba.
- **Evidencia:** `tests/permissions_contract_test.php` exige literalmente
  `crm_core.usuarios.eliminar`. La acción selecciona de forma explícita entre
  ese permiso y `crm_core.configuracion_usuarios.eliminar` según la vista y
  llama al mismo guard con el resultado.
- **Causa:** aserción textual que no representa las dos rutas autorizadas.
- **Corrección:** la prueba caracteriza los permisos de Usuarios y
  Configuración y verifica que el resultado de ambos pasa por
  `core_action_require_permission()`. El runtime no cambió.

### RPR-20260809-008 — prueba de Temas no entiende fallback CSS válido

- **Estado/modelo:** cerrado por `gpt-5.6-luna high`; deriva de prueba.
- **Evidencia:** el único fallo de `themes_contract_test.php` trata
  `--ds-component-card-shadow-hover` como obligatorio, aunque el runtime declara
  `var(--ds-component-card-shadow-hover, var(--ds-component-card-shadow))`.
  Atlas define correctamente `component.card.shadow`.
- **Causa:** el extractor considera cualquier primer argumento de `var()` una
  obligación, incluso cuando existe fallback compilado.
- **Corrección:** el extractor exige variables `var(--ds-...)` sin fallback y
  mantiene la obligación del último token en cadenas anidadas. Una aserción
  explícita conserva el fallback hover→sombra base; CSS/runtime no cambiaron.

### RPR-20260809-009 — fixture móvil de VeriFactu quedó detrás del esquema

- **Estado/modelo:** cerrado por `gpt-5.6-sol high`; deriva de fixture fiscal.
- **Evidencia:** `verifactu_mobile_draft_test.php` crea `billing_invoices` sin
  `client_id`; `VerifactuService::createDraft()` ya inserta esa columna y la
  migración `20260803_000106_add_billing_client_link.sql` la incorpora. El fallo
  ocurre antes de validar los totales esperados 200/42/242.
- **Corrección:** la SQLite de prueba incluye `client_id` y verifica que queda
  `NULL` sin enlace. Se mantienen totales 200/42/242, líneas/desglose y ausencia
  de huella/XML/QR. La integración de cola usa ahora un P12 temporal real en
  vez de presentar `config.php` como certificado y no contacta AEAT.

### RPR-20260809-010 — inventario de monolitos desactualizado

- **Gravedad/modelo:** media de mantenibilidad, estructural,
  `gpt-5.6-sol high` cuando se active un lote.
- **Evidencia:** `REFACTOR_MONOLITOS.md` aún cifra `GestorModulos` en unas 3.658
  líneas; el barrido actual mide 7.528 líneas, 174 funciones y una función
  máxima de 447 líneas. Le siguen `AgentActionService` con 5.375 líneas/223
  funciones y `AgentManifestRegistry` con una función de 1.857 líneas.
- **Vistas prioritarias actuales:** `prospectos.php` 5.785 líneas,
  `tareas.php` 5.189, `configuracion_triggers.php` 4.730 y
  `gestion_facturacion.php` 4.637. El informe de vistas se regeneró en
  `storage/reports/refactor-audit.{md,json}`.
- **Decisión:** no refactorizar durante este barrido. Actualizar primero el plan,
  crear pruebas de caracterización y extraer una responsabilidad por lote.

### RPR-20260809-011 — siguiente familia vanilla para CorePines

- **Gravedad/modelo:** oportunidad media, `gpt-5.6-terra high`.
- **Evidencia:** el inventario registra 103 archivos con marcadores de modal y el
  auditor de selectores devuelve 1.411 `select_plain`; estas cifras no equivalen
  a 1.514 defectos y requieren clasificación.
- **Reconciliación `MNT-20260809-001`:** crear/editar/ver ya usa Modal CorePines
  y tiene regresión 6/6. Permanecen tres overlays vanilla: invitar, perfil y
  eliminar. El estado actual y su división en lotes viven en
  `registro-hallazgos-mantenimiento.md`; no se migran juntos.
- **Avance `MNT-20260809-003/007/008`:** invitación, perfil y eliminación usan
  Modal CorePines `settings`/`settings/wide`; se conservan permisos, HTMX/GET,
  CoreSelect o renderer seguro según el flujo, con regresiones focales GREEN.
  `RPR-011` queda resuelto sin cambiar la transferencia backend.

### RPR-20260809-012 — redirecciones rotas desde entry points raíz

- **Estado/modelo:** cerrado por `gpt-5.6-sol high`; defecto transversal.
- **Reproducción:** `GET /labs_sso.php` y `GET /twofa_setup.php` sin sesión
  emitían respectivamente `/labs_sso.php/login.php` y
  `/twofa_setup.php/login.php`.
- **Causa:** `app_base_path()` reconocía entry points mediante una lista manual
  y los ficheros recientes no estaban incluidos.
- **Corrección:** el primitive detecta entry points PHP físicos en la raíz por
  `SCRIPT_FILENAME`; conserva subcarpetas y mantiene los casos especiales de
  aliases/dispatchers. Regresión: `tests/app_base_path_contract_test.php`.
- **Evidencia final:** ambas rutas redirigen a `/login.php` y su destino termina
  en 200 dentro del radar.

### RPR-20260809-013 — firma pública escala a 500 sin módulo contracts

- **Estado/modelo:** cerrado por `gpt-5.6-luna high`; causa localizada.
- **Reproducción:** `GET /contracts_sign.php` sobre un tenant sin
  `mod_contracts` terminaba en PDOException al ejecutar `ALTER TABLE`.
- **Causa:** el entry point llamaba a `contracts_ensure_schema()` antes de
  comprobar la instalación del módulo o validar el token.
- **Corrección:** guardia de tabla/módulo, schema no-op si la tabla no existe,
  404 cuando la capacidad no está disponible y 400 para tokens ausentes o con
  formato inválido. No se crean tablas desde la superficie pública.
- **Evidencia final:** smoke aislado 404 sin módulo, token válido 200 en fixture
  instalada y regresiones de contratos/firmas PASS.

### RPR-20260809-014 — radar HTTP no mutante reutilizable

- **Estado/modelo:** cerrado por `gpt-5.6-terra high`, con corrección puntual de
  falso positivo por `gpt-5.6-luna high`.
- **Entrega:** `tests/smoke/http_error_radar.php` recorre páginas, JSON, errores,
  redirecciones mismo origen y assets mediante GET/HEAD, sin credenciales ni
  dependencia de Playwright/cURL.
- **Regresiones:** contrato unitario de 12 aserciones e integración con servidor
  fixture. Reconoce el ID HTML como texto, markup semántico o cabecera, pero
  rechaza valores vacíos.

### RPR-20260809-015 — sesión anidada construye una redirección inválida

- **Estado/modelo:** cerrado por `gpt-5.6-sol high`; primitive transversal.
- **Reproducción:** `GET /actions/security/session.php` sin autenticación
  devolvía `redirect_url=/actions/security/session.php/login.php`.
- **Causa:** `app_base_path()` solo retiraba entry points raíz conocidos y no
  podía resolver un fichero PHP físico anidado dentro del CRM.
- **Corrección:** el primitive retira el sufijo relativo completo entre la raíz
  física del proyecto y `SCRIPT_FILENAME`; aliases y dispatchers conservan sus
  fallbacks. Regresión directa en `tests/app_base_path_contract_test.php`.

### RPR-20260809-016 — el endpoint de sesión pierde causa y trazabilidad

- **Estado/modelo:** cerrado por `gpt-5.6-sol high`; autenticación transversal.
- **Reproducción:** el JSON 401 no incluía IDs de trazabilidad y una cookie de
  sesión caducada respondía `unauthenticated` en vez de
  `idle_timeout_expired`.
- **Causa:** `auth_get_current_user()` destruía la sesión expirada antes de que
  el endpoint pudiera clasificarla; el helper JSON tampoco aplicaba el contrato
  de error común.
- **Corrección:** lectura previa y de solo lectura del estado de política, más
  `request_id`/`correlation_id` seguros en cuerpo y cabeceras. No se revive ni
  prolonga la actividad de la sesión.

### RPR-20260809-017 — integración aislada de errores runtime

- **Estado/modelo:** cerrado por `gpt-5.6-terra high`, revisado por Sol.
- **Entrega:** `tests/error_experience_runtime_integration_test.php` levanta
  servidor, router, SQLite, sesiones, caché y logs temporales; no usa tenant ni
  datos reales.
- **Cobertura:** 401 JSON y HTMX, expiración real, excepción HTMX 500 sin fuga,
  correlación del `request_id` con log interno y reporte firmado con SMTP
  custom forzado a `127.0.0.1` cerrado que responde 503 seguro.

### RPR-20260809-018 — excepciones CLI renderizan HTML y ocultan el fallo

- **Estado/modelo:** cerrado por `gpt-5.6-sol high`; frontera transversal.
- **Reproducción:** una excepción en `verifactu_queue_integration_test.php`
  terminaba mostrando la pantalla HTML 500 y el proceso devolvía código 0.
- **Causa:** el manejador global negociaba siempre una respuesta HTTP incluso
  bajo `PHP_SAPI=cli`.
- **Corrección:** excepciones/fatales CLI registran el detalle interno, escriben
  un mensaje breve con `request_id` a STDERR y terminan con código 1. La
  integración dedicada comprueba código, ausencia de HTML y correlación.

## Falsos positivos descartados

- `install.php` redirige a `index.php` cuando `CRM_INSTALLED=true`; no se trata
  como instalador reejecutable en un tenant instalado.
- Las 696 coincidencias genéricas de `exec()` son mayoritariamente
  `PDO::exec`, no ejecución de comandos del sistema.
- Los patrones de secretos revisados contienen nombres de variables, tokens
  recibidos en runtime o URLs; no se confirmó una credencial hardcodeada.
- Los aliases Tooltip señalados por un inventario anterior ya usan
  `data-tooltip-content` y tienen regresión contractual; el documento debe
  dejar de presentarlos como defecto pendiente.
- No se confirmó SQL injection, command injection ni XSS explotable en esta
  primera pasada. Los usos de `innerHTML` necesitan análisis por origen; no se
  han convertido en hallazgo sólo por coincidencia textual.
- El primer bootstrap SQLite aplazó una vez la migración de permisos de Booking
  hasta registrar el módulo y la aplicó en la siguiente petición. No produjo
  5xx ni quedó pendiente; se conserva como señal de orden de migraciones, no
  como fallo runtime confirmado en este lote.

## Orden de corrección propuesto

1. Luna: `RPR-20260809-001/002` cerrados como reubicación de smokes manuales.
2. Luna: `RPR-20260809-006/007/008` cerrados como derivas contractuales.
3. Sol: `RPR-20260809-009/018` cerrados con regresiones fiscales y CLI.
4. Terra: `RPR-20260809-005` cerrado con compatibilidad de caché probada.
5. Composer/NPM: aplazados a una auditoría futura independiente; reabrir antes
   solo ante un advisory crítico o explotabilidad confirmada en una superficie
   publicada.
6. Terra/Sol: continuar primitives y monolitos sólo después de cerrar los
   cambios locales de Configuración y crear caracterización.

## Siguiente decisión

`MNT-20260809-001–008` cerró el ciclo de Usuarios sobre listado y modales.
`MNT-20260809-009` seleccionó Prospectos sin tocar runtime y abrió tres
hallazgos acotados. `MNT-20260809-010` cerró el XSS persistido en etiquetas
(`RPR-021`, `RESOLVED`) mediante JSON seguro en contexto script y DOM
controlado. `MNT-20260809-011` cerró el error de consulta confundido con vacío
(`RPR-022`, `RESOLVED`) mediante el estado CoreList ya probado en Usuarios y un
fixture SQLite que ejecuta el bloque SQL real. `MNT-20260809-012` migró
únicamente `#prospects-tags-modal` a CorePines `settings/wide`, preservando CRUD
y DOM seguro. `MNT-20260809-013` migró sólo
`#prospect-quick-activity-modal`, preservando `add_interaction`, el prospecto
seleccionado, HTMX, CoreSelect y CoreDatepicker. `RPR-023` sigue abierto con
cuatro overlays restantes. `MNT-20260809-014` migró sólo
`#prospect-routes-modal`, preservó guardado/JSON/edición/drag y añadió
reordenado por teclado. `RPR-023` sigue abierto con tres overlays restantes. El
`MNT-20260809-015` migró sólo `#prospect-quick-representative-modal`, conservó
alta/asignación, máscaras, CoreSelect y Tagify, añadió formulario/feedback
accesible y separó éxito de error HTTP/JSON. `RPR-023` sigue abierto con dos
overlays restantes. `MNT-20260809-016` migró sólo
`#prospects-import-modal`, conservó multipart/CoreFilePond y corrigió el cierre
para exigir éxito HTTP y de negocio; el resultado compartido distingue éxito
de incidencias. `RPR-023` sigue abierto con un único overlay restante. El
`MNT-20260809-017` caracterizó y migró el complejo `#prospect-modal` con Sol
`high`, conservó estados/primitives/HTMX y corrigió la sincronización async de
notas antes del submit. `RPR-023` queda `RESOLVED`: 6/6 overlays consumen
CorePines y el ciclo 3 termina sin trabajo parcial.

El radar paralelo confirmó dos candidatos fuera de esta frontera: el enlace
del sidebar a `view=correo` cae en 404 por falta de registro GET y el importador
CSV de Tareas cierra su overlay también cuando la respuesta falla. Deben
revalidarse y recibir IDs en otra selección; no se mezclan con Prospectos.

`RPR-20260809-003/004` siguen diferidos; el radar de staging continúa pendiente
de una URL autorizada y `RPR-20260809-010` se aplaza a otro ciclo.
`RPR-20260809-011/019/020` quedaron resueltos. La evidencia del cierre de lista
y modales vive en
`registro-hallazgos-mantenimiento.md` y `plan-mantenimiento-continuo.md`.
