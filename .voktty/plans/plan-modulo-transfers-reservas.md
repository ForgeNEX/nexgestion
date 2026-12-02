# Módulo externo `transfers`: reservas de vehículos

**Estado:** goal MVP activo; detenerse en la compuerta de auditoría visual  
**Clasificación:** cambio estructural, multi-sesión  
**Siguiente decisión:** auditar visualmente el MVP básico antes de ampliar el alcance.

## Objetivo

Convertir el sistema de reservas de `PROMPTS/reservas/` en un módulo externo instalable del CRM (`modules/transfers`) que conserve la experiencia pública Alpine y las reglas de transfers, pero reutilice el runtime modular, clientes/prospectos, agenda, pagos, correo, permisos y primitives visuales del CRM.

## Barrido realizado

### Fuente de reservas

- `PROMPTS/reservas/public/index.php` es la landing pública transaccional vigente. Usa Alpine para estado de trayecto, pasajeros, autocompletado de localizaciones, ida/vuelta, fechas, borradores y recuperación; usa HTMX para solicitar la cotización.
- `PROMPTS/reservas/index.html` es un documento de presupuesto/funcionalidades, no el entry point operativo.
- `PROMPTS/reservas/public/includes/quote.php` concentra cotización, disponibilidad, vehículos por tramo, extras y wizard de reserva. El HTML inyectado continúa el flujo con JavaScript propio.
- `PROMPTS/reservas/public/includes/book.php` cierra la reserva y actualmente integra directamente Redsys/Bizum, disponibilidad, `bookings` y `booking_drafts`.
- `PROMPTS/reservas/public/` es la versión documentada como actual; `PROMPTS/reservas/stable/` es una implementación anterior que sirve como referencia comparativa, no como fuente de código para copiar.

### Reglas funcionales que deben conservarse

- Municipio tarifado + tramo de capacidad (`1-4`, `5-8`, `9-11`).
- Aeropuerto PMI como punto interno y referencias textuales obligatorias cuando el lado no es aeropuerto.
- Solo ida e ida/vuelta, con fechas/horas independientes y disponibilidad para ambos trayectos.
- Flota, imágenes locales, extras por vehículo, tarifa contextual, bloqueos manuales y bloqueo automático configurable.
- Borradores locales y de servidor con enlace de recuperación, recordatorios y expiración.
- Reserva pública, consulta de “Mi Reserva”, cancelación controlada, ruta firmada para conductor y ficha administrativa.
- Estados operativos separados del estado económico del pago.
- SEO programático de `/traslados/`, datos semánticos, canonicals, sitemaps y landings de nicho/locales.

### Capacidades reutilizables del CRM

- Manifiesto y dispatch de módulos: `modules/<slug>/manifest.json`, vistas, acciones, `public_endpoints`, mounts y migraciones MySQL/SQLite.
- `crm_core.clients` y `crm_core.prospects` para identidad y relación comercial.
- Booking core (`BookingService`, `BookingProfileManager`, `booking_*`, proyección a `core_calendar_events`). Actualmente el registro de perfiles está cableado a `generic` y `restaurant`, y solo permite un perfil avanzado activo.
- `calendar.providers` como proyección global; FullCalendar se carga mediante `CRMAssetLoader` en superficies especializadas.
- `Payments Core` (`app_payments()`, `PaymentEngine`, `payment_orders`, `payment_attempts`, proveedores Redsys/Stripe/PayPal y webhook común). El patrón de `store_builder` crea primero la orden local y después enlaza el cobro por `source_module` + `source_ref`.
- `CoreList`/`CoreTable`, `CoreSelect` nativo, `CoreDatepicker`, `CorePines`, feedback global, guards de actions, notificaciones y mail runtime.
- `landing_builder` como referencia para publicar una landing por `router.php?public_alias=...`, sin exponer rutas físicas del módulo.

## Decisión arquitectónica propuesta

Crear `modules/transfers` como módulo vertical externo, independiente y activable por tenant junto a `hospitality_ops` o cualquier otro módulo. La presencia de otros módulos en este entorno de desarrollo no define las dependencias del cliente final: cada tenant tendrá su propio catálogo de módulos instalados, activos y autorizados.

