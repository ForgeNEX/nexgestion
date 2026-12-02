# whatsapp · CHANGELOG

## Sin cambio de versión — 2026-09-14 · la API (Hermes) no devolvía conversaciones

- `helpers.php` (adaptador `module_api` / `agent_api`): las consultas de conversaciones usaban `u.nombre`, pero la tabla `users` del core tiene `name`. MySQL respondía `Unknown column 'u.nombre'`, el `catch` lo ocultaba y `list_conversations` / `read_conversation` devolvían siempre vacío o 404. Corregido a `u.name`.
- `helpers.php`: la búsqueda `q` repetía el placeholder `:q` hasta 6 veces en la misma sentencia; con prepares nativos de MySQL eso da `Invalid parameter number` (también tragado por el `catch`). Ahora un placeholder por aparición y literales con comilla simple (`''`) en lugar de `""`.
- `includes/helpers.php`: `wa_ensure_contacto()` y `wa_ensure_conversacion()` (usadas por el webhook al recibir un mensaje) repetían `:now` en el INSERT; mismo fallo con prepares nativos. Ahora `:now1`, `:now2`, `:now3`.
- `views/inbox.php`: la bandeja salía vacía con el aviso «Respuesta no válida del servidor». Sus helpers `waGet`/`waPost` propios no añadían `ajax=1`, así que el core devolvía la vista en HTML en lugar del JSON de `inbox_sync` (y del resto de acciones de la bandeja). Ahora lo añaden siempre, igual que los de `ui_common.php`. Las consultas de `inbox_sync` (lista, búsqueda, poll, hilo, buscar contactos) se probaron en MariaDB y son correctas.
- `includes/ui_common.php`: en el primer arranque (sin filas en `wa_agentes`) la pestaña «Configuración» no se pintaba aunque la vista sí deja entrar para darse de alta; ahora se muestra.
- `views/configuracion.php`: el App Secret decía «opcional», pero `wa_api_verify_signature()` falla cerrado sin él y el webhook descarta todo mensaje entrante. El texto ahora dice que es obligatorio.
- Verificado contra MariaDB 10.11 con `ATTR_EMULATE_PREPARES=false`: las tres consultas antiguas fallan y las nuevas devuelven datos en `list_conversations` (con y sin `q`), `read_conversation` con mensajes, `list_contacts`, `read_contact` y la visibilidad por agente.

## Sin cambio de versión — 2026-09-11 · tercera pasada (resto de piel, insignias y guards)

- **Piel: 37 controles de `views/` y `mounts/` migrados en total** a las primitivas del core (dos pasadas: cadenas exactas y conversor por señales de clase: variante por fondo/borde, escalón por `py-*`, ancho `auto` si no había `w-full`, familia `mono`; la geometría se conserva en el marcado; se excluyen los controles con clase condicional en PHP o Alpine y los que usan clases propias del módulo). Quedan **179** con piel a mano por esas exclusiones: deuda bajo el trinquete, no aumentar.

## Sin cambio de versión — 2026-09-11 · segunda pasada de alineación con el core

Corrección de las desviaciones que la primera pasada dejó documentadas. Sin cambios funcionales.

- **Piel:** quedan **215** controles con piel a mano sin correspondencia mecánica con las cadenas migradas; deuda bajo el trinquete, no aumentar.
- **1 `<script>` inline marcados con `data-fragment-script`** (patrón HTMX-safe de STACK_CORE_UI.md) en `views/` y `mounts/`.
- `views[].icon` sin guiones (`message-circle` → `inbox`, `bar-chart-2` → `activity`): el normalizador de iconos de vista del core descarta los nombres con guión.

## Sin cambio de versión — 2026-09-11 · alineación con el contrato del core

Barrido de conformidad con la documentación del core revisada el 10-sep-2026 (EXTERNAL_DEV_GUIDE §2.1, §3.1, §6.2, §7 y checklist §8). Sin cambios funcionales.

- Guard común (`actions/_guard.php`): obtiene el gestor con `GestorModulos::compartido($pdo, $raiz)` cuando el core lo expone (instancia compartida de la petición, sin reescanear el registro) y cae a `new GestorModulos(...)` en cores anteriores. Sin cambio funcional.
- Hooks IA (`hooks/ai_context_customer.php`, `hooks/ai_context_prospect.php`): el fichero **devuelve un callable** `(int $id, $collector)` como exige el core (EXTERNAL_DEV_GUIDE §3.1); registra el bloque con `$collector->addBlock()` cuando existe y devuelve el texto plano. Antes hacía `echo`/`return` a nivel de fichero, que el core no recoge. Mismo contenido de negocio.
- README: nueva sección «Alineación con el contrato del core» con lo verificado y las desviaciones pendientes.

## Sin publicar — 2026-09-09 (manifest sigue en 1.0.0)

- `agent_api` v1 en `manifest.json`: el módulo aparece en **Configuración › API** como scope
  propio y expone lectura de conversaciones y contactos bajo `/api/v1/agent/modules/whatsapp/`.
- Nuevo `helpers.php` en la raíz con el adaptador `whatsapp_agent_list` / `whatsapp_agent_read`
  (solo lectura, sin notas internas, archivadas fuera por defecto).
- `provides` añade `whatsapp.agent_api`.

## 1.0.0 — 2026-09-08

Lanzamiento inicial del módulo WhatsApp Cloud.

- Bandeja de 3 columnas tipo WhatsApp Business Web: lista de chats (pestañas Abiertas · Pendientes · Resueltas · Todas, filtros Mías / Sin asignar / etiqueta / agente / no leídas, scroll infinito), hilo con burbujas, separadores de fecha, estados de entrega (reloj, ✓, ✓✓ gris/azul, ⚠ con Reintentar), mensajes de sistema, notas internas y botón «↓ N mensajes nuevos»; ficha del contacto plegable.
- Redactor con pestañas Responder / Nota interna, Enter envía, emojis, respuesta sugerida por IA y bloqueo explícito de la ventana de 24 h.
- Asignación, estados, etiquetas, silenciar, archivar/desarchivar, reapertura automática cuando el contacto vuelve a escribir, salto al siguiente chat al resolver.
- Acciones rápidas hacia el CRM: vincular/crear cliente o prospecto, tarea, cita, nota y envío de formulario, con bloque «Actividad vinculada», historial y datos de la conversación.
- Contactos: listado con vínculo CRM, etiquetas, fechas, agente habitual, opt-out «No contactar», búsqueda en tiempo real, filtros, ordenación, paginación, acciones por fila y masivas, exportación.
- Etiquetas de color con recuento de uso y retirada segura al eliminar.
- Dashboard: KPIs con variación vs periodo anterior, gráficas por día / agente / etiqueta / franja horaria, ranking de agentes, conversaciones sin resolver, etiquetas más usadas, exportación e Informe IA.
- Configuración (solo administradores): conexión de la línea y webhook, agentes y roles, automatizaciones (auto-asignación, auto-cierre, horario y mensaje fuera de horario, alerta de sin respuesta), notificaciones, IA y firma.
- Webhook entrante con verificación de Meta, firma HMAC, deduplicación por id de mensaje y actualización de estados.
- Exportaciones CSV (Excel español), XLSX real y PDF; PDF de conversación con burbujas.
- Mounts en ficha de cliente, ficha de prospecto, barra superior (contador), widget de dashboard y botón de ajustes; hooks `ai.context.customer` y `ai.context.prospect`.
