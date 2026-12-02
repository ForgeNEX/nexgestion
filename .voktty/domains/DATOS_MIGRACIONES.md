# DATOS Y MIGRACIONES

## 2026-09-03 - Credenciales de demos y restablecimiento de tenants Partner

- La migración `docker/control_plane/migrations/mysql/20260903_0032_partner_demo_credentials.sql`
  añade `demo_tenants.admin_password_encrypted`. Los nuevos demos no dejan la
  clave en texto plano: el Control Plane la cifra con AES-GCM usando una clave
  derivada de `CP_SECRET_KEY`, asociada al `slot_slug`, y sólo la descifra en la
  lectura del panel Partner propietario.
- El campo legado `demo_tenants.admin_password` queda nullable y se limpia al
  activar, fallar o purgar un demo. Los registros activos antiguos que ya
  fueron limpiados por `20260812_0022_remove_demo_password_storage.sql` no
  pueden recuperar su clave anterior; el botón de regeneración crea una nueva
  sólo cuando el runtime sigue activo.
- El restablecimiento de un tenant no almacena la nueva contraseña en el
  Control Plane. `bin/reset_tenant_admin_password.php` sólo actualiza un usuario
  activo existente del grupo `Administrador` cuyo email coincide exactamente;
  nunca crea usuarios ni aplica el cambio al primer usuario encontrado.

## 2026-08-14 - Snapshot del próximo pago en solicitudes del Control Plane

- La migración `docker/control_plane/migrations/mysql/20260814_0031_tenant_request_next_payment_due_at.sql` añade `tenant_requests.next_payment_due_at`, que necesitan los read models de Partner, Administración, acceso de cliente y los flujos de provisioning/billing.
- `tenants.next_payment_due_at` continúa siendo la proyección runtime del tenant; la nueva columna conserva el snapshot comercial de la solicitud para que los flujos puedan leerlo antes o durante la disponibilidad del runtime.
- El backfill copia la fecha existente desde `tenants` mediante `request_id`, conserva la fecha más avanzada si hubiera más de una proyección y no elimina ni reescribe valores ya presentes.
- La migración es aditiva y debe ejecutarse con `python ops.py control migrate` o mediante `python ops.py control refresh` antes de reiniciar el servicio web.

## 2026-08-09 - Familia ERP / unidad base y precisión ERP-300C

- Catálogo incorpora `erp_units_of_measure` y `erp_products.base_unit_id`; el
  contrato suma 43 tablas, 38 de dominio y 5 meta.
- Las seis líneas documentales de venta, devolución, compra, recepción,
  expedición y albarán guardan código, nombre, símbolo y precisión de unidad.
- Las cantidades operativas MySQL convergen a `DECIMAL(18,4)`; SQLite conserva
  `NUMERIC`. Dinero, impuestos y cantidades de composición de packs no cambian.
- El rango de escritura se limita a `99.999.999,9999`; el ancho adicional de
  `DECIMAL(18,4)` es margen de almacenamiento, no una promesa de entrada.
- Los pares de migraciones de los módulos propietarios preservan datos legacy,
  asignan `unit`/precisión 2 y hacen converger fresh-install y legacy-update.
- `base_unit_id` es una relación lógica validada por Catálogo, sin FK física
  para evitar reconstruir en SQLite tablas referenciadas por otros módulos.
- Ningún lector operativo ejecuta `ensure_schema` dentro de una transacción
  MySQL. `GestorModulos` ordena el upgrade topológicamente por `depends_on`, por
  lo que Ventas migra sus snapshots antes de que Envíos los consuma.

## 2026-08-09 - Familia ERP / política inventariable ERP-300B

- Catálogo incorpora su primera migración real MySQL/SQLite para
  `erp_products.is_stock_managed`; Ventas y Compras añaden el snapshot homónimo
  a sus líneas.
- Instalaciones legacy reciben `DEFAULT 1`: el tipo `service` no se reclasifica
  implícitamente ni se borran saldos, movimientos o reservas históricos.
- Instalación nueva, update legacy y fallback runtime convergen; el actualizador
  administrado sigue siendo `GestorModulos`.
- El arnés SQLite retira las tres columnas del esquema legacy, conserva
  centinelas y verifica el backfill. La certificación MySQL hace la misma
  comparación en bases efímeras y valida `TINYINT(1) NOT NULL DEFAULT 1`.

## 2026-08-09 - Familia ERP / migraciones y convergencia ERP-200B

- En ERP-200B seis módulos publicaron pares de migraciones locales MySQL/SQLite;
  Catálogo se incorporó después con una migración funcional en ERP-300B.
- Ventas migra cinco columnas legacy y dos tablas auxiliares. Envíos migra
  ubicación origen, FKs de expedición/albarán y elimina el `UNIQUE(order_id)`
  histórico manteniendo un índice normal para la FK.
- Los instaladores SQLite incorporan los índices operativos del contrato MySQL.
- `ensure_schema` queda como compatibilidad runtime, no como vía de upgrade.
- La convergencia fresh/legacy está probada por driver con el `GestorModulos`
  real y datos centinela; MySQL usa dos bases efímeras y las elimina en `finally`.

## 2026-08-09 - Familia ERP / ownership y deuda de convergencia (cerrada)

- `modules/ERP_DATA_CONTRACT.json` es el inventario canónico y verificable de
  las 42 tablas ERP: 37 de dominio y 5 meta, cada una con un único propietario.
- Las mutaciones cruzadas usan servicios del propietario. La excepción directa
  Envíos→`erp_sales_order_lines.shipped_quantity` fue retirada en `ERP-200B`.
- La ausencia de migraciones locales quedó resuelta en `ERP-200B`;
  `ensure_schema` permanece únicamente como fallback de compatibilidad.
- Divergencias confirmadas para corregir en `ERP-200B`: FKs de albaranes y
  `source_location_id` de Envíos ausentes en install; índices secundarios
  SQLite ausentes frente a MySQL; columnas legacy de Ventas dependientes de
  acceso runtime.
- Esta lista conserva la línea RED histórica; la sección anterior documenta su
  cierre y la evidencia reproducible.

## 2026-08-01 - Alta pública de tenants y trials autocontenidos
- Nueva migración MySQL del plano de control: `docker/control_plane/migrations/mysql/20260801_0020_public_self_service_trials.sql`.
- `tenant_requests` conserva `signup_mode`, nombre comercial, teléfono y las fechas del ciclo público: fin de trial, bloqueo, purga de demo, enlace/factura de pago y envío de credenciales.
- `public_demo` y `public_tenant` crean el tenant real con el slug elegido. La demo se bloquea un día después del vencimiento y se purga tras 15 días bloqueada; el tenant definitivo queda retenido para recuperación posterior.
- El bootstrap de `db.py` asegura las columnas nuevas en instalaciones intermedias.

## 2026-08-12 - Cuentas cliente directas del Control Plane

- La migración `docker/control_plane/migrations/mysql/20260812_0026_customer_accounts_and_tenant_ownership.sql` añade capacidades acumulables por usuario, perfil cliente y membresía propietaria de tenant.
- `tenant_requests.requester_user_id` conserva quién solicitó el CRM y `tenant_account_memberships` enlaza al propietario después del provisioning; `partner_id` sigue siendo sólo atribución comercial.

## 2026-08-14 - Delegación Partner administrativa

- Control Plane añade `partner_tenant_delegations`: relación auditable entre
  tenant, Partner y su cuenta, con estado, concesión/revocación y resultado de
  sincronización. No sustituye `tenant_account_memberships`, que conserva el
  ownership.
- Cada tenant añade `partner_delegated_admins`, que mapea esa identidad a su
  usuario local Administrador y conserva revocación. La sincronización rechaza
  colisiones con usuarios locales no delegados; no modifica el administrador
  inicial ni borra historial.
