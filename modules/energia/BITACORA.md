# Bitacora

## 2026-09-24 — Formulario de tarifas

- `views/tarifas.php` adopta CoreForm/CoreSelect/CoreChoice en alta y edición;
  los filtros compactos también consumen CoreForm. Comercializadora conserva
  PineUI buscable y no cambian los nombres enviados, la acción/target HTMX, los
  tabs ni la lógica que habilita campos por suministro.
- `tools/tarifas_uix_render_test.php` renderiza ambos formularios sobre SQLite
  en memoria y protege inventario de payload, IDs ocultos, etiquetas, mounts y
  tabs. El censo del módulo baja 557 → 524 sin rebaseline. PHP lint, test,
  contrato CorePines previo, guard JS/Alpine y diff-check pasan; falta smoke
  visual autenticado.
- Siguiente paso exacto: revisar `modules/proveedores/views/perfil.php`, la vista
  limpia con más botones sin primitive (25; además 6 campos), junto a sus
  acciones/callers, Alpine, permisos y pruebas; después proteger el render antes
  de normalizarla. Excluir `modules_lab/` y `docker/`.

## 2026-09-24 — Expediente contractual

- Hecho: `views/contract_detail.php` migra 12 campos visibles, 22 acciones,
  18 badges y estados/alertas/etiquetas a primitives y roles semánticos Core.
  Conserva colores de dominio validados y geometría funcional de CorePines,
  tabs Alpine, permisos, rutas, payloads y destinos HTMX.
- Pasa el contrato UIX focal, PHP lint, guardia JS, auditoría y diff-check; la
  vista queda sin hallazgos y Energía baja 641 → 557, sin rebaseline. El test de
  catálogo sigue fallando con error interno no controlado (`74a24ac8b8ac279d`),
  también reproducido antes del cambio; smoke autenticado/visual pendiente.
- Siguiente paso exacto: inspeccionar documentación local, contrato, callers y
  pruebas de `modules/proyectos/views/detalle.php` (55 hallazgos estrictos: 43
  campos, 8 botones, 4 badges) antes de editar. Excluir `modules_lab/` y
  `docker/`.

## 2026-09-24 — Panel de contratos

- Hecho: 22 controles visibles, acciones, badges, modos Lista/Kanban/Papelera
  y seis KPI usan primitives oficiales; CoreKpiCard recibe tonos semánticos,
  y los cuatro avisos/filtros cromáticos usan pieles Core. El contrato focal
  cubre bindings y conteos, y el auditor no detecta desviaciones en la vista.
- Se preservan filtros y valores, permisos, rutas y targets HTMX, CoreSelect,
  CoreDatepicker, CoreList v1, lazy fragments, tabla y refresh. Lint UIX, test,
  guardia JS y diff-check pasan; módulo 699 → 641, baseline intacta. El test de
  catálogo sigue devolviendo error interno no controlado (ID
  `446608c3bff3561d`); smoke autenticado/visual pendiente.
- Siguiente paso exacto: inspeccionar contrato, llamadores y pruebas de
  `views/contract_detail.php` (84 hallazgos) y clasificar sus campos, acciones,
  insignias y paleta antes de editar. Excluir `modules_lab/` y `docker/`.

## 2026-09-24 — Formulario contractual

- Hecho: los 41 controles visibles adoptan `ui_field_classes()` con sus
  variantes de select, elección, textarea e IBAN mono. Las 14 declaraciones
  fuente de acciones consumen `ui_button_classes()` y la insignia de cambios
  conserva su geometría con `ui_badge_skin_classes()`. La plantilla dinámica
  genera cinco opciones de solicitud desde una declaración `choice`.
- Se preservan el despacho dinámico `create_contract`/`save_contract`, campos,
  valores, permisos, fases/scroll, CoreSelect, CoreDatepicker, CoreFilePond,
  `#main-content`, multipart y contratos de creación de cliente. El test UIX
  añade cobertura para cantidades y bindings; lint, test y diff-check pasan.
  Auditoría: formulario sin hallazgos de campo/botón/insignia, módulo 757 → 699,
  sin rebaseline. Quedan avisos/paletas y estados JS semánticos en triage; smoke
- Siguiente paso exacto: inspeccionar callers y contrato de
  `views/panel.php` (45 hallazgos estrictos), clasificar sus controles y estados
  antes de editar. Preservar cambios existentes; excluir `modules_lab/` y
  `docker/`.

## 2026-09-24 — Detalle de liquidaciones

