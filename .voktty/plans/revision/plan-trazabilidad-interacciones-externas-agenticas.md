# Trazabilidad de interacciones externas agenticas

## Objetivo

Permitir que Hermes y otros agentes de Agentico lean y escriban una historia de
actividad comprensible en la ficha del cliente o lead cuando actúan fuera de la
UI del CRM: correo IMAP/SMTP, respuestas de tickets, canales conectados y
automatizaciones relacionadas.

La historia debe ser útil para una persona y, al mismo tiempo, suficientemente
estructurada para que otro agente pueda continuar el trabajo sin consultar
logs técnicos.

## Estado de implementación — 2026-08-07

Implementada la primera entrega vertical: Centro de actividad común en las
fichas de cliente y lead, lectura unificada de notas/interacciones, filtros por
tipo/origen, alta contextual y proyección de respuestas agenticas de tickets
vinculados.

Implementada la segunda entrega: `crm_interactions` conserva referencias
persistentes al origen (`source_entity_*`, `source_parent_*`, `source_ref`), el
correo saliente y las respuestas agenticas de tickets las rellenan, y el perfil
ofrece enlaces accionables para abrir el hilo de correo o el ticket original.
Hermes también recibe esas referencias al leer interacciones relacionadas.
Quedan como siguiente fase la idempotencia específica de interacciones y la
unificación progresiva de entidades especializadas dentro de la línea temporal.

## Decisión propuesta

Reutilizar `crm_interactions` como proyección de negocio sobre `client_id` o
`prospect_id`. No crear una tabla paralela exclusiva para agentes.

La superficie de producto será el **Centro de actividad del perfil**, dentro de
la ficha de cliente o lead. Interacciones dejará de ser un bloque aislado y
pasará a convivir en ese centro con notas, tareas, presupuestos, tickets,
correos y demás objetos ya relacionados con el perfil. Las interacciones podrán
crearse tanto por una persona como por IA y se distinguirán por actor/origen,
no por una pantalla separada.

La regla agentica será:

> Si una acción afecta a un cliente o lead y no tiene una entidad de negocio
> propia donde vivir, el agente debe escribir un registro legible en el Centro
> de actividad de ese perfil.

Por tanto, el agente escribirá en el objeto especializado cuando exista
(`task`, presupuesto, ticket, correo, cita, nota, etc.). Si no existe, usará
`crm_interactions` como registro de actividad. La interacción será el fallback
de negocio, no el cajón de todos los logs técnicos.

Las fuentes seguirán siendo las dueñas de su detalle:

- `mail_threads`/`mail_messages`: hilo, cuerpo, threading y entrega del correo.
- `mod_tickets`/`mod_ticket_messages`: conversación y estado del ticket.
- Canales conectados: mensaje original y proveedor.
- `core_audit_log`/`agent_activity_log`: evidencia técnica, permisos,
  request/correlation y diagnóstico.
- `crm_interactions`: resumen humano, resultado, actor, origen y enlace a la
  fuente.

La primera entrega no necesita fusionar físicamente `client_notes`, `core_notes`
y `crm_interactions`. Debe unificar su lectura y escritura en el perfil,
manteniendo cada tabla como almacenamiento compatible hasta que exista una
migración con beneficio claro. El usuario no debería tener que saber qué tabla
contiene cada elemento.

La interacción no debe convertirse en un segundo almacén de mensajes. Debe
responder a “qué ocurrió con este cliente o lead” y llevar a “dónde ocurrió”.

## Modelo funcional

### 1. Comunicación externa

Se registra como interacción cuando existe contacto o una acción comunicativa
real:

- un agente envía o responde un correo;
- un agente responde un ticket que tiene cliente o lead vinculado;
- se registra un mensaje entrante relevante de un canal vinculado;
- se ejecuta una comunicación comercial relacionada con la entidad.

La vista mostrará, por ejemplo: “Hermes respondió al correo «Asunto»”, con fecha,
resultado y enlace al hilo o ticket.

### 2. Trabajo interno del agente

Leer, buscar, clasificar o consultar un ticket/correo no debe generar una
interacción comercial por cada lectura. Esas acciones quedan en la actividad
agentica y auditoría técnica.

Si la revisión produce una conclusión útil, se registra como nota legible en la
entidad. Si requiere trabajo posterior, se crea una tarea enlazada.

Así se evita que la ficha se llene de eventos como “Hermes abrió mensaje 1837”,
sin perder la evidencia operativa.

### 3. Centro de actividad del perfil

Cliente y lead deben ofrecer la misma lectura conceptual:

- una línea temporal o bandeja de actividad del perfil;
- filtros por tipo: notas, interacciones, tareas, correo, tickets,
  presupuestos y citas;
- filtros por actor: humano, Hermes/IA o sistema;
- alta rápida de nota e interacción desde la propia ficha;
- enlaces a la entidad especializada y al origen externo;
- detalle técnico oculto o secundario para soporte.