- Las pruebas directas persistidas distinguen 14 días iniciales y 24 horas para una cuenta con tenant facturable activo.

## 2026-08-14 - Histórico Partner sin red ni grants nuevos

- `partners.parent_partner_id`, `partner_module_grants` y los campos indirectos
  de `partner_commission_ledger` se preservan para auditoría; no hay migración
  destructiva ni revocación de entitlements existentes.
- Las liquidaciones nuevas calculan sólo atribución directa y no reescriben
  períodos existentes, incluidos los pendientes históricos.

## 2026-08-13 - Perfil comercial ligero de cliente

- La migración `docker/control_plane/migrations/mysql/20260813_0027_customer_profile_discovery.sql` amplía `control_plane_customer_profiles` con empresa o marca, condición de empresa, tamaño de equipo e interés inicial; el móvil permanece en el perfil como dato obligatorio para solicitar un CRM.
- Son datos de cuenta, no atributos duplicados de `tenant_requests`: una solicitud conserva sólo el teléfono operativo de ese alta.

## 2026-08-01 - Ofertas privadas para convertir cortesías del Control Plane
- Nueva migración MySQL del plano de control: `docker/control_plane/migrations/mysql/20260801_0019_private_courtesy_billing.sql`.
- `tenant_private_billing_contracts` conserva el contrato privado por tenant: estado, vencimiento del enlace, fecha límite de activación, Checkout, suscripción y auditoría de administración.
- `tenant_private_billing_lines` conserva el precio cerrado de cada contrato, separado en `recurring` y `one_time`, junto con sus Price/Product e invoice de Stripe.
- Regla operativa: la oferta no altera el catálogo público; al aceptar Checkout se activa el tenant y se marca el pago único como cobrado. La cortesía mantiene una fecha límite de 15 días y se suspende al vencer sin activación.

## 2026-07-24 - Índices de lecturas concurrentes
- Migraciones centrales MySQL/SQLite: `20260724_000128_add_runtime_query_indexes.sql`.
- Añaden índices compuestos para lecturas ordenadas y limitadas del contexto IA:
  - `client_notes(client_id, created_at, id)`;
  - `mod_tickets(client_id, created_at, id)`;
  - `email_campaign_deliveries(recipient_email, created_at, id)`.
- El contexto de campañas de un prospecto se relaciona por su correo destinatario, que es la relación persistida por el modelo; no depende de columnas inexistentes en `email_campaign_deliveries`.

## 2026-07-19 - Instantánea de plantilla documental
- Migraciones centrales MySQL/SQLite: `20260719_000122_add_document_template_snapshots.sql`.
- Añaden `template_snapshot_json` nullable a `core_budgets` y `core_expenses`.
- La columna guarda la plantilla corporativa versionada, sus tokens, datos de empresa, logo embebido, banco y pie en el instante de creación. No se reescribe al editar el documento ni al modificar la configuración corporativa posterior.

## 2026-07-23 - Dispositivos de notificación móvil
- Migraciones centrales MySQL/SQLite: `20260723_000126_add_mobile_push_devices.sql`.
- Añaden `mobile_push_devices`, asociada al usuario autenticado del tenant y no a la URL o al cliente móvil:
  - `token` y `token_hash` único para FCM;
  - `audience`, `platform`, versión y estado de actividad;
  - `last_seen_at` para mantenimiento y desactivación segura de tokens inválidos.
- El token FCM se considera secreto operativo: no se devuelve por API ni se registra en logs. Los tokens que FCM declara no registrados se desactivan, no se borran de forma destructiva.
- La migración `20260723_000127_enable_fcm_ticket_triage.sql` actualiza el trigger de triage de ticket nuevo para emitir `send_push_notification` inmediato además de conservar la notificación in-app y el correo al cliente.

## Objetivo
Registrar cambios estructurales de datos y reglas obligatorias de migracion.

## Tablas clave vigentes (resumen)
- Seguridad/sesion: `users`, `groups`, `user_settings`, `active_sessions`, `password_reset_tokens`.
- Negocio: `clients`, `prospects`, `tasks`, `task_labels`, `task_assignments`, `core_notes`, `client_notes`.
- Modulos y permisos: `modules`, `module_group_access`, `module_group_permissions`.
- API/webhooks: `api_keys`, `webhook_endpoints`, `webhook_deliveries`.
- Inbound webhooks: `webhook_inbound_mappings`, `inbound_events_log`.
- Integraciones salientes: `core_integration_secrets`, `core_integration_logs`, `core_integration_rate_limits`.
- Custom fields dinamicos:
  - `custom_field_definitions` (definiciones por entidad, owner y tipo),
  - `custom_field_values` (valores por entidad/registro con soporte typed storage).
- Asincronia: `jobs`, `failed_jobs`, `notifications`.
- Media: `core_media`.
- Tickets core: `mod_tickets`, `mod_ticket_messages`.

## Migraciones recientes relevantes
- `20260428_000019_harden_api_rest.sql` (mysql/sqlite): hardening de API runtime.
- `20260428_000020_move_tickets_to_core.sql` (mysql/sqlite): migracion de tickets fuera de modulo externo.
- `20260428_000021_create_core_tickets.sql` (mysql/sqlite): tablas de tickets core.
- `20260428_000025_add_core_external_integrations.sql` (mysql/sqlite): vault cifrado + logs tecnicos de integraciones salientes.
- `20260428_000026_add_core_integration_rate_limits.sql` (mysql/sqlite): cuotas por proveedor (req/min) para control de consumo.
- `20260428_000027_add_custom_fields_platform.sql` (mysql/sqlite): plataforma base de campos personalizados multi-entidad.
- `20260429_000031_add_core_payments.sql` (mysql/sqlite): motor de pagos core (ordenes, intentos, transacciones, eventos webhook).
- `20260805_000134_dedupe_automated_task_escalation.sql` (mysql/sqlite): añade la clave de último escalado automático en `tasks` y actualiza los playbooks base para reutilizar seguimientos abiertos; `task.overdue` escala la tarea original y no crea tareas hijas.
- `20260805_000137_add_cross_entity_automation_idempotency.sql` (mysql/sqlite): añade claves únicas opcionales para idempotencia de notas core/clientes, eventos de calendario, notificaciones y jobs. Las filas históricas quedan con `NULL` y no se fusionan automáticamente.
- `20260810_000143_repair_company_representative_trigger.sql` (mysql/sqlite): repara el preset instalable «Empresa sin representante» para comprobar el contador persistido de relaciones y sustituye su enlace HTMX legacy `admin.php` por `router.php`; solo modifica la firma exacta del preset defectuoso.

## Actualizacion 2026-07-14 (`formularios` / responsable y asignacion inline)
- El dominio core `formularios` amplía su modelo operativo para soportar tablas staff con edición inline de responsable y estado.
- Columnas runtime añadidas bajo demanda desde `src/Forms/lib.php`:
  - `mod_forms.owner_user_id`
    - responsable visible/editable en `Gestionar formularios`.
  - `mod_form_submissions.assigned_user_id`
    - asignado visible/editable en `Formularios recibidos`.
  - `mod_form_submissions.updated_at`
    - soporte de orden operativo por última intervención staff o recepción.
- Regla de migración vigente:
  - como el dominio todavía usa bootstrap de schema bajo demanda, estas columnas se crean automáticamente si faltan en MySQL o SQLite antes de operar con las vistas del módulo.

## Actualizacion 2026-07-05 (CoreChat / hashtags)
- Nuevas tablas core del dominio chat:
  - `chat_hashtags`
    - catálogo global de hashtags normalizados (`slug`, `label`, autor de creación opcional, timestamps),
  - `chat_message_hashtags`
    - pivote entre hashtag, mensaje, topic y canal para permitir filtrado rápido por alcance.