La lógica exclusiva de transfers permanecerá dentro del módulo; las capacidades transversales se consumirán del CRM. La recomendación es que la reserva de transfer termine siendo una reserva canónica del Booking core con perfil/adapter `transfers` y metadata vertical, registrado de forma modular y sin seleccionar un perfil global que desactive otros módulos. El contrato debe permitir que varios módulos aporten reservas al mismo tenant y que cada uno conserve sus reglas de dominio. Si el Booking core actual no soporta todavía esa composición, el plan incluye extender su registro/proyección antes de implementar la vertical, no resolverlo con una agenda paralela.

No se copiarán el admin custom, `includes/auth.php`, `includes/db.php`, el gateway WooCommerce/Redsys, cron paralelo, FullCalendar por CDN ni rutas físicas públicas del proyecto fuente.

## Goal MVP y compuerta de parada

El primer goal no es completar toda la migración de LOMA Transfers. Es entregar una vertical mínima que pueda abrirse y auditarse visualmente dentro del CRM.

### Incluido en el MVP

- Módulo `transfers` instalable, activable y combinable con otros módulos por tenant.
- Landing pública básica mediante alias del CRM, con Alpine, origen/destino, fecha/hora, pasajeros y cotización.
- Catálogo mínimo de vehículos y tarifas por municipio/tramo.
- Alta de una reserva con cliente/prospecto, trayecto, vehículo, importe y estado operativo.
- Listado staff, ficha básica y cambio de estado mediante la shell del CRM.
- Disponibilidad y bloqueos mínimos con validación de solapes.
- Vista FullCalendar del módulo y proyección al calendario global del CRM.
- Datos demo reproducibles y guards/permisos mínimos del módulo.

### Fuera del MVP y bloqueado hasta la auditoría

- Cobro real Redsys/Bizum mediante Payments Core.
- Migración histórica completa, borradores avanzados y compatibilidad prolongada con la fuente.
- SEO programático completo, landings de nicho/locales y sitemaps de producción.
- Recordatorios, cron, emails finales, ruta firmada de conductor, devoluciones y automatizaciones.
- Extras complejos, pricing contextual avanzado, OSM ampliado y paridad total de `Mi Reserva`.

### Compuerta obligatoria

Cuando el flujo MVP sea funcional, se verificará visualmente en dos superficies:

1. landing pública anónima: cotizar y crear una reserva demo;
2. panel staff: abrir la reserva, cambiar su estado y verla en el calendario.

Después de esa verificación se detendrá el trabajo y se solicitará auditoría/revisión del usuario. No se iniciarán las fases post-MVP aunque queden tareas del plan pendientes.

### Estado de implementación al detener

El corte MVP ya está implementado en `modules/transfers/**`: manifest instalable, esquema MySQL/SQLite con catálogo demo, landing pública Alpine, alta pública y staff, guard de acciones, disponibilidad/bloqueos, bandeja operativa, FullCalendar especializado y mount `calendar.providers`. El smoke reproducible `modules/transfers/tools/mvp_flow_test.php` valida cotización, ida/vuelta, referencias, reserva y proyección de calendario.

La siguiente acción sigue siendo instalar/activar el módulo en el tenant de desarrollo y auditar visualmente la landing anónima y el panel staff. Cualquier ajuste posterior debe partir de esa auditoría; conciliación avanzada, SEO y migración histórica siguen bloqueados.

## Plan de ejecución

### Fase 0 — Decisiones y baseline

- Confirmar el contrato de Booking multi-módulo: `transfers` debe poder registrarse y proyectar reservas aunque `hospitality_ops` u otros módulos estén instalados y activos en el mismo tenant.
- Reducir el primer corte a los entregables del MVP; registrar el resto como post-MVP sin implementarlo de forma oportunista.
- Fijar el alias público canónico, inicialmente recomendado como `transfers`.
- Inventariar datos reales a migrar: vehículos, localizaciones/municipios, tarifas, extras, reservas, bloqueos, borradores, settings, logs y trazabilidad Redsys.
- Capturar fixtures y flujos de referencia de la landing actual: cotización válida, ida/vuelta, grupo por tramo, dirección OSM, borrador recuperado, pago presencial, tarjeta, Bizum, cancelación y bloqueo.

**Verificación:** matriz de equivalencias aprobada y reproducción de los flujos actuales documentada sin modificar `PROMPTS/reservas/`.

### Fase 1 — Esqueleto instalable del módulo