“Notas”, “Interacciones”, “Tareas” y “Presupuestos” pueden conservar sus
formularios y pantallas especializadas, pero deben aparecer como vistas del
mismo contexto de perfil y compartir el enlace a cliente/lead.

### 4. Actor y procedencia

Cada interacción deberá distinguir como mínimo:

- actor humano, agente o sistema;
- perfil/nombre del agente, por ejemplo Hermes;
- canal y proveedor, por ejemplo email/IMAP;
- fecha y estado de la acción;
- `request_id`, `correlation_id` o clave de idempotencia;
- referencia a la fuente: hilo, mensaje, ticket o mensaje del ticket.

El texto visible será humano (“Hermes respondió al cliente por correo”), pero el
detalle expandible conservará los identificadores técnicos.

## Hallazgos del código actual

- Ya existe `crm_interactions` y se usa desde clientes, prospectos, canales y
  acciones agenticas.
- El agente ya expone `log_interaction`, contexto de cliente/lead y colecciones
  relacionadas; la base para que lea y escriba existe.
- `OutboundEmailService` ya registra interacción cuando el correo saliente está
  vinculado a cliente o prospecto.
- `reply_mail_thread` puede enviar y conservar el hilo, pero la trazabilidad
  depende de que el hilo tenga entidad primaria cliente/lead.
- `reply_ticket` deja rastro en el hilo del ticket, pero no proyecta de forma
  consistente la comunicación sobre el cliente/lead.
- El campo `source` acepta sólo `manual`, `ai` y `sistema`. Valores que ya usa
  el runtime, como `agent_followup` o `agent_protocol:*`, terminan normalizados
  y se pierde la procedencia.
- El campo `outcome` mezcla resultado comercial con estado técnico: valores como
  `sent` o `completed` no son válidos para el servicio actual y acaban como
  `pendiente`.
- `created_by_user_id` no basta para identificar a Hermes cuando se ejecuta con
  una cuenta técnica o sin usuario humano.
- Los metadatos de canales se están almacenando dentro de `next_step`, que no es
  un lugar estable para referencias ni consultas.
- Al convertir un prospecto en cliente hay que preservar sus interacciones; la
  relación actual puede perderlas si el prospecto se elimina en la conversión.

## Plan de ejecución

### Fase 0 — Contrato y decisiones de producto

- Cerrar el vocabulario visible: “Centro de actividad” como contenedor del
  perfil; “Interacciones” como tipo de actividad y no como historial separado.
- Definir una matriz de aterrizaje: qué acción escribe en nota, interacción,
  tarea, presupuesto, ticket, correo, cita o actividad técnica.
- Garantizar que cliente y lead usan el mismo contrato visual aunque por debajo
  mantengan tablas históricas distintas.
- Definir los tipos de acción, canales y resultados.
- Confirmar que leer/revisar no crea interacción comercial por defecto.
- Definir política de privacidad: resumen y referencias en la interacción;
  cuerpo completo sólo en el almacén nativo del correo/ticket.

**Salida:** contrato de actividad y matriz de cuándo se registra cada evento.

### Fase 1 — Núcleo de interacciones

- Extraer un servicio común de interacciones para clientes y prospectos, dejando
  `ClientService` y `ProspectService` como fachadas compatibles.
- Ampliar el esquema SQLite/MySQL con identidad del actor, canal/proveedor,
  correlación, referencia de fuente y metadatos estructurados.
- Separar resultado de negocio (`contactado`, `sin_respuesta`, etc.) de estado
  técnico (`sent`, `failed`, `queued`, `read`).
- Mantener valores históricos y migrarlos de forma reversible.
- Definir idempotencia para reintentos SMTP/API y mensajes duplicados.

**Salida:** una única operación `recordInteraction` y una lectura común por
cliente/lead, con contrato estable para UI, API y agentes.

### Fase 2 — Integración de Agentico, correo y tickets

- Hacer que `send_email`, `reply_mail_thread` y
  `send_followup_email_and_log_interaction` escriban una única interacción con
  actor Hermes, canal, estado y referencia al mensaje/hilo.
- Al responder un ticket vinculado a cliente/lead, proyectar sólo la respuesta
  externa sobre `crm_interactions`; los cambios internos de estado permanecen en
  el ticket y la auditoría.
- Registrar mensajes entrantes relevantes cuando exista entidad vinculada, sin
  convertir cada consulta del agente en contacto comercial.
- Unificar los protocolos `crm_contact_trace`, `crm_commercial_delivery` y
  `crm_ticket_support` con el nuevo contrato.
- Si una acción falla, no crear una interacción que sugiera que el contacto se
  realizó; dejar el fallo en auditoría y, si procede, una actividad fallida
  explícita.

**Salida:** cada comunicación externa agentica tiene exactamente una proyección
  visible y un enlace a su fuente.

### Fase 3 — Lectura agentica continuable