- Migraciones nuevas:
  - `db/migrations/mysql/20260705_000096_add_corechat_hashtags.sql`
  - `db/migrations/sqlite/20260705_000096_add_corechat_hashtags.sql`
- Política runtime aplicada:
  - `actions/corechat/_common.php` crea estas tablas bajo demanda si faltan en una instalación intermedia, igual que ya ocurría con otras tablas auxiliares de CoreChat.
- Regla de normalización:
  - el `slug` es la clave de unicidad; variantes visuales del mismo hashtag deben converger sobre ese slug antes de persistir la relación.

## Actualizacion 2026-07-05 (`store_builder` MVP comercial)
- No se agregan migraciones versionadas del core en `db/migrations/*`.
- La evolución de esquema vive dentro del módulo y se aplica por:
  - `modules/store_builder/db/install.mysql.sql`
  - `modules/store_builder/db/install.sqlite.sql`
  - `modules/store_builder/lib/schema.php` mediante ensure-schema runtime.
- Evolución estructural del catálogo:
  - `mod_store_builder_products`
    - `slug`
    - `long_description`
    - `seo_title`
    - `seo_description`
  - `mod_store_builder_categories`
    - `description`
    - `image_url`
    - `is_featured`
    - `seo_title`
    - `seo_description`
- Tablas nuevas del dominio comercial del módulo:
  - `mod_store_builder_orders`
  - `mod_store_builder_order_items`
- Evolución operativa posterior dentro del mismo contrato de módulo:
  - `mod_store_builder_orders.staff_status`
  - `mod_store_builder_orders.internal_notes`
  - `mod_store_builder_orders.customer_phone`
  - `mod_store_builder_orders.items_subtotal_cents`
  - `mod_store_builder_orders.shipping_amount_cents`
  - `mod_store_builder_orders.shipping_method_code`
  - `mod_store_builder_orders.shipping_method_label`
  - `mod_store_builder_orders.shipping_address_json`
  - `mod_store_builder_orders.billing_address_json`
  - `mod_store_builder_orders.customer_notes`
- Evolución de configuración comercial del storefront:
  - `store_settings.shipping_enabled`
  - `store_settings.shipping_flat_rate_cents`
  - `store_settings.shipping_free_over_cents`
  - `store_settings.shipping_pickup_enabled`
  - `store_settings.shipping_pickup_label`
  - `store_settings.shipping_allowed_countries`
- Regla de datos vigente:
  - la orden comercial vive en el módulo,
  - la orden de cobro vive en `payment_orders`,
  - ambas se enlazan por `mod_store_builder_orders.payment_order_id` y por `payment_orders.source_ref=store_builder_order_<id>`.
- Separación semántica vigente:
  - `status` del pedido se sincroniza desde el cobro/core cuando aplica,
  - `staff_status` pertenece solo al seguimiento comercial interno del módulo.
- Regla de compatibilidad:
  - instalaciones existentes no requieren reinstalación;
  - `store_builder_ensure_schema($pdo)` crea tablas/columnas faltantes, rellena `slug` básico en productos legacy y expande los snapshots de checkout sin migración core separada.

## Actualizacion 2026-04-28 (migraciones por modulo)
- Se formaliza ejecucion/seguimiento de migraciones locales de modulos en tabla:
  - `module_schema_migrations` (por `module_slug` + `filename` + `checksum` + `executed_at`).
- Flujo operativo:
  - instalacion de modulo: aplica `install.sql` + migraciones locales pendientes,
  - modulo ya instalado: aplicar pendientes via accion de actualizacion de modulos instalados.
- Caso `broker_hipotecario`:
  - `20260428_000028_add_broker_gastos_base.sql`
  - `20260428_000029_normalize_broker_gastos_base_values.sql`
  - `20260428_000030_backfill_expediente_honorarios_from_simulacion.sql`
- Correccion de compatibilidad MariaDB:
  - migraciones MySQL `000028/000029` corregidas por comillas SQL invalidas y `ADD COLUMN IF NOT EXISTS`.

## Actualizacion 2026-06-16 (hospitality_ops CRM + cobros)
- Cambios de esquema de módulo:
  - `res_reservations` incorpora `prospect_id` nullable para enlazar reservas a leads del CRM sin obligar conversión previa.
  - nueva tabla `res_payment_links` con:
    - `reservation_id`
    - `source_type` (`manual_url|core_checkout`)
    - `provider_key`
    - `link_label`
    - `payment_url`
    - `amount`
    - `currency`
    - `status`
    - `core_order_id`
    - `external_reference`
    - `expires_at`
    - `notes`
- Política runtime aplicada en `modules/hospitality_ops/lib.php`:
  - instalaciones existentes se autoajustan con `hos_ensure_reservation_crm_schema()` y `hos_ensure_payment_links_schema()`.
- Impacto funcional:
  - reservas manuales siguen operativas,
  - se habilita conciliación futura con `payment_orders` del core sin duplicar motor de cobros.
- Evolución runtime ya aplicada:
  - `res_payment_links` se concilia contra:
    - `payment_orders.status`
    - `payment_attempts.external_checkout_url`
  - no se añaden tablas nuevas en este hito; se reutiliza el core de pagos existente.

## Politica de migraciones
- Todo cambio de esquema o seed tecnico requiere migracion versionada.
- Doble soporte obligatorio: `db/migrations/mysql` y `db/migrations/sqlite`.
- Ejecuta `MigrationRunner` incremental con registro en `schema_migrations`.
- Una migración con estado `applied` es inmutable. La IA no debe editar su SQL,
  renombrarla, borrar su fila ni reabrirla para introducir un cambio nuevo.
- Si el cambio posterior afecta datos, permisos, seeds o registro de módulos,
  debe crearse otra migración con timestamp posterior, en ambos drivers, aunque
  el SQL sea idempotente.
- Un `Drift detected` no se silencia: primero se comparan hashes y finales de
  línea; si el contenido cambió, se prepara una migración nueva. Si ya se
  publicó por error una versión modificada, la reconciliación debe ser una
  migración cerrada por hashes antiguos exactos y nunca una aceptación global.
- El entrypoint Docker canónico es `bin/migrate_core_and_modules.php`; debe
  ejecutar `MigrationRunner` una sola vez y después sincronizar módulos. No se
  debe añadir una segunda llamada al runner desde el mismo flujo.

## Compatibilidad y operacion
- Mantener paridad funcional entre drivers.
- Nombrado recomendado: `YYYYMMDD_HHMMSS_descripcion.sql`.
- No mezclar cambios de negocio diario con migraciones de estructura.

## Reglas de evolucion
- Si un modulo pasa a core o viceversa:
  - migrar estructuras y datos de forma explicita,
  - actualizar contratos de rutas/API si aplica,
  - registrar impacto en changelog y bitacora.

## Actualizacion 2026-06-24 (Booking Engine core)
- Estado actual consolidado:
  - `booking` ya no vive como modulo externo desinstalable;
  - su base actual sigue apoyada en:
    - `mod_booking_settings`
    - `mod_booking_services`
    - `mod_booking_appointments`
- Decision de evolucion:
  - esas tablas se consideran compatibilidad legacy/puente;
  - el modelo objetivo pasa a tablas core neutrales `booking_*`;
  - la migracion debe hacerse por fases sin romper UI ni API ya expuestas.
- Contrato de planificacion:
  - el detalle de tablas objetivo, perfiles y estrategia de migración queda en `.voktty/domains/BOOKING.md`.

## Actualizacion 2026-06-24 (Booking Engine fase 2)
- Migraciones core nuevas:
  - `db/migrations/mysql/20260624_000088_add_booking_engine_core_tables.sql`
  - `db/migrations/sqlite/20260624_000088_add_booking_engine_core_tables.sql`
- Tablas nuevas:
  - `booking_services`
  - `booking_reservations`
  - `booking_reservation_meta`