- Crear `modules/transfers/manifest.json`, `README.md`, `CHANGELOG.md`, `BITACORA.md`, `db/install.mysql.sql`, `db/install.sqlite.sql` y desinstaladores.
- Declarar dependencias y consumos: CRM core, clientes/prospectos, calendario, pagos, mail, notificaciones, UI y Booking si la reserva canónica se adopta; ninguna dependencia se inferirá por el inventario de módulos presente en este entorno.
- Añadir guards comunes para actions staff, Same-Origin para mutaciones públicas y rutas públicas solo mediante `public_endpoints`.
- Definir permisos por superficie: dashboard, reservas, calendario, flota, rutas/tarifas, extras, configuración y pagos.

**Verificación:** manifiesto válido, rutas relativas correctas, migraciones instalables en MySQL/SQLite y auditorías de módulo sin errores.

### Fase 2 — Modelo de datos y adaptador de migración

- Diseñar naming propio del módulo (`mod_transfers_*`) para catálogo vertical, reglas de ruta/precio, extras, disponibilidad, configuración y compatibilidades.
- Mapear la reserva al modelo canónico acordado; evitar conservar `bookings`/`availability_blocks` como tablas propietarias duplicadas si Booking core cubre el contrato.
- Crear importador idempotente desde el esquema de `PROMPTS/reservas/documentacion/schema.sql` y los datos activos, con reporte de filas omitidas y conflictos.
- Mantener un periodo de compatibilidad de lectura o exportación para no perder reservas históricas durante el corte.

**Verificación:** instalación nueva, actualización con datos centinela, rollback documentado y equivalencia de totales/estados/reservas migradas.

### Fase 3 — Dominio de transfers

- Extraer servicios PHP con responsabilidades separadas para localizaciones, cotización, disponibilidad, vehículos, extras, borradores, reservas y ruta compartible.
- Reproducir las validaciones actuales de municipio, aeropuerto, referencias, pasajeros, ida/vuelta, capacidad, solapes y estados.
- Resolver o crear/enlazar cliente/prospecto por email según el contrato del CRM, sin duplicar identidades ni inferir consentimiento de marketing.
- Sustituir `settings` y consultas directas de la fuente por configuración y servicios del módulo, manteniendo idempotencia y transacciones de negocio.

**Verificación:** pruebas de contrato para cada regla de cotización y reserva, incluidos límites de 1–11 pasajeros, doble trayecto y conflictos de vehículo.

### Fase 4 — Landing pública Alpine y SEO

- Portar la experiencia visual y el estado Alpine de `public/index.php` a `modules/transfers/public/landing.php`, reduciendo expresiones inline complejas y manteniendo el comportamiento progresivo.
- Mantener autocompletado cerrado por municipios y sugerencias OSM filtradas por el backend; no exponer Nominatim como verdad tarifaria.
- Implementar `router.php?public_alias=transfers` como contrato público, con checkout, recuperación de borrador, consulta de reserva y cancelación bajo contratos propios del módulo.
- Integrar las landings locales/nicho y sitemap como endpoints públicos declarados, conservando canonical, JSON-LD, `seo_data` y rutas limpias por rewrite.
- Mantener la landing actual disponible durante la transición y retirar el tráfico solo después del smoke de paridad.

**Verificación:** smoke público anónimo, accesibilidad básica, mobile, no-JS razonable para formularios, seguridad Same-Origin, SEO/canonical y ausencia de rutas físicas del módulo en el contrato.

### Fase 5 — Administración CRM

- Crear vistas staff para dashboard, reservas, disponibilidad/calendario, vehículos, localizaciones/tarifas, extras, configuración y pagos.
- Reemplazar tablas custom por `CoreList`/`CoreTable` donde corresponda y usar `CoreSelect`, `CoreDatepicker`, `CorePines`, feedback global y targets HTMX del shell.
- Crear fichas de reserva con cliente/prospecto, trayectos, referencias, vehículo, extras, estado operativo, estado económico, timeline y enlace firmado de conductor.
- Reutilizar tareas, notificaciones y notas del CRM cuando la operación genere trabajo interno; no convertir todo en eventos de calendario.

**Verificación:** permisos por action, navegación directa y HTMX, doble envío, estados vacíos, filtros/paginación, detalle, exportación y controles de seguridad.

### Fase 6 — FullCalendar y disponibilidad

- Publicar reservas y bloqueos en `calendar.providers`, filtrando estrictamente por el rango recibido.
- Crear una vista especializada `transfers_calendario` con FullCalendar cargado por `CRMAssetLoader`, filtros de vehículo/estado y detalle por slideover o vista del módulo.
- Las acciones de mover/redimensionar/bloquear deben validar solapes en servidor, permisos e invariantes de ida/vuelta; FullCalendar será una vista derivada, no la fuente de verdad.
- Reutilizar los eventos core o el Booking projector acordado para que la agenda global y la vista del módulo no creen duplicados.

