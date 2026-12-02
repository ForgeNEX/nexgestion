# Mail and Communications Contract

Contrato publico para modulos externos que necesitan enviar, recibir o procesar comunicaciones.

## 1. Principio base

En este CRM, correo ya no debe tratarse solo como "SMTP para enviar".

La direccion de plataforma es un runtime unificado de comunicaciones con:
- SMTP transaccional;
- IMAP de ingestión;
- hilos y responsables;
- contexto CRM;
- automatizacion e IA agéntica.

Un modulo externo debe integrarse pensando en esa capa comun.

## 2. Superficies semanticas

### SMTP transaccional

Uso:
- notificaciones;
- emails de confirmacion;
- comunicaciones operativas o comerciales salientes.

Regla:
- si el modulo envia correo, debe documentar:
  - tipo de correo;
  - desencadenante;
  - destinatarios;
  - si requiere plantillas propias o runtime comun.

Para comunicaciones operativas inmediatas, usar `smtp_mailer_transactional_send(...)`. Para avisar a miembros internos, preferir `core_notify(..., ['delivery' => 'urgent'])` o `core_notif_push_users(...)`; ambos registran el estado de entrega y no dependen de cron, workers ni colas.

Todo correo operativo que no sea una plantilla comercial o una plantilla HTML propiedad del tenant debe pasar por `system_mail_render(...)`: logo, colores, resumen seguro, detalle escapado y CTA cuando haya una ruta útil. Una campana `in_app` no debe promocionarse automáticamente a correo.

### IMAP de ingestión

Uso:
- lectura controlada de bandejas;
- ingestión de correos entrantes;
- asignacion de responsables;
- sincronizacion operativa con clientes o tickets.

Regla:
- un modulo no debe pedir acceso directo a credenciales remotas si basta con integrarse con la capa comun del CRM.

### Hilos y responsables

Uso:
- ownership operativo;
- seguimiento por staff;
- respuesta humana o agéntica.

Regla:
- si el modulo necesita conversaciones persistentes, debe modelarlas como hilo o como entidad comunicacional coherente, no como simple log plano.

## 3. Como debe pensar un modulo el correo

Preguntas previas:
- necesita solo salida SMTP;
- necesita leer correo entrante;
- necesita asignar responsable;
- necesita respuestas asistidas por IA;
- necesita enlazar correos con cliente, prospecto, tarea, ticket o expediente propio.

## 4. Casos recomendados

### Solo salida

Ejemplos:
- recordatorio;
- confirmacion de reserva;
- aviso de vencimiento;
- resumen operativo.

Recomendacion:
- tratarlo como integracion de salida y documentar plantillas, triggers y permisos.

Booking es un consumidor canónico de esta superficie:
- la confirmación de una reserva pública se envía al agendado y al staff de booking;
- las citas confirmadas reciben recordatorios por correo en las ventanas configuradas, con `1d,1h` como valor por defecto;
- si existe `meeting_link`, el correo debe mostrar la URL escrita y un CTA; si no existe, no debe renderizarse un botón vacío;
- el envío usa `system_mail_render()` y `smtp_mailer_transactional_send()` y no debe crear un transporte o cron paralelo.

### Entrada + clasificación

Ejemplos:
- buzones de soporte;
- leads entrantes;
- respuestas a campañas;
- correos ligados a expediente.

Recomendacion:
- no modelar el IMAP dentro del modulo como sistema aislado si el CRM ya ofrece capa comun;
- documentar como el modulo mapea esos correos a sus entidades.

### Respuesta agéntica

Ejemplos:
- borradores de respuesta;
- clasificación automática;
- sugerencias operativas;
- resúmenes de hilo.

Recomendacion:
- la IA del modulo debe proponer o enriquecer;
- la persistencia y ownership deben quedar claros;
- documentar si la accion solo sugiere o responde de verdad.

## 5. Qué debe documentar un modulo si toca correo

En su `README.md`:
- tipo de comunicación;
- dependencia de `crm_core.mail_runtime` si aplica;
- dirección de flujo:
  - saliente
  - entrante
  - bidireccional
- entidad del modulo que se vincula al correo;
- permisos necesarios;
- efectos secundarios.

## 6. Relacion con IA agéntica

Si el modulo usa correo con IA:
- documentar si la IA:
  - resume,
  - clasifica,
  - redacta,
  - responde,
  - asigna responsable,
  - detecta cliente/prospecto.

Tambien documentar:
- si la accion es automatica o bajo aprobacion humana;
- si usa contexto de cliente, prospecto, ticket o entidad propia.

## 7. Lo que no debe hacer un modulo

- no hardcodear credenciales remotas como contrato del modulo;
- no crear un cliente IMAP paralelo si el CRM ya centraliza esa operativa;
- no mezclar action staff con webhook o endpoint público de correo;
- no convertir todo correo en nota o tarea sin criterio semantico.

## 8. Relacion con otros dominios

Correo puede terminar impactando en:
- `crm_core.clients`
- `crm_core.prospects`
- `crm_core.tasks`
- tickets
- contratos
- propuestas/presupuestos
- expedientes del modulo

Por eso el modulo debe documentar claramente el cruce de dominios.

## 9. Naming recomendado en manifest

`consumes` sugeridos:
- `crm_core.mail_runtime`
- `crm_core.ai.context`
- `crm_core.notifications`

Acciones sugeridas:
- `mail_sync`
- `mail_thread_assign`
- `mail_draft_reply`
- `mail_classify`
- `mail_send`

## 10. Lectura relacionada

- `modules/CORE_CAPABILITIES.md`
- `modules/AI_AGENTIC_RUNTIME.md`