- Politica de transicion aplicada:
  - `mod_booking_services` y `mod_booking_appointments` siguen siendo el origen operativo legacy de compatibilidad;
  - las nuevas tablas `booking_*` funcionan como modelo core puente;
  - cada cita legacy puede proyectarse a:
    - una fila `booking_reservations`,
    - un evento `core_calendar_events` con `event_type='booking'`.
- Claves de compatibilidad:
  - `booking_services.legacy_service_id`
  - `booking_reservations.legacy_appointment_id`
  - `booking_reservations.calendar_event_id`
- Runtime asociado:
  - `src/Booking/BookingReservationProjector.php` mantiene sincronización incremental entre legacy, reserva core y calendario core.

## Actualizacion 2026-06-24 (calendario: invitados externos y log de entregas)
- Migraciones core nuevas:
  - `db/migrations/mysql/20260624_000090_add_calendar_invitees_and_deliveries.sql`
  - `db/migrations/sqlite/20260624_000090_add_calendar_invitees_and_deliveries.sql`
- Tablas nuevas:
  - `core_calendar_event_invitees`
    - invitados externos por `event_id`
    - unicidad operativa `(event_id, email)`
  - `core_calendar_event_deliveries`
    - trazabilidad de invitaciones y recordatorios por destinatario
    - guarda `delivery_kind`, `delivery_key`, `status`, `error_message`, `sent_by_user_id`, `sent_at`
- Regla operativa:
  - el calendario core ya puede persistir invitados externos desacoplados de `users`, `clients` o `prospects`;
  - el envío de invitaciones y recordatorios deduplica por `delivery_key` cuando ya existe una entrega `sent`.

## Actualizacion 2026-07-12 (calendario: icono persistido por evento)
- Cambio de schema operativo:
  - `core_calendar_events` incorpora columna nullable `icon`.
- Naturaleza del cambio:
  - no se ha introducido todavia migracion SQL versionada;
  - el alta de columna se resuelve por compatibilidad desde runtime en `src/Application/Service/CalendarService.php` cuando detecta que falta.
- Regla de datos:
  - `icon` guarda un identificador logico de icono Lucide, no HTML ni clases CSS arbitrarias;
  - si el valor recibido no pertenece al set permitido, el servicio persiste el default derivado de `event_type`.
- Impacto:
  - el feed canonico de calendario puede renderizar iconografia estable sin deducir siempre el tipo de evento a posteriori.

## Actualizacion 2026-07-03 (energia / auditoria de cierre)
- Migraciones nuevas del módulo:
  - `modules/energia/db/migrations/mysql/20260703_000016_liquidacion_execution_audit.sql`
  - `modules/energia/db/migrations/sqlite/20260703_000016_liquidacion_execution_audit.sql`
- Tabla nueva:
  - `mod_energia_liquidacion_ejecuciones`
    - `liquidacion_id`
    - `action_code`
    - `result_status` (`ok|blocked|error`)
    - `actor_user_id`
    - `logic_version`
    - `preflight_ok`
    - `preflight_snapshot_json`
    - `summary_snapshot_json`
    - `notes`
    - `created_at`
- Regla operativa:
  - `close_liquidacion`, `approve_liquidacion`, `pay_liquidacion`, `recalculate_liquidacion`, `recalculate_liquidaciones_batch` y los exportes principales persisten una fila tanto si el evento se completa como si falla o queda bloqueado.
  - La tabla queda encapsulada dentro del módulo; no introduce contratos core nuevos ni sustituye la revisión manual de integridad.

## Actualizacion 2026-04-28 (operativa custom fields)
- Se habilita administracion funcional de `custom_field_definitions` desde UI (`configuracion_campos`), sin cambios de esquema adicionales.
- `custom_field_values` mantiene persistencia typed y ahora cubre ciclo completo de edicion modal/full (incluyendo bool false por fallback hidden `0`).

## Actualizacion 2026-04-29
- No se agregaron migraciones SQL nuevas.
- Se incorporan nuevos usos de configuracion persistente (sin cambios de esquema):
  - `settings.key = prospects_followup_routes_v1` para rutas de kanban en prospectos.
  - `user_settings.setting_key = prospect_followup_rating_{prospect_id}` para prioridad visual por usuario.
- Tareas incorpora guardado masivo de pasos (`save_steps_bulk`) sobre `task_steps`, sin nuevas tablas.
- Pagos core agrega nuevas tablas:
  - `payment_orders`
  - `payment_attempts`
  - `payment_transactions`
  - `payment_webhook_events`
- Configuracion de pagos en `settings.key = payments_config_v1`.

## Actualizacion 2026-04-30 (modulo energia)
- Se consolida evolucion de esquema del modulo `energia` (migraciones locales de modulo):
  - `modules/energia/db/migrations/mysql/20260430_000003_add_gerencias_control.sql`
  - `modules/energia/db/migrations/sqlite/20260430_000003_add_gerencias_control.sql`
- Estructuras funcionales relevantes en `mod_energia_*` para centro de control de gerencias:
  - `mod_energia_gerencia_miembros`
  - `mod_energia_gerencia_comercializadoras`
  - ampliaciones en `mod_energia_gerencias` (tipo de pago, contratos minimos, distribucion).
- No hay migraciones nuevas del core en esta sesion.

## Actualizacion 2026-07-02 (modulo `energia`: base Iberlux fase 1)
- Se amplía el esquema del módulo con migraciones locales:
  - `modules/energia/db/migrations/mysql/20260702_000005_add_iberlux_contract_fields.sql`
  - `modules/energia/db/migrations/sqlite/20260702_000005_add_iberlux_contract_fields.sql`
- Evolución estructural principal en `mod_energia_contratos`:
  - `referencia_externa`
  - `referencia_comercializadora`
  - `comercializadora_gas_id`
  - `cups_gas`
  - `potencia_gas`
  - `tarifa_gas`
  - `fecha_activacion`
  - `fecha_cancelacion`
  - `comision_pagada_comercializadora`
  - `fecha_pago_comercializadora`
- Evolución de catálogo:
  - `mod_energia_comercializadoras.servicio` y `mod_energia_contratos.servicio` abren soporte explícito a `caes`.
- Regla de compatibilidad:
  - instalaciones nuevas ya quedan cubiertas por `install.mysql.sql` / `install.sqlite.sql`;
  - instalaciones existentes deben aplicar la migración `000005` antes de usar los nuevos campos.

## Actualizacion 2026-04-30 (layout core)
- Migraciones core ya existentes para layout reusable:
  - `db/migrations/mysql/20260430_000036_add_core_layouts.sql`
  - `db/migrations/sqlite/20260430_000036_add_core_layouts.sql`
- Tabla implicada:
  - `core_layouts` (scope, scope_entity_id, user_id, group_id, breakpoint, layout_json, timestamps).
- Uso de datos en sesion actual:
  - persistencia de `items[]` (widget_id/x/y/w/h/span/visible) y `meta.columns`.
- No se añadieron nuevas migraciones adicionales despues de `000036` en esta linea de trabajo.

## Actualizacion 2026-05-01 (inbound + observabilidad + idempotencia)
- Migraciones core nuevas:
  - `20260430_000039_add_core_insights_health_and_job_monitor.sql` (mysql/sqlite)
    - `client_health_snapshots`
    - `job_monitor_snapshots`
  - `20260501_000040_add_inbound_webhooks_engine.sql` (mysql/sqlite)
    - `webhook_inbound_mappings`
    - `inbound_events_log`
  - `20260501_000041_harden_inbound_webhooks_signature.sql` (mysql/sqlite)
    - `webhook_inbound_mappings.require_signature`
    - `webhook_inbound_mappings.signing_secret`
  - `20260501_000043_add_inbound_idempotency.sql` (mysql/sqlite)
    - `inbound_events_log.idempotency_key`
    - `inbound_events_log.payload_hash`
    - indice unico `uq_inbound_mapping_event_idem` para evitar duplicados por misma clave de idempotencia.