**Verificación:** mes, semana y lista; filtro de flota; creación/movimiento/redimensionado/borrado; solapes; swaps HTMX repetidos; agenda global y calendario del módulo consistentes.

### Fase 7 — Payments Core, correo y automatización

- Crear la orden local de transfer y enlazarla con `PaymentEngine::createOrder()` mediante `source_module=transfers` y `source_ref` idempotente.
- Usar la configuración global de Redsys/Bizum y el webhook común; no copiar `redsys.php`, WooCommerce ni secretos del proyecto fuente.
- Separar estado de reserva y estado del pago, soportar reintento, devolución/cancelación según capacidades reales del core y reflejar los intentos en la ficha.
- Migrar confirmaciones, recordatorios y avisos a `system_mail_render()`, `smtp_mailer_transactional_send()` y `core_notify()`; revisar qué automatizaciones deben ser tareas del runtime común.

**Verificación:** pago test de tarjeta/Bizum, retorno correcto, webhook idempotente, pago pendiente/reintento, cancelación, email sin credenciales duplicadas y trazabilidad local–core.

### Fase 8 — Cutover y cierre

- Ejecutar migración controlada en un tenant de prueba, comparar reservas/tarifas/disponibilidad y habilitar el alias nuevo en paralelo.
- Realizar smoke autenticado del panel y smoke público de los flujos críticos.
- Activar el módulo por tenant, observar errores y pagos, y mantener rollback a la landing antigua durante la ventana acordada.
- Actualizar documentación local del módulo y, solo si se modifica el contrato transversal de Booking/perfiles, actualizar `FRAMEWORK.md`, `MAPA_TECNICO.md`, `REGISTRO_CAPACIDADES.md` y `dominios/BOOKING.md`.

**Verificación:** `php -l`, validadores de manifest/endpoint/alias/storage, tests de contrato, `git diff --check`, consistencia de rutas con `rg` y `graphify update .` después de modificar código.

## Paths y límites de la futura implementación

### Permitidos por bloques

- `modules/transfers/**`
- `db/migrations/**` y `src/Booking/**` únicamente si se aprueba la extensión transversal del perfil Booking.
- `.voktty/architecture/**`, `.voktty/domains/BOOKING.md`, `.voktty/continuity/**` y `.voktty/plans/**` solo para documentar contratos o continuidad derivados del cambio.

### Excluidos

- `PROMPTS/reservas/**` como destino de implementación.
- Migraciones destructivas o borrado de tablas fuente antes del periodo de coexistencia.
- Cambios oportunistas en `hospitality_ops`.
- Nuevos routers, gateways de pago, calendarios paralelos, sistemas de clientes o cron propio.
- Cambios de rutas core existentes sin revisión explícita de `.voktty/domains/RUTAS_CONTRATOS.md`.

## Preguntas de cierre antes de ejecutar Fase 0

1. ¿Se aprueba extender Booking para registrar adapters/perfiles de varios módulos simultáneamente, manteniendo una única agenda global y sin imponer un perfil único al tenant?
2. ¿El alias público preferido es `transfers` o debe conservar el dominio/ruta SEO actual de LOMA Transfers como fachada de rewrite?
3. ¿La primera entrega debe migrar también el histórico completo y los borradores, o solo catálogo + reservas activas dejando el histórico consultable en la fuente durante una fase?

## Definición de terminado del MVP

- El módulo se instala, se activa por tenant y no depende de módulos concretos presentes en este entorno.
- La landing pública permite cotizar y crear una reserva demo.
- El staff puede listar, abrir y cambiar el estado de la reserva.
- La reserva aparece en el FullCalendar del módulo y en la agenda global proyectada.
- El flujo básico tiene permisos, guards, datos demo y verificación visual reproducible.
- El trabajo se detiene en este punto para auditoría del usuario.

## Definición de terminado post-MVP

- El módulo se instala y desinstala sin rutas físicas ni dependencias privadas del core.
- La landing pública conserva conversión, reglas y SEO, pero usa el contrato de alias del CRM.
- Las reservas se relacionan con cliente/prospecto, se proyectan al calendario global y se administran desde el shell CRM.
- Los pagos pasan por Payments Core con trazabilidad idempotente.
- No existen duplicados funcionales de agenda, pagos, correo, auth ni clientes.
- La migración es reproducible, reversible durante el corte y verificada con los validadores y pruebas definidos.