- Hecho: `views/liquidacion_detalle.php` migra los campos detectados a
  `ui_field_classes()`, las acciones a `ui_button_classes()`, las insignias a
  tonos semánticos y la paginación a `ui_selectable_classes()` con
  `aria-current`. El toolbar dinámico también compone primitives antes de
  renderizar HTML. Se preservan `id`, filtros (`line_*`, `account_focus`), los
  seis `actions` del manifiesto, permisos, `hx-get`/`hx-post`, targets y
  respuestas.
- Verificación: contrato `tools/uix_v2_contract_test.php`, PHP lint y
  `git diff --check` pasan. Vista: 55 → 0 hallazgos estrictos no cromáticos;
  módulo: 814 → 757, sin rebaseline. Quedan paletas de comparativas, alertas y
  feedback para clasificar; smoke autenticado/visual pendiente.
- Siguiente paso exacto: leer contrato, README y callers de
  `google_bussines/views/listing.php` y clasificar sus 27 campos y 116 paletas
  antes de editar. Excluir `modules_lab/` y `docker/`.

## 2026-09-23 — Normalización de Operaciones y modal Crear cliente

- Hecho: en `views/operaciones.php`, se migraron los tres filtros CoreSelect,
  dos fechas CoreDatepicker y trece acciones con chrome a primitivas oficiales;
  los contadores conservan severidad como badges. Se preservan selección,
  parámetros, targets y condiciones HTMX. Auditoría: total 844 → 832 y cero
  hallazgos de campo/botón en Operaciones. El modal «Crear cliente» en
  `views/form.php` normaliza 18 controles visibles: cuatro selects, trece
  campos text y un IBAN mono. Conserva representantes en PineUI, máscara,
  nombres y envío. Auditoría estricta total 832 → 814 (campos 302 → 284),
  baseline intacta. Pasa el contrato UIX y las regresiones JS de clientes y
  suministro.
- Pendiente: cuatro botones HTMX de títulos multilínea en Operaciones y campos
  estáticos condicionados por servicio/titular en el formulario contractual. Graphify
  sugirió una fábrica `campo()` que no existe: la búsqueda en todo el módulo
  confirma que no hay tal función; no crear un wrapper por esa inferencia. El
  módulo mantiene 302 campos y 146 botones en otras superficies; baseline intacta.
- Siguiente paso exacto: clasificar las detecciones de paleta de
  `crm_gestion_obras/views/proyecto_detalle.php` por semántica; no transformar
  tonos de severidad, progreso, hitos ni datos configurables.

## Estado actual
- `energia` ya funciona como mini-CRM sectorial autocontenido dentro del CRM.
- Energía ya publica cuatro informes en el Centro de Informes, organizados por contratos, operaciones y liquidaciones.
- Los informes de contratos/incidencias respetan el alcance jerárquico del usuario y se pueden exportar desde el catálogo común.
- La continuidad detallada del modulo vive aqui para no sobrecargar `PROMPTS/bitacora_sesion.txt`.
- La integracion transversal con core se resume en `PROMPTS/changelog_impacto.txt` solo cuando afecta contratos compartidos.

## Ultimo tramo consolidado

### 1. Expediente contractual mas real
- Documentos de contrato integrados con `core_media`.
- Timeline contractual con eventos documentales reutilizables.
- Preparado para decidir despues si la descarga debe pasar por endpoint controlado y si los ficheros deben heredarse al contexto del cliente CRM.

### 2. Liquidaciones mucho mas profundas
- El detalle ya cubre comparativas, focos contables, incidencias resolubles y snapshots auditables.
- Exportes, revisiones y ejecuciones comparten un contrato comun basado en `summary_snapshot`.
- La lectura se acerca a la operativa de Iberlux sin contaminar el core con semantica sectorial.

### 3. Automatizacion y renovaciones
- El modulo ya empuja vencimientos al hook core `module.lifecycle.collect`.
- Existe monitor de vencimientos, bandeja de renovaciones y automatizacion de avisos.
- `save_contract` ya puede emitir `energia.contract.*` y automatismos inmediatos usando la infraestructura del core.

### 4. Integracion CRM
- Los contratos intentan enlazar o crear cliente CRM.
- Existe relink manual para expedientes heredados sin `client_id`.
- El panel 360 del cliente y mounts del modulo ya muestran continuidad basica del contrato energetico.

## Pendiente de mas valor
- Decidir si la descarga documental debe pasar por endpoint controlado con permisos y trazabilidad.
- Valorar si documentos y algunos eventos del expediente deben reflejarse tambien en el contexto general del cliente CRM.
- Seguir cerrando UX y conciliacion de liquidaciones solo si el modulo realmente lo necesita en operativa diaria.
- Revisar si hay que aislar mejor en docs locales la parte de replicacion Iberlux para que el README principal no siga creciendo demasiado.