- Migracion de permisos:
  - `20260501_000042_grant_configuracion_api_permission.sql` (mysql/sqlite)
  - concede `configuracion_api.ver` a grupos con `configuracion.ver` para exponer la nueva operativa en Ajustes.

## Actualizacion 2026-05-01 (permisos finos API admin)
- No se añaden tablas nuevas en este hito.
- Cambio contractual de permisos disponibles en catalogo core:
  - `configuracion_api.ver_general`
  - `configuracion_api.ver_keys`
  - `configuracion_api.ver_webhooks`
  - `configuracion_api.ver_inbound`
  - `configuracion_api.ver_salud`
  - `configuracion_api.ver_referencia`
- Nota operativa:
  - pendiente definir si estos permisos se migraran por SQL a grupos existentes o si se gestionan solo desde UI de grupos.

## Actualizacion 2026-05-01 (calendario reuniones/portal)
- No se agregan migraciones nuevas en este hito.
- Se documenta uso de datos en `core_calendar_events`:
  - `event_type='meeting'` como tipo canonico para reuniones.
  - metadatos operativos de reunion (canal/enlace/duracion/recordatorio) embebidos en `description` con prefijo tecnico `[[MEETING_META]]`.
- Se reutiliza `core_calendar_events` en portal cliente para listar proximas reuniones por `client_id` (sin tabla nueva).

## Actualizacion 2026-05-01 (webhooks salientes: circuit breaker)
- Migraciones core ya aplicadas en esta linea:
  - `db/migrations/mysql/20260501_000046_add_webhook_circuit_breaker.sql`
  - `db/migrations/sqlite/20260501_000046_add_webhook_circuit_breaker.sql`
- Campos operativos en `webhook_endpoints`:
  - `consecutive_failures`
  - `suspended_until`
  - `last_failure_at`
  - `last_error`

## Actualizacion 2026-05-01 (snapshots, inactividad, rotacion API keys)
- Migraciones core nuevas:
  - `20260501_000051_add_core_entity_snapshots.sql` (mysql/sqlite)
    - tabla `core_entity_snapshots` para payload/diff/actor/operacion.
  - `20260501_000052_add_core_inactivity_risk_signals.sql` (mysql/sqlite)
    - tabla `core_inactivity_risk_signals`.
    - seeds de triggers sistema para riesgo de inactividad de cliente/prospecto.
  - `20260501_000053_add_api_key_rotation_policy.sql` (mysql/sqlite)
    - nuevos campos en `api_keys`:
      - `rotation_interval_days`
      - `rotate_after_at`
      - `last_rotation_alert_days`
      - `last_rotation_alert_at`
- Robustez de migraciones:
  - runtime fail-safe reforzado en `MigrationRunner` y `GestorModulos`.
  - bloqueo de avance con fallo pendiente y trazabilidad de checksum/error.

## Actualizacion 2026-05-02 (DataPort tareas + ajustes UX)
- No se agregan migraciones nuevas en este hito.
- Cambios aplicados sobre logica/rutas/permisos y vistas existentes:
  - extension `DataPort` para `tasks`,
  - opcion `dry_run` en import,
  - optimizacion de cabeceras en tareas/clientes.

## Actualizacion 2026-05-04 (sesion por instalacion + modulo escuela_natacion)
- No se agregan migraciones SQL nuevas en este hito.
- Cambios de datos/configuracion:
  - nuevas variables de entorno para sesion por instalacion (`SESSION_COOKIE_*`) sin cambio de esquema.
  - modulo `escuela_natacion` creado en fase maqueta (sin tablas propias aun).

## Actualizacion 2026-05-05 (geodatos de clientes para mapa local)
- Migraciones core nuevas:
  - `db/migrations/mysql/20260505_000063_add_client_geo_coordinates.sql`
  - `db/migrations/sqlite/20260505_000063_add_client_geo_coordinates.sql`
- Cambio de esquema:
  - tabla `clients` incorpora:
    - `latitude` (decimal/real nullable)
    - `longitude` (decimal/real nullable)
  - indice operativo:
    - `idx_clients_lat_lng (latitude, longitude)`
- Politica de persistencia:
  - coordenadas se guardan en create/update de cliente,
  - si no llegan desde formulario y hay direccion, backend hace un único intento best-effort de geocodificación limitado a 750 ms y completa los campos sólo cuando obtiene ambas coordenadas; el guardado nunca encadena búsquedas externas progresivamente más amplias.

## Actualizacion 2026-05-06 (tareas: consistencia de lectura de etiquetas)
- No se introducen migraciones nuevas en este hito.
- Cambio funcional de acceso a datos en `views/tareas.php`:
  - el catalogo de etiquetas (`task_labels`) se trata de forma independiente al estado de tabla de asignaciones (`task_label_assignments`),
  - la UI mantiene disponibilidad de etiquetas para crear/editar tareas y para gestion de catalogo aunque exista incidencia en asignaciones.

## Actualizacion 2026-05-07 (politica runtime de migraciones + robustez de sesion)
- No se agregan migraciones SQL nuevas en este hito.
- Cambios de politica/consistencia de datos:
  - `db.php` ajusta ejecucion automatica de migraciones por entorno con `MIGRATIONS_AUTO_RUN` (default operativo: `cli`; durante `!CRM_INSTALLED` en `install.php` sí aplica migraciones en web para inicializar el esquema completo).
  - Se incorpora via de ejecucion manual desde admin para escenarios self-hosted sin pipeline CLI.
- Cambios de integridad/concurrencia:
  - `active_sessions` pasa a escritura por upsert atomico en `SessionTracker` para eliminar colisiones de clave primaria bajo concurrencia.
- Nota de compatibilidad:
  - entornos web con cambios de esquema pendientes deben ejecutar migraciones por CLI o desde la accion manual de seguridad antes de operar.

## Actualizacion 2026-05-07 (normalizacion tickets para calendario)
- Migraciones core nuevas:
  - `db/migrations/mysql/20260507_000066_add_ticket_created_by_user.sql`
  - `db/migrations/sqlite/20260507_000066_add_ticket_created_by_user.sql`
- Cambio de esquema:
  - `mod_tickets` incorpora columna `created_by_user_id` (nullable) para homogeneizar ownership de tickets en lecturas de calendario y analitica.
  - indice operativo `idx_mod_tickets_created_by_user`.

## Actualizacion 2026-05-09 (control-plane sqlite)
- Se incorpora esquema local del control-plane en `docker/control_plane/control_plane.sqlite3` (o ruta `CP_DB_PATH`) inicializado por `docker/control_plane/db.py`.
- Tablas del plano de control:
  - `users` (roles `admin|partner`, login por email, hash password)
  - `partners`
  - `tenant_requests`
  - `tenants`
- Evolucion de `tenant_requests` en bootstrap de esquema (sin migraciones SQL versionadas del core CRM):
  - `tenant_port`
  - `admin_password`
  - `mariadb_container`
  - `mariadb_root_password`
  - `db_name`
  - `db_user`
  - `db_pass`
  - `notify_email_to`
- Nota de alcance:
  - este esquema pertenece al control-plane de infraestructura y no modifica tablas del core CRM tenant.

## Actualización 2026-07-21 - Retención de bajas Stripe en Control Plane
- Nueva migración del plano de control MySQL:
  - `docker/control_plane/migrations/mysql/20260721_0011_billing_retention_policy.sql`.
- `billing_subscriptions` incorpora:
  - `retention_policy` (`standard|fiscal`),
  - `fiscal_activity_detected`,
  - `purged_at`,
  - índice de barrido por `status`, `retention_ends_at` y `purged_at`.