- Exponer en el contexto de cliente/lead una colección de interacciones con
  filtros por fecha, canal, actor, tipo y estado.
- Exponer también el resumen del Centro de actividad, incluyendo notas, tareas
  y objetos especializados relacionados, para que Hermes encuentre el contexto
  desde el perfil sin consultar recursos aislados.
- Documentar que Hermes debe leer esa colección antes de actuar y escribir la
  nueva interacción después de una acción externa.
- Incluir referencias navegables a hilo, mensaje o ticket y conservar los IDs
  técnicos en el detalle estructurado.
- Asegurar permisos y aislamiento por tenant en todas las lecturas.

**Salida:** otro agente puede continuar una conversación consultando la ficha,
sin depender de `agent_activity_log` ni de logs de servidor.

### Fase 4 — UX de cliente y lead

- Crear el Centro de actividad como superficie de primer nivel de la ficha,
  reutilizando las secciones existentes sin crear una pantalla global paralela.
- Mover Interacciones al contexto de perfil junto a tareas, presupuestos y
  demás relaciones; el botón “Registrar interacción” debe operar allí.
- Hacer que las notas creadas desde el perfil queden claramente vinculadas al
  cliente/lead y sean visibles desde ese mismo centro, tanto si proceden de la
  nota comercial histórica como de `core_notes`.
- Homogeneizar cliente y lead: mismo lenguaje, mismas entradas de actor/origen
  y mismos enlaces aunque el almacenamiento heredado sea diferente.
- Presentar frases humanas, actor/canal como badges y resultado visible.
- Hacer clickeables las referencias a correo, ticket y entidad relacionada.
- Añadir filtros mínimos: todas, humanas, agenticas, notas, interacciones,
  correo, tickets, tareas y presupuestos.
- Dejar el payload técnico en un acordeón secundario para soporte y depuración.

**Salida:** una persona entiende qué ocurrió, quién lo hizo, por qué canal y
  dónde puede abrir el detalle.

### Fase 5 — Conversión, deduplicación y operación

- Migrar/reasignar interacciones de prospecto al nuevo cliente durante la
  conversión, dentro de la misma transacción.
- Probar reintentos de agente, reenvíos y recepción duplicada del mismo mensaje.
- Añadir métricas de interacciones creadas, fallidas, duplicadas y sin entidad.
- Documentar retención, redacción de secretos y acceso al contenido original.

**Salida:** la historia no se rompe al convertir un lead ni se infla por
  reintentos o polling de IMAP.

## Criterios de aceptación

1. Una respuesta agentica a un correo vinculado a un cliente crea una sola
   interacción legible, con Hermes, correo, estado y enlace al hilo/mensaje.
2. Repetir la misma petición o recibir el mismo mensaje dos veces no duplica la
   interacción.
3. Una respuesta agentica a un ticket vinculado proyecta la comunicación al
   cliente/lead; leer, asignar o cerrar internamente el ticket no crea ruido
   comercial.
4. Hermes puede leer las últimas interacciones de la entidad antes de actuar y
   reconocer qué acciones fueron suyas.
5. Cliente y lead ofrecen un Centro de actividad común donde se ven notas,
   interacciones y objetos relacionados sin navegar a una pantalla aislada.
6. La UI muestra el resumen humano y permite abrir el correo o ticket original;
   los datos técnicos siguen disponibles sin dominar la vista.
7. Los fallos de entrega no se presentan como contactos realizados.
8. Las interacciones de un lead sobreviven como historial del cliente tras la
   conversión.
9. Las pruebas pasan en SQLite y MySQL, con permisos multi-tenant y sin exponer
   cuerpos de correo fuera de las autorizaciones existentes.

## Decisiones pendientes antes de implementar

- **Alcance de las lecturas:** recomendación, no crear interacción por lectura;
  conservar revisión y polling en actividad técnica.
- **Identidad visible:** recomendación, mostrar perfil “Hermes” y conservar API
  key/correlación sólo en el detalle técnico.
- **Contenido del correo:** recomendación, mostrar resumen y enlace al hilo;
  no duplicar el cuerpo completo en `crm_interactions`.
- **Ticket sin cliente/lead:** recomendación, mantener el rastro en el ticket y
  no inventar una interacción sin entidad principal.

## Dependencias y documentación

- Coordinar con `.voktty/domains/API_AGENTES.md` y el backlog de API agentica.
- Actualizar `.voktty/architecture/CORE.md`, `FRAMEWORK.md`,
  `MAPA_TECNICO.md` y `REGISTRO_CAPACIDADES.md` cuando se implemente el
  contrato, no durante la mera propuesta.
- Mantener la auditoría técnica separada de la historia comercial legible.

## Siguiente paso recomendado

Ejecutar la migración en tenants SQLite/MySQL y validar con correo/ticket reales.
Después abordar idempotencia de interacciones y ampliar el mismo contrato a
mensajes entrantes de canales conectados, sin convertir `crm_interactions` en un
segundo almacén del contenido original.