## 2026-08-10 — Barrido UIX v2

- El barrido staff queda implementado con CoreHero, CorePines, CoreSelect nativo,
  Theme V2 y un piloto CoreList v2 completo en Desbloqueos.
- No quedan overlays vanilla en las vistas del módulo. Formulario, expediente,
  catálogos y configuración de estados conservan sus endpoints, campos,
  permisos y targets HTMX dentro de CorePines.
- La bandeja principal sigue como composición lazy CoreList v1 y Renovaciones /
  Vencimientos conservan sus colas HTMX para no introducir push de URL ni
  convertir el filtrado automático en envío manual.
- La prueba focal UIX y las regresiones de primitives pasan. La suite histórica
  `energia_catalog_contract_test.php` continúa detenida por su expectativa
  previa de ruta literal FilePond en la línea 360.
- El primer smoke autenticado encontró los formularios de Catálogos recortados:
  usaban la región genérica `content` dentro de un diálogo que limita su
  overflow. Comercializadoras, Tarifas, Comisiones, Formulario y Expediente
  componen ahora `form`, `body` desplazable y `footer` fijo; Estados desplaza su
  catálogo dentro de `body`. El contrato focal impide recuperar esa estructura.
- El segundo smoke confirmó el scroll y footer. El tercero demostró que la
  hipótesis de montaje de tabs era incompleta: el runtime sí alternaba `hidden`,
  pero las utilidades Tailwind `grid` lo anulaban en la cascada y los triggers
  conservaban colores estáticos. CorePines garantiza ahora `display:none` para
  sus paneles ocultos y Comercializadoras, Tarifas y Comisiones consumen sus
  clases canónicas; una regresión JSDOM ejecuta el CSS y runtime reales. Nueva
  Gerencia deja el formulario inline y usa el CTA del CoreHero y un Modal
  CorePines sin cambiar permiso, endpoint ni payload.
- El smoke de Tarifas mostró además que la ficha exponía los campos heredados de
  luz y gas para cualquier suministro. Ahora el selector activa sólo el bloque
  eléctrico o de gas; Fibra, Móvil, Alarmas y CAEs conservan condiciones
  generales/datos avanzados, y el guardado pone a cero el legado energético que
  no corresponde. La consulta aplica la misma regla y una regresión JSDOM cubre
  los cambios Fibra → Electricidad → Gas.
- El smoke posterior confirmó que el modal portalizado salía del árbol donde se
  había delegado el evento `change`. El listener queda ahora en el propio
  formulario y viaja con el modal; la regresión mueve físicamente el diálogo a
  `document.body` antes de cambiar el suministro.
- Siguiente paso exacto: recargar sin caché, comprobar los tres tabs de Crear
  comercializadora; en Nueva Tarifa recorrer Fibra, Electricidad y Gas y guardar
  un ejemplo de cada uno; después validar Nueva Gerencia, Formulario, Expediente
  y Estados antes de archivar el plan.

## 2026-08-11 — CoreSelect y PineUI por tamaño de catálogo

- El inventario cubre los 109 `<select>` de producción: ninguno queda fuera de
  CoreSelect y 17 relaciones extensas de formularios usan PineUI buscable.
- Nuevo contrato usa PineUI para cliente y comercial; conserva la proyección de
  comerciales por gerencia, la selección actual, `FormData`, campos espejo y la
  creación contextual de cliente. Representantes también usa PineUI múltiple.
- Usuarios y catálogos extensos de formularios de Gerencias, Tarifas y
  Comisiones declaran PineUI. Operaciones, Informes, Renovaciones, Vencimientos,
  Liquidaciones, Calendario y filtros de Contratos permanecen nativos para
  conservar la densidad y no desbordar sus toolbars.
- Las fases de Nuevo contrato permiten el overflow del menú y elevan sólo la
  fase con un PineUI abierto, evitando el recorte detrás de la sección siguiente.
- Pasan lint PHP, sintaxis del script contractual, guardrail UIX, guard legacy y
  regresiones JSDOM de CoreSelect. La suite histórica
  `energia_catalog_contract_test.php` sigue alcanzando después su fallo previo
  de FilePond, ajeno a este barrido.
- Siguiente paso exacto: recargar sin caché y hacer smoke de Nuevo contrato
  seleccionando y creando cliente y cambiando comercial; confirmar que el menú
  queda sobre Suministro. Después comprobar que los filtros de Contratos,
  Operaciones, Renovaciones y Liquidaciones conservan tamaño compacto y swap
  HTMX sin wrappers PineUI.