- `billing_notifications` pasa a ser única por `(billing_subscription_id, notification_type, recipient_email)` para poder avisar al partner y al administrador en el mismo ciclo semanal.
- Regla de retención:
  - 30 días cuando se verifica que no existe actividad fiscal;
  - 90 días ante actividad fiscal o si no se puede comprobar el ledger, por criterio fail-safe;
  - el registro del control plane se conserva como auditoría de la purga, mientras que `destroy_tenant_completely()` elimina runtime, ficheros y base de datos del tenant vencido.

## Actualización 2026-07-26 - Grants gratuitos partner -> tenant en Control Plane
- Nueva migración del plano de control MySQL:
  - `docker/control_plane/migrations/mysql/20260726_0014_partner_free_module_grants.sql`.
- Nuevo esquema:
  - `partner_module_grants`
    - relación `partner_id + module_slug` única;
    - define qué módulos del canal `partner` puede regalar un partner sin Checkout.
- Reutilización de esquema existente:
  - `tenant_module_entitlements` pasa a registrar también concesiones manuales:
    - `acquisition_channel = admin|partner`
    - `acquisition_source = admin_grant|partner_grant`
- Regla operativa:
  - la concesión o revocación manual no crea un sistema paralelo en el tenant;
  - el control plane sincroniza el estado efectivo reemplazando `MODULES_ALLOWED` del runtime Docker para que el CRM trate esos módulos como ya adquiridos.

## Actualización 2026-08-01 - Recuperación de contraseña en Control Plane
- Nueva migración del plano de control MySQL: `docker/control_plane/migrations/mysql/20260801_0018_password_reset_tokens.sql`.
- La tabla `password_reset_tokens` guarda solo el hash SHA-256 del token, el usuario activo destinatario, la caducidad, el uso y la fecha de creación.
- Al crear un token se invalidan los anteriores de la misma cuenta; al consumirlo se marca antes de completar el cambio dentro de una transacción y se actualiza únicamente un usuario activo.
- El esquema pertenece al Control Plane y no modifica las tablas de autenticación del tenant CRM.

## Actualizacion 2026-05-10 (horeca multi-carta + sync modular)
- No se agregan migraciones SQL del core en este hito.
- Cambios de datos en modulo `horeca` gestionados por su capa de esquema del modulo:
  - tabla de cartas `mod_horeca_menus`,
  - `menu_id` en categorias/platos con backfill para instalaciones existentes,
  - campos visuales por carta (`header_bg_image`, `header_svg_theme`).
- Cambio operativo de plataforma (sin esquema SQL nuevo):
  - se incorpora `bin/sync_module_registry.php` para sincronizar runtime modular y aliases publicos tras update/deploy.

## Actualizacion 2026-05-22 (identidad de instancia para marketplace)
- Se incorpora clave de configuracion persistida en DB core:
  - `settings.key = crm_instance_id`
  - valor UUID v4 generado una sola vez.
- Uso contractual del dato:
  - firma HMAC de peticiones CRM -> Store,
  - registro de tenant en catalogo de plataforma,
  - emision de SSO token para acceso a tienda.
- No requiere migracion SQL estructural; utiliza tabla `settings` existente.

## Actualizacion 2026-05-22 (notas estructuradas con Editor.js)
- Migraciones core nuevas:
  - `db/migrations/mysql/20260522_000074_add_core_notes_content_json.sql`
  - `db/migrations/sqlite/20260522_000074_add_core_notes_content_json.sql`
- Cambio de esquema:
  - tabla `core_notes` incorpora `content_json` (payload JSON de bloques Editor.js).
- Compatibilidad:
  - se mantiene `core_notes.content` como campo legacy operativo para filtros/exportaciones/lecturas existentes.
  - `actions/notas/create.php` y `actions/notas/update.php` aplican guardado dual:
    - `content_json` (si existe columna)
    - `content` derivado (texto saneado).

## Actualizacion 2026-05-29 (rating de entidades persistente)
- Migraciones core nuevas:
  - `db/migrations/mysql/20260528_000083_add_core_entity_ratings.sql`
  - `db/migrations/sqlite/20260528_000083_add_core_entity_ratings.sql`
- Cambio de esquema:
  - nueva tabla `core_entity_ratings`:
    - `entity_type` (`client|prospect|user`)
    - `entity_id` (int)
    - `rating` (tinyint/int, rango operativo 0..5)
    - `updated_by` (user staff que ajusta rating)
    - `created_at`, `updated_at`
  - indice unico:
    - `(entity_type, entity_id)` para mantener una sola clasificacion vigente por entidad.

## Actualizacion 2026-05-24 (GridStack en core sin migracion nueva)
- No se agregan migraciones SQL nuevas.
- Persistencia de layout en `user_settings` (tabla existente):
  - `setting_key = ui_layout_notes_sticky_v1`
  - `setting_value = JSON` con nodos `x,y,w,h` por tile.
- Regla tecnica:
  - para nuevos layouts UI reutilizar prefijo `ui_layout_*` y evitar claves ad-hoc fuera de whitelist dinamica.

## Actualizacion 2026-05-24 (Ideas/Whiteboards: permisos y comparticion publica)
- Migraciones core nuevas:
  - `db/migrations/mysql/20260523_000075_add_core_whiteboards.sql`
  - `db/migrations/sqlite/20260523_000075_add_core_whiteboards.sql`
  - `db/migrations/mysql/20260523_000076_whiteboards_participants_and_meta_json.sql`
  - `db/migrations/sqlite/20260523_000076_whiteboards_participants_and_meta_json.sql`
  - `db/migrations/mysql/20260523_000077_whiteboards_group_permissions.sql`
  - `db/migrations/sqlite/20260523_000077_whiteboards_group_permissions.sql`
  - `db/migrations/mysql/20260523_000078_whiteboards_public_links.sql`
  - `db/migrations/sqlite/20260523_000078_whiteboards_public_links.sql`
- Tablas introducidas:
  - `core_whiteboards`
  - `core_whiteboard_participants`
  - `core_whiteboard_group_permissions`
  - `core_whiteboard_public_links`
- Regla operativa:
  - `scene_json` se considera fuente de verdad del lienzo.
  - los enlaces publicos usan token revocable (`is_active`) y no exponen edicion.

## Actualizacion 2026-05-25 (propuestas/presupuestos: descuentos y edicion avanzada)
- Migracion core nueva:
  - `db/migrations/mysql/20260525_000082_add_discounts_to_proposals_budgets.sql`
  - `db/migrations/sqlite/20260525_000082_add_discounts_to_proposals_budgets.sql`
- Cambio de esquema funcional:
  - descuentos por linea en items (`discount_percent`),
  - descuento global por documento (`discount_type`, `discount_value`) para propuestas y presupuestos.
- Politica de calculo:
  - subtotal -> descuento por linea -> descuento global -> total final.
- Persistencia UI:
  - configuracion de columnas/layout de tabla editable se guarda en `user_settings` (sin tabla nueva).

## Actualizacion 2026-05-27 (modulo contracts: esquema legal y firma)
- No hay migracion nueva en `db/migrations/core/*`.
- Cambios de esquema en modulo externo `modules/contracts` (instalador + ensure schema runtime):
  - `mod_contracts.content_json` (EditorJS JSON)
  - `mod_contracts.template_key` (plantilla estandar, default `marco_colaboracion_v1`)
  - `mod_contracts.valid_until` (control de vencimiento para seguimiento)
  - `mod_contracts.signer_email`
  - `mod_contracts.signature_token_hash`
  - `mod_contracts.signature_token_expires_at`
  - `mod_contracts.signature_token_created_at`
  - `mod_contracts.signature_failed_attempts`
  - `mod_contracts.signature_last_attempt_at`
  - `mod_contracts.signed_html_snapshot`
- Indices operativos:
  - `idx_mod_contracts_sign_token` sobre `signature_token_hash`.
- Integracion datos con media core:
  - PDF firmado persistido en `core_media` con:
    - `entity_type='contract'`
    - `entity_id={id_contrato}`
    - `mime_type='application/pdf'`.

## Actualizacion 2026-06-07 (familia `erp_logistica_*`: schema base operativo)
- No se agregan migraciones nuevas en `db/migrations/core/*`.
- El esquema nace en SQL de instalacion de modulo y se refuerza por `ensure schema` runtime.
- Tablas introducidas por `erp_logistica_catalogo`:
  - `erp_product_categories`
  - `erp_product_brands`
  - `erp_products`
- Tablas introducidas por `erp_logistica_ventas`:
  - `erp_sales_orders`
  - `erp_sales_order_lines`
- Tablas introducidas por `erp_logistica_almacenes`:
  - `erp_warehouses`
  - `erp_stock_balances`
  - `erp_stock_movements`
- Regla de ownership actual:
  - `catalogo` posee producto/categoria/marca.
  - `ventas` posee pedido y lineas.
  - `almacenes` posee almacen, saldo y movimiento.
- Dependencias de datos ya asumidas:
  - `erp_sales_orders.client_id -> clients.id`
  - `erp_sales_order_lines.product_id -> erp_products.id`
  - `erp_stock_balances.product_id -> erp_products.id`
  - `erp_stock_balances.warehouse_id -> erp_warehouses.id`

## Actualizacion 2026-06-07 (familia `erp_logistica_*`: envios y pos operativos)
- No se agregan migraciones nuevas en `db/migrations/core/*`.
- El esquema de `envios` nace en SQL de instalacion del modulo y se refuerza con `erp_shipping_ensure_schema()`.
- Tablas introducidas por `erp_logistica_envios`:
  - `erp_shipments`
  - `erp_shipment_lines`
  - `erp_warranty_cases`
- Reglas de ownership nuevas:
  - `envios` posee expedicion, lineas de expedicion y caso de garantia.
  - `pos` no posee tablas propias de venta en esta iteracion; consume `erp_sales_orders`.
- Dependencias de datos nuevas:
  - `erp_shipments.order_id -> erp_sales_orders.id`
  - `erp_shipments.warehouse_id -> erp_warehouses.id`
  - `erp_shipment_lines.shipment_id -> erp_shipments.id`
  - `erp_shipment_lines.order_line_id -> erp_sales_order_lines.id`
  - `erp_shipment_lines.product_id -> erp_products.id`
  - `erp_warranty_cases.order_id -> erp_sales_orders.id`
  - `erp_warranty_cases.shipment_id -> erp_shipments.id`
- Regla funcional actual:
  - crear expedicion descuenta stock por cada linea desde el almacen elegido mediante `movement_type='shipment_out'`.

## Actualizacion 2026-06-12 (familia `erp_logistica_*`: schema ampliado)
- No se agregan migraciones nuevas en `db/migrations/core/*`.
- El esquema sigue naciendo en SQL de modulo y reforzandose por ensure-schema runtime.
- Tablas ya activas por modulo:
  - `erp_logistica_catalogo`
    - `erp_product_types`
    - `erp_product_attributes`
    - `erp_product_tags`
    - `erp_product_prices`
    - `erp_product_packs`
    - `erp_product_pack_items`
  - `erp_logistica_ventas`
    - `erp_sales_returns`
    - `erp_sales_return_lines`
    - `erp_customer_loyalty_accounts`
    - `erp_customer_loyalty_movements`
    - `erp_sales_order_reservations`
  - `erp_logistica_almacenes`
    - `erp_stock_transfers`
    - `erp_warehouse_locations`
  - `erp_stock_relocations`
  - `erp_location_stock_balances`
  - `erp_logistica_envios`
    - `erp_shipments`
    - `erp_shipment_lines` con soporte de expedicion parcial y `source_location_id`
    - `erp_warranty_cases`
- Regla de datos vigente:
  - la familia ERP no usa migraciones core incrementales por ahora; el contrato real es `install.sql + ensure-schema`. Las instalaciones nuevas de Almacenes crean también `erp_location_stock_balances`; `ensure-schema` conserva la compatibilidad de instalaciones anteriores.

## Actualizacion 2026-07-01 (`billing` + `verifactu`: schema base core)
- Nuevas migraciones core:
  - `db/migrations/mysql/20260701_000092_add_billing_verifactu_core.sql`
  - `db/migrations/sqlite/20260701_000092_add_billing_verifactu_core.sql`
- Nuevas tablas activas:
  - `billing_invoices`
  - `billing_invoice_breakdowns`
  - `billing_verifactu_submissions`
- Ownership vigente:
  - `billing_invoices`
    guarda la cabecera fiscal normalizada, el payload base y los artefactos VERI*FACTU (`hash`, `qr`, `xml`, estado, CSV/error).
  - `billing_invoice_breakdowns`
    guarda el desglose tributario persistente por factura.
  - `billing_verifactu_submissions`
    guarda cada remisión a AEAT con `request_xml`, estado y respuesta serializada.
- Regla de datos vigente:
  - en esta primera pasada no existe todavía `billing_invoice_lines`;
  - la verdad fiscal persistente es cabecera + breakdown + submissions.
- Estado del contrato:
  - se soporta alta fiscal base `registration`;
  - anulaciones/rectificativas quedan pendientes para una migración posterior.

## Actualizacion 2026-06-12 (modulos externos con `depends_on`: saneo de desinstalacion)
- Se corrigen `uninstall.sql` para que no queden tablas creadas sin borrar en:
  - `fichador`
    - se incorpora `time_clock_audit_log`
  - `taller_reparaciones`
    - se incorporan `mod_tr_suppliers`, `mod_tr_supplier_orders`, `mod_tr_supplier_order_items`
  - `proveedores` SQLite
    - se incorporan `prov_producto_etiquetas`, `prov_pedido_etiquetas`, `prov_tipos_documento`
  - `sistema_seguimientos`
    - se incorporan tablas avanzadas de GPC: contactos, asignaciones, productos, snapshots, archivo, respuestas, variantes, SLA, campañas, scoring, webhooks, tickets e import batches
- Regla operativa vigente:
  - si una tabla se crea en `install.sql` o en ensure-schema del modulo, debe existir camino de borrado limpio en `uninstall.sql`.

## Actualizacion 2026-06-16 (`hospitality_ops`: schema base de gestion hotelera ligera)
- No se agregan migraciones nuevas en `db/migrations/core/*`.
- El esquema nace en SQL propio del modulo:
  - `modules/hospitality_ops/db/install.mysql.sql`
  - `modules/hospitality_ops/db/install.sqlite.sql`
- Tablas activas en la iteracion 1:
  - `res_properties`
  - `res_unit_types`
  - `res_units`
  - `res_reservations`
  - `res_maintenance_blocks`
- Ownership funcional vigente:
  - `res_properties` posee sedes o alojamientos,
  - `res_units` posee inventario reservable,
  - `res_reservations` posee estancias manuales,
  - `res_maintenance_blocks` posee bloqueos tecnicos.
- Regla de datos vigente:
  - no hay migracion core incremental;
  - el contrato real es `install.sql + uninstall.sql` del modulo y bootstrap conservador por `lib.php`.
- Preparacion de iteraciones futuras:
  - el prefijo `res_*` queda listo para ampliar despues con:
    - huespedes adicionales,
    - cobros,
    - limpieza,
    - accesos/domotica.

## Actualizacion 2026-06-16 (`hospitality_ops`: schema base de accesos y ensure-schema runtime)
- No se agregan migraciones nuevas en `db/migrations/core/*`.
- `modules/hospitality_ops/lib.php` endurece el bootstrap:
  - si faltan tablas base del modulo, ejecuta el `install.sql` del driver activo;
  - aunque el modulo ya existiera, asegura por runtime la capa nueva de accesos.
- Tablas nuevas activas para la futura capa de domotica/acceso:
  - `res_access_devices`
  - `res_access_credentials`
  - `res_access_logs`
- Ownership funcional vigente:
  - `res_access_devices` posee cerraduras/dispositivos asociados a una unidad,
  - `res_access_credentials` posee PINes, llaves digitales o credenciales manuales asociables a unidad y opcionalmente a reserva,
  - `res_access_logs` posee la traza tecnica de eventos y sincronizaciones de acceso.
- Regla de datos vigente:
  - la emision real de credenciales todavia no esta integrada con proveedor;
  - el check-out ya puede expirar credenciales locales ligadas a la reserva mediante `hos_expire_access_credentials_for_reservation()`.

## Actualizacion 2026-06-16 (`hospitality_ops`: capa manual de acceso sobre schema existente)
- No se agregan tablas nuevas en esta quinta pasada.
- Se activa ya consumo funcional del schema de accesos existente desde:
  - `hos_fetch_access_devices()`
  - `hos_fetch_access_credentials()`
  - `hos_fetch_access_logs()`
  - `hos_log_access_event()`
- Regla de datos vigente:
  - cada alta o cambio manual relevante de dispositivo/credencial debe dejar evento en `res_access_logs`;
  - la traza tecnica deja preparada la futura reconciliacion con proveedor externo.

## Actualizacion 2026-06-16 (`hospitality_ops`: TTLock sobre `core_settings` + `res_access_*`)
- No se agregan tablas nuevas en esta sexta pasada.
- La integracion `TTLock` reutiliza:
  - `core_settings` para secretos, tokens y expiracion,
  - `res_access_devices.external_device_id` como `lockId` remoto,
  - `res_access_credentials.external_credential_id` como `keyboardPwdId` remoto,
  - `res_access_logs.payload_json` para traza tecnica de provisiones, revocaciones y syncs.
- Ownership de datos vigente:
  - `core_settings` almacena solo configuracion y sesion del proveedor,
  - `res_access_*` sigue siendo la verdad de dominio local del modulo.

## Actualizacion 2026-06-16 (`hospitality_ops`: descubrimiento TTLock sin nuevas tablas)
- No se agregan tablas nuevas en esta septima pasada.
- El descubrimiento de locks se apoya en:
  - `hos_ttlock_list_locks()` para leer inventario remoto,
  - `hos_fetch_access_device_by_provider_external()` para decidir si el lock ya existe localmente,
  - `res_access_logs` para trazar `ttlock_device_imported` y `ttlock_device_mapped`.

## Actualizacion 2026-06-16 (`hospitality_ops`: conciliacion TTLock sin nuevas tablas)
- No se agregan tablas nuevas en esta octava pasada.
- La conciliacion usa:
  - `hos_ttlock_list_keyboard_passwords()` para leer PINes remotos,
  - `hos_fetch_access_credential_by_external()` para detectar correspondencia local,
  - `res_access_credentials.external_credential_id` como clave de reconciliacion.

## Actualizacion 2026-06-16 (`hospitality_ops`: tablas base de access journey)
- Nuevas tablas activas:
  - `res_unit_access_guides`
  - `res_message_templates`
  - `res_message_deliveries`
- Ownership vigente:
  - `res_unit_access_guides` posee instrucciones, fallback y contexto de acceso por unidad,
  - `res_message_templates` posee las plantillas renderizables por evento,
  - `res_message_deliveries` posee el log de salida por reserva.
- Regla de datos vigente:
  - el schema se asegura por runtime con `hos_ensure_journey_schema()` para no depender de reinstalacion.

## Actualizacion 2026-07-04 (`energia`: deteccion autonoma del esquema)
- La instalación base ya contiene el esquema funcional completo y `GestorModulos` registra/aplica automáticamente las migraciones del módulo.
- `energia_table_has_column()` consulta `information_schema.COLUMNS` en MariaDB/MySQL; `SHOW COLUMNS ... LIKE ?` no admite ese placeholder y producía falsos negativos.
- La migración de campos avanzados de contrato usa el nombre neutral `20260702_000005_add_energy_contract_fields.sql`.
- Las vistas no deben pedir al usuario que ejecute migraciones manualmente.

## Actualizacion 2026-06-16 (`hospitality_ops`: automatizacion sin nuevas tablas)
- No se agregan tablas nuevas en esta decima pasada.
- La automatizacion reutiliza:
  - `res_message_templates.event_key`
  - `res_message_deliveries` como control de deduplicacion por evento/reserva.
# Compatibilidad portal cliente
- Algunas instalaciones pueden conservar `client_portal_accounts.login_username` pese a tener aplicada la migración de retirada.
- `client_portal_sync_accounts_from_clients()` detecta la columna y replica internamente `login_email` al insertar/actualizar, evitando error MySQL 1364 sin reintroducir usuario separado en producto.
- Energia / uninstall: `mod_energia_desbloqueos` tiene dos FK hacia `mod_energia_contratos` y debe eliminarse primero; borrar contratos antes provoca MySQL 1451.
- CoreChat / 2026-07-05:
  - migración `20260705_000097_add_corechat_client_shared_topics.sql` en MySQL y SQLite
  - añade a `chat_topics`:
    - `audience_scope`
    - `shared_client_id`
    - `shared_by_user_id`
    - `shared_at`
  - crea `chat_topic_client_participants`
  - objetivo: distinguir topics internos de topics compartidos con cliente sin inferir permisos desde contenido textual
- CoreChat / 2026-07-05:
  - migración `20260705_000098_add_corechat_client_actor.sql` en MySQL y SQLite
  - amplía `chat_messages.actor_type` para aceptar `client`
  - objetivo: permitir que el portal cliente publique mensajes reales en el mismo hilo sin suplantar usuarios staff
- Store Builder / 2026-07-05:
  - no se introduce migración formal todavía; `store_builder_ensure_schema($pdo)` y los `install.sql` pasan a contemplar:
    - `mod_store_builder_orders.client_id`
    - índice `idx_sb_orders_client`
  - objetivo:
    - anclar cada pedido comercial a `clients`,
    - reutilizar `client_portal_accounts` y portal del core sin crear maestro local de compradores
- La migración MySQL/MariaDB `20260808_000140_add_user_profile_observatory_fields.sql` usa `ADD COLUMN IF NOT EXISTS` y `ADD KEY IF NOT EXISTS`: permite reparar tenants donde `users.department` o su índice ya existían sin registro `applied`, y evita que un duplicado deje bloqueadas las migraciones posteriores.
## 2026-08-14 - Régimen comercial y cortesía Partner

- La migración `docker/control_plane/migrations/mysql/20260814_0028_partner_ecosystem_commercial_regime.sql` añade `tenant_requests.commercial_regime` como clasificación comercial explícita, independiente de `requester_user_id` (propiedad) y `partner_id` (atribución de canal).
- Las solicitudes existentes se marcan sólo como `legacy_direct` o `legacy_partner_reseller`; no se modifica su cuenta Stripe, contrato, pagador, tenant ni ledger histórico.
- `partner_courtesy_tenants` reserva como máximo una cortesía por `partner_id`, asocia su propietario y solicitud cuando exista, y conserva las fechas necesarias para la futura conversión única a prueba directa. La tabla por sí sola no crea, bloquea ni factura tenants.
- Los valores nuevos de `commercial_regime` son `partner_courtesy` y `direct_self_service`; el primero no debe contarse como prueba ni contrato previo en la cuenta compradora. La conversión llena las fechas de prueba en la misma solicitud y marca `partner_courtesy_tenants.direct_trial_started_at`, que impide repetirla.
